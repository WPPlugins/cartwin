<?php
/**
 * The engine: moves carts through their states, queues follow-ups and sends them.
 *
 * One cron run:
 *   1. quiet carts become "abandoned" and get their messages queued,
 *   2. abandoned carts that were not planned yet are planned,
 *   3. queued messages whose time has come are delivered,
 *   4. long-abandoned carts become "lost",
 *   5. the weekly summary and expired-coupon cleanup run.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Scheduler {

	const EVENT       = 'cartwin_cron_run';
	const LOCK        = 'cartwin_cron_lock';

	/**
	 * Seconds after which a lock that was never released counts as abandoned.
	 *
	 * @var int
	 */
	const LOCK_TTL = 600;

	const HOOK_OPTION = 'cartwin_cron_hook';

	/**
	 * @var CartWin_Scheduler|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Scheduler
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
	}

	/**
	 * Wires the cron job.
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- adds the plugin's own intervals (5 to 60 minutes) in schedules().
		add_action( self::EVENT, array( $this, 'run' ) );
		add_action( 'cartwin_engine_soon', array( $this, 'run_soon' ) );
		add_action( 'init', array( $this, 'ensure_scheduled' ), 20 );
	}

	/**
	 * How long to wait before the next attempt, or false when no attempt is left.
	 *
	 * 1, 5, 15 minutes, then 1, 3, 12 and 24 hours: eight tries in about a day and a half,
	 * which is what the mail services of the trade do for a temporary refusal.
	 *
	 * @param int $attempt Count of the attempt that just failed (1 for the first).
	 * @return int|false Seconds to wait, or false when the tries are used up.
	 */
	private function retry_delay( $attempt ) {
		$waits = array( 1, 5, 15, 60, 180, 720, 1440 ); // Minutes.

		if ( $attempt < 1 || $attempt > count( $waits ) ) {
			return false;
		}

		return $waits[ $attempt - 1 ] * MINUTE_IN_SECONDS;
	}

	/**
	 * Runs the engine right after sending was switched on, instead of waiting for the
	 * next scheduled slot.
	 */
	public function run_soon() {
		$this->run( 'sending switched on' );
	}

	/**
	 * Adds the intervals the store can choose from.
	 *
	 * @param array $schedules Existing intervals.
	 * @return array
	 */
	public function schedules( $schedules ) {
		foreach ( array( 5, 10, 15, 30, 60 ) as $minutes ) {
			$schedules[ 'cartwin_interval_' . $minutes ] = array(
				'interval' => $minutes * MINUTE_IN_SECONDS,
				/* translators: %d: number of minutes */
				'display'  => sprintf( _n( 'Every %d minute', 'Every %d minutes', $minutes, 'cartwin' ), $minutes ),
			);
		}

		return $schedules;
	}

	/**
	 * Keeps the cron job registered with the interval chosen in the settings.
	 */
	public function ensure_scheduled() {
		if ( ! CartWin_Settings::get( 'enabled' ) ) {
			return;
		}

		$hook     = 'cartwin_interval_' . (int) CartWin_Settings::get( 'cron_minutes' );
		$next     = wp_next_scheduled( self::EVENT );
		$in_use   = (string) get_option( self::HOOK_OPTION );
		$outdated = $next && '' !== $in_use && $hook !== $in_use;

		if ( ! $next || $outdated ) {
			wp_clear_scheduled_hook( self::EVENT );
			wp_schedule_event( time() + MINUTE_IN_SECONDS, $hook, self::EVENT );
			update_option( self::HOOK_OPTION, $hook, false );
		}
	}

	/**
	 * Whether an engine run is going on right now.
	 *
	 * @return bool
	 */
	public static function lock_is_held() {
		global $wpdb;

		$until = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one prepared statement on one fixed row; the row is never autoloaded.

		return (int) $until > time();
	}

	/**
	 * Takes the lock of the engine, so that one run at a time does the work.
	 *
	 * The lock is a row of the options table that holds the moment until which it is valid.
	 * One UPDATE decides: it only changes the row while that moment lies in the past, so two
	 * runs that start in the same instant cannot both get it. A run that stopped without
	 * releasing the lock (a fatal error, a time-out) leaves the moment behind; LOCK_TTL seconds
	 * after it was taken the lock is free again.
	 *
	 * @return bool False when another run is still going.
	 */
	private static function take_lock() {
		global $wpdb;

		$now = time();
		$set = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %d WHERE option_name = %s AND option_value < %d", $now + self::LOCK_TTL, self::LOCK, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one prepared statement on one fixed row: the deciding step of the lock.
		if ( false === $set || $set ) {
			return true; // Taken, or the lock cannot be written: then the mail comes before the lock.
		}

		// No row yet: the plugin was activated a moment ago, or its row was removed. Make it and ask again.
		$none = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( * ) FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one prepared statement on one fixed row.
		if ( ! $none && add_option( self::LOCK, 0, '', 'no' ) ) {
			return self::take_lock();
		}

		return false;
	}

	/**
	 * Gives the lock back.
	 */
	private static function release_lock() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %d WHERE option_name = %s", 0, self::LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one prepared statement on one fixed row.
	}

	/**
	 * Frees the lock outside a run: for when the plugin is deactivated while a run holds it.
	 */
	public static function free_lock() {
		self::release_lock();
	}

	/**
	 * Runs one pass of the engine.
	 *
	 * @return array Counts: abandoned, planned, sent, failed, lost.
	 */
	public function run( $origin = 'scheduled job' ) {
		$summary = array(
			'abandoned' => 0,
			'planned'   => 0,
			'sent'      => 0,
			'failed'    => 0,
			'lost'      => 0,
		);

		if ( ! CartWin_Settings::get( 'enabled' ) ) {
			CartWin_Logger::debug( 'engine', 'Engine run skipped: tracking is switched off' );

			return $summary;
		}
		// The run touches every table: a table or column that went missing since the installation
		// is put back here, or reported on the admin screens if the database refuses it.
		if ( ! CartWin_Install::tables_in_place() ) {
			return $summary;
		}
		if ( ! self::take_lock() ) {
			CartWin_Logger::debug( 'engine', 'Engine run skipped: the previous run is still going' );

			return $summary;
		}

		$started = microtime( true );
		CartWin_Logger::debug(
			'engine',
			'Engine run started',
			array(
				'origin'  => (string) $origin,
				'sending' => (bool) CartWin_Settings::get( 'sending_enabled' ),
				'abandoned_after' => (int) CartWin_Settings::get( 'cart_lost_minutes' ) . ' min',
				'lost_after'      => (int) CartWin_Settings::get( 'cart_lost_days' ) . ' days',
				'per_run'         => (int) CartWin_Settings::get( 'emails_per_run' ),
			)
		);

		$data = CartWin_Data::instance();

		// A delivery that stopped half-way leaves its message claimed; put it back in the queue.
		$released = $data->release_stale_sending();
		if ( $released ) {
			CartWin_Logger::info( 'engine', $released . ' message(s) put back in the queue after a delivery stopped half-way' );
		}

		try {
			$sending = CartWin_Settings::get( 'sending_enabled' );

			foreach ( $data->mark_abandoned( CartWin_Settings::get( 'cart_lost_minutes' ) ) as $cart ) {
				if ( $cart['unsubscribed'] ) {
					continue;
				}
				$summary['abandoned']++;
				CartWin_Logger::info(
					'engine',
					'Cart is now abandoned',
					array(
						'cart'         => (int) $cart['id'],
						'email'        => (string) $cart['email'],
						'total'        => (float) $cart['cart_total'],
						'items'        => count( (array) $cart['items'] ),
						'last_activity' => (string) $cart['cart_time'],
						'abandoned_at' => (string) $cart['abandoned_at'],
					)
				);
				CartWin_Webhooks::fire( 'abandoned', CartWin_Webhooks::payload( $cart, 'abandoned' ) );

				if ( $sending ) {
					$summary['planned'] += $this->plan_cart( $cart );
				}
			}

			if ( $sending ) {
				$since = gmdate( 'Y-m-d H:i:s', (int) CartWin_Settings::get( 'sending_since' ) );
				foreach ( $data->get_unplanned_carts( $since ) as $cart ) {
					$summary['planned'] += $this->plan_cart( $cart );
				}

				$due = $data->get_due_message_ids( CartWin_Settings::get( 'emails_per_run' ) );
				if ( $due ) {
					CartWin_Logger::info( 'engine', count( $due ) . ' message(s) are due and will be delivered now', array( 'messages' => $due ) );
				}
				foreach ( $due as $message_id ) {
					$outcome = $this->deliver( $message_id );
					if ( CartWin_Data::MSG_SENT === $outcome ) {
						$summary['sent']++;
					} elseif ( CartWin_Data::MSG_FAILED === $outcome ) {
						$summary['failed']++;
					}
				}
			}

			$summary['lost'] = $data->mark_lost( CartWin_Settings::get( 'cart_lost_days' ) );
			if ( $summary['lost'] ) {
				CartWin_Logger::info( 'engine', $summary['lost'] . ' cart(s) marked as lost: abandoned more than ' . (int) CartWin_Settings::get( 'cart_lost_days' ) . ' days ago' );
			}

			$this->maybe_weekly();
			CartWin_Logger::purge_old( (int) CartWin_Settings::get( 'log_retain_days' ) );

			if ( CartWin_Settings::get( 'coupon_auto_delete' ) ) {
				$purged = CartWin_Coupon::purge_expired();
				if ( $purged ) {
					CartWin_Logger::info( 'coupon', $purged . ' expired coupon(s) deleted' );
				}
			}
		} catch ( Throwable $e ) {
			CartWin_Logger::error(
				'engine',
				'Engine run stopped: ' . $e->getMessage(),
				array( 'file' => basename( $e->getFile() ), 'line' => $e->getLine() )
			);
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'CartWin: cron run stopped with ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		} finally {
			self::release_lock();
		}

		CartWin_Logger::info(
			'engine',
			'Engine run finished',
			array(
				'origin'    => (string) $origin,
				'abandoned' => $summary['abandoned'],
				'planned'   => $summary['planned'],
				'sent'      => $summary['sent'],
				'failed'    => $summary['failed'],
				'lost'      => $summary['lost'],
				'seconds'   => round( microtime( true ) - $started, 2 ),
			)
		);

		/**
		 * Fires after the engine ran.
		 *
		 * @param array $summary Counts: abandoned, planned, sent, failed, lost.
		 */
		do_action( 'cartwin_after_cron_run', $summary );

		return $summary;
	}

	/**
	 * The templates a cart will receive, in the order they are due.
	 *
	 * Rules narrow the list down: a cart can be limited to certain templates,
	 * templates can be skipped, and channels the cart cannot use (no phone
	 * number, channel switched off) are dropped.
	 *
	 * @param array $cart     Cart.
	 * @param array $decision Result of CartWin_Rules::evaluate().
	 * @return array Templates.
	 */
	public function templates_for( array $cart, array $decision ) {
		$channels = array( 'email' => true );
		if ( CartWin_Settings::get( 'sms_enabled' ) ) {
			$channels['sms'] = true;
		}
		if ( CartWin_Settings::get( 'wa_enabled' ) ) {
			$channels['whatsapp'] = true;
		}
		if ( '' === trim( (string) $cart['phone'] ) ) {
			unset( $channels['sms'], $channels['whatsapp'] );
		}
		if ( '' === trim( (string) $cart['email'] ) ) {
			unset( $channels['email'] );
		}

		$templates = array();
		foreach ( CartWin_Data::instance()->get_templates( '', true ) as $template ) {
			if ( isset( $channels[ $template['channel'] ] ) ) {
				$templates[ $template['id'] ] = $template;
			}
		}

		if ( null !== $decision['templates'] ) {
			$templates = array_intersect_key( $templates, array_flip( $decision['templates'] ) );
		}
		$templates = array_diff_key( $templates, array_flip( $decision['skip'] ) );

		uasort(
			$templates,
			function ( $a, $b ) {
				return $this->delay( $a ) <=> $this->delay( $b ) // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- a chain over the spaceship operator: 0 (equal) falls through to the next criterion.
					?: ( (int) $a['sort_order'] <=> (int) $b['sort_order'] ) // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- second criterion, same chain.
					?: ( (int) $a['id'] <=> (int) $b['id'] ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- last criterion of the chain.
			}
		);

		return array_values( $templates );
	}

	/**
	 * Seconds after abandonment before a template is due.
	 *
	 * @param array $template Template.
	 * @return int
	 */
	private function delay( array $template ) {
		return cartwin_seconds( $template['frequency'], $template['frequency_unit'] );
	}

	/**
	 * Queues the messages of an abandoned cart.
	 *
	 * Templates that were already queued, sent or failed for the cart are not
	 * queued twice. A message whose time already passed is queued for now — unless
	 * the customer ordered the items in the meantime: that message would only be
	 * cancelled, so nothing is queued for the cart.
	 *
	 * @param array $cart Cart.
	 * @return int Number of messages queued.
	 */
	public function plan_cart( array $cart ) {
		$data = CartWin_Data::instance();
		if ( $cart['unsubscribed'] || CartWin_Data::STATUS_ABANDONED !== $cart['status'] ) {
			return 0;
		}

		$decision = CartWin_Rules::evaluate( $cart );
		$queued   = 0;
		$plan     = array();
		$bought   = false;

		if ( ! $decision['excluded'] ) {
			$previous_due   = 0;
			$previous_delay = 0;

			foreach ( $this->templates_for( $cart, $decision ) as $template ) {
				if ( $data->message_exists( $cart['id'], $template['id'] ) ) {
					continue;
				}
				$delay = $this->delay( $template );
				$due   = cartwin_shift( (string) $cart['abandoned_at'], $delay );
				if ( cartwin_time( $due ) < time() ) {
					if ( ! $queued && self::already_purchased( $cart ) ) {
						// This message would go out in a moment and be cancelled at once: the
						// customer ordered these items since the cart was abandoned. A cart that is
						// planned again (a changed rule, sending switched back on) would otherwise
						// get a new row to cancel every time.
						$bought = true;
						break;
					}
					// The moment passed while sending was off, or while the cart was not
					// planned yet. The first overdue mail goes out now; the ones after it
					// keep their spacing, instead of arriving in the same minute.
					$due = $previous_due
						? cartwin_shift( (string) $previous_due, max( 0, $delay - $previous_delay ) )
						: cartwin_now();
				}
				$previous_due   = $due;
				$previous_delay = $delay;

				if ( false !== $data->insert_message(
					array(
						'cart_id'       => $cart['id'],
						'template_id'   => $template['id'],
						'channel'       => $template['channel'],
						'title'         => $template['name'],
						'scheduled_at'  => $due,
					)
				) ) {
					$queued++;
					$plan[] = $template['name'] . ' (' . $template['channel'] . ') at ' . $due . ' GMT';
				}
			}
		}

		if ( $bought ) {
			$data->cancel_pending( $cart['id'], __( 'The customer already bought these items.', 'cartwin' ) );
		}
		$data->update_cart( $cart['id'], array( 'planned' => 1 ) );

		$about = array(
			'cart'          => (int) $cart['id'],
			'email'         => (string) $cart['email'],
			'abandoned_at'  => (string) $cart['abandoned_at'],
		);
		if ( $decision['excluded'] ) {
			CartWin_Logger::info( 'engine', 'No follow-ups will be sent: a rule excludes this cart', $about + array( 'rules' => $decision['rule_ids'] ) );
		} elseif ( $bought ) {
			CartWin_Logger::info( 'engine', 'No follow-ups will be sent: the customer already bought these items', $about );
		} elseif ( $queued ) {
			CartWin_Logger::info( 'engine', $queued . ' follow-up(s) queued', $about + array( 'plan' => $plan ) );
		} else {
			CartWin_Logger::debug( 'engine', 'Nothing new to queue for this cart', $about );
		}

		return $queued;
	}

	/**
	 * Delivers one queued message, after checking that it is still wanted.
	 *
	 * @param int  $message_id Message id.
	 * @param bool $force      Whether to ignore the pause between reminders, for a
	 *                         deliberate "send now" by the store owner.
	 * @return string The status the message ended up with.
	 */
	public function deliver( $message_id, $force = false ) {
		$data = CartWin_Data::instance();

		// Claim the message first: when the engine and a manual "send now" reach for the
		// same message at the same moment, only one of them gets it, so the customer
		// never receives the same reminder twice.
		if ( ! $data->claim_message( $message_id ) ) {
			$message = $data->get_message( $message_id );

			return $message ? $message['status'] : CartWin_Data::MSG_CANCELLED;
		}

		$message = $data->get_message( $message_id );
		if ( ! $message ) {
			return CartWin_Data::MSG_CANCELLED;
		}

		// Ends the message with a status and a short reason.
		$close = function ( $status, $note ) use ( $data, $message ) {
			CartWin_Logger::info(
				'send',
				'Reminder ' . $status . ': ' . $note,
				array(
					'message'  => (int) $message['id'],
					'cart'     => (int) $message['cart_id'],
					'template' => (int) $message['template_id'],
					'title'    => (string) $message['title'],
					'channel'  => (string) $message['channel'],
					'email'    => (string) ( $data->get_cart( $message['cart_id'] )['email'] ?? '' ),
				)
			);
			$data->update_message(
				$message['id'],
				array(
					'status' => $status,
					'note'   => substr( (string) $note, 0, 191 ),
				)
			);

			return $status;
		};

		$cart = $data->get_cart( $message['cart_id'] );
		if ( ! $cart ) {
			return $close( CartWin_Data::MSG_CANCELLED, __( 'The cart no longer exists.', 'cartwin' ) );
		}
		if ( CartWin_Data::STATUS_ABANDONED !== $cart['status'] ) {
			return $close( CartWin_Data::MSG_CANCELLED, __( 'The cart is not abandoned.', 'cartwin' ) );
		}
		if ( $cart['unsubscribed'] ) {
			return $close( CartWin_Data::MSG_CANCELLED, __( 'The customer unsubscribed.', 'cartwin' ) );
		}

		$template = $data->get_template( $message['template_id'] );
		$channel  = CartWin_Channel::get( $message['channel'] );
		if ( ! $template || ! $template['is_active'] ) {
			return $close( CartWin_Data::MSG_SKIPPED, __( 'The template is inactive.', 'cartwin' ) );
		}
		if ( ! $channel || ! $channel->is_enabled() ) {
			return $close( CartWin_Data::MSG_SKIPPED, __( 'The channel is switched off.', 'cartwin' ) );
		}
		if ( ! $channel->can_reach( $cart ) ) {
			return $close( CartWin_Data::MSG_SKIPPED, __( 'The cart has no email address or phone number for this channel.', 'cartwin' ) );
		}

		// Nothing goes out for a cart whose customer ordered the items, or that a rule excludes —
		// not even the out-of-stock notice. Checked before anything else is tried, so that the
		// message is not first held back or replaced and then stopped after all.
		if ( self::already_purchased( $cart ) ) {
			CartWin_Logger::info(
				'send',
				'Reminder cancelled: the customer already bought these items. Nothing else is queued for the cart.',
				array( 'message' => (int) $message['id'], 'cart' => (int) $cart['id'], 'email' => (string) $cart['email'] )
			);
			$data->cancel_pending( $cart['id'], __( 'The customer already bought these items.', 'cartwin' ) );

			// This message is already claimed, so cancel_pending() no longer sees it: close it here.
			return $close( CartWin_Data::MSG_CANCELLED, __( 'The customer already bought these items.', 'cartwin' ) );
		}

		$decision = CartWin_Rules::evaluate( $cart );
		$excluded = $decision['excluded']
			|| in_array( $template['id'], $decision['skip'], true )
			|| ( null !== $decision['templates'] && ! in_array( $template['id'], $decision['templates'], true ) );
		if ( $excluded ) {
			return $close( CartWin_Data::MSG_SKIPPED, __( 'Excluded by a rule.', 'cartwin' ) );
		}

		// Never bunch reminders: when several messages for the same cart come due together
		// (planned while sending was off, or carried over from another plugin), only the
		// first goes out now. The rest wait their turn, so the customer is not flooded.
		$gap  = $force ? 0 : (int) apply_filters( 'cartwin_message_gap', 15 * MINUTE_IN_SECONDS, $cart, $message );
		$last = $gap > 0 ? $data->last_sent_at( (int) $cart['id'], (int) $message['id'] ) : '';
		if ( '' !== $last && cartwin_time( $last ) > time() - $gap ) {
			$next = cartwin_shift( $last, $gap );
			$data->update_message(
				$message['id'],
				array(
					'status'       => CartWin_Data::MSG_PENDING,
					'scheduled_at' => $next,
					'note'         => sprintf(
						/* translators: 1: date and time of the previous reminder, 2: date and time of the next attempt */
						__( 'Held back: another reminder for this cart went out at %1$s. Trying again at %2$s.', 'cartwin' ),
						$last,
						$next
					),
				)
			);
			CartWin_Logger::debug(
				'send',
				'Reminder held back: another reminder for the cart went out minutes ago',
				array(
					'message' => (int) $message['id'],
					'cart'    => (int) $cart['id'],
					'last'    => $last,
					'next'    => $next,
				)
			);

			return CartWin_Data::MSG_PENDING;
		}

		if ( 'email' === $message['channel'] && CartWin_Settings::get( 'oos_enabled' ) && self::has_unavailable_items( $cart ) ) {
			$outcome = $this->deliver_out_of_stock( $cart, $message, $close );
			if ( CartWin_Data::MSG_SENT === $outcome ) {
				$this->announce( $cart, $data->get_message( $message['id'] ), $template );
			}

			return $outcome;
		}

		$context = array();
		if ( $channel->wants_coupon( $template ) ) {
			// The template's own coupon settings win, then a rule's, then the store settings.
			$override = array();
			if ( ! empty( $template['meta']['coupon_override'] ) ) {
				$meta     = is_array( $template['meta'] ) ? $template['meta'] : array();
				$override = array(
					'type'          => isset( $meta['coupon_type'] ) ? $meta['coupon_type'] : 'percent',
					'amount'        => isset( $meta['coupon_amount'] ) ? $meta['coupon_amount'] : 10,
					'expiry'        => isset( $meta['coupon_expiry'] ) ? $meta['coupon_expiry'] : 0,
					'unit'          => isset( $meta['coupon_expiry_unit'] ) ? $meta['coupon_expiry_unit'] : 'day',
					'free_shipping' => ! empty( $meta['coupon_free_shipping'] ),
					'individual'    => ! empty( $meta['coupon_individual'] ),
				);
			} elseif ( ! empty( $decision['coupon'] ) ) {
				$override = (array) $decision['coupon'];
			}

			$code                     = CartWin_Coupon::code_for_cart( $cart, $override );
			$context['coupon_code']   = $code;
			$context['coupon_expiry'] = $code ? CartWin_Coupon::expiry( $code ) : '';
		}

		$token = 'email' === $message['channel'] ? cartwin_token() : '';
		$data->update_message(
			$message['id'],
			array_filter(
				array(
					'track_token' => $token,
					'coupon_code' => isset( $context['coupon_code'] ) ? $context['coupon_code'] : '',
				)
			)
		);

		// The subject exactly as the channel will send it (empty for SMS and WhatsApp): shown in
		// the Message Log, so the store owner sees what the customer saw.
		$subject = $channel->render_title( (string) $template['subject'], $cart, $context );
		if ( '' !== $subject ) {
			$data->update_message( $message['id'], array( 'subject' => $subject ) );
		}

		$result = $channel->send( $cart, $template, $data->get_message( $message['id'] ), $context );

		if ( is_wp_error( $result ) ) {
			$attempts = (int) ( $message['attempts'] ?? 0 ) + 1;
			$blocked  = 'blocked' === $result->get_error_code();
			$wait     = $this->retry_delay( $attempts );

			// A temporary refusal is tried again later, with growing pauses: a full mailbox,
			// a greylist or a broken SMTP connection usually answers the next time.
			// Permanent ones — a staging filter ("blocked"), missing provider settings, an
			// invalid request body, an empty message — end the message at once.
			$permanent = in_array(
				(string) $result->get_error_code(),
				array( 'not_configured', 'bad_template', 'empty', 'no_phone', 'no_recipient' ),
				true
			);

			if ( ! $blocked && ! $permanent && false !== $wait ) {
				$status = CartWin_Data::MSG_PENDING;
				$note   = sprintf(
					/* translators: 1: attempt number, 2: wait in minutes, 3: error message */
					__( 'Attempt %1$d failed, retrying in %2$d min: %3$s', 'cartwin' ),
					$attempts,
					max( 1, (int) round( $wait / MINUTE_IN_SECONDS ) ),
					$result->get_error_message()
				);
				$data->update_message(
					$message['id'],
					array(
						'status'       => $status,
						'scheduled_at' => cartwin_shift( cartwin_now(), $wait ),
						'attempts'     => $attempts,
						'note'         => substr( $note, 0, 191 ),
					)
				);

				// Wake the engine when the pause is over, instead of waiting for the next slot.
				if ( ! wp_next_scheduled( 'cartwin_engine_soon' ) ) {
					wp_schedule_single_event( time() + $wait, 'cartwin_engine_soon' );
				}
			} else {
				$status = $blocked ? CartWin_Data::MSG_SKIPPED : CartWin_Data::MSG_FAILED;
				$data->update_message(
					$message['id'],
					array(
						'status'   => $status,
						'attempts' => $attempts,
						'note'     => substr( $result->get_error_message(), 0, 191 ),
					)
				);
			}

			CartWin_Logger::info(
				'send',
				'Reminder ' . $status . ': ' . $result->get_error_message(),
				array(
					'message'  => (int) $message['id'],
					'cart'     => (int) $cart['id'],
					'template' => (int) $template['id'],
					'title'    => (string) $message['title'],
					'channel'  => (string) $message['channel'],
					'email'    => (string) $cart['email'],
					'attempt'  => $attempts,
					'retry_in' => false !== $wait ? (int) round( $wait / MINUTE_IN_SECONDS ) . ' min' : '-',
				)
			);

			/**
			 * Fires when a message could not be delivered.
			 *
			 * @param int     $message_id Message id.
			 * @param WP_Error $result     Error.
			 */
			do_action( 'cartwin_message_failed', $message['id'], $result );

			return $status;
		}

		$data->update_message(
			$message['id'],
			array(
				'status'     => CartWin_Data::MSG_SENT,
				'sent_at'    => cartwin_now(),
				'note'       => '',
				'gateway_id' => is_string( $result ) ? substr( $result, 0, 191 ) : '',
			)
		);
		$data->mark_reminded( $cart['id'] );

		$this->announce( $cart, $data->get_message( $message['id'] ), $template );

		return CartWin_Data::MSG_SENT;
	}

	/**
	 * Tells the rest of the site, and the automation tools, that a message went out.
	 *
	 * @param array $cart     Cart.
	 * @param array $message  The message as it is stored now.
	 * @param array $template Template.
	 */
	private function announce( array $cart, array $message, array $template ) {
		CartWin_Logger::info(
			'send',
			'Reminder sent',
			array(
				'message'       => (int) $message['id'],
				'cart'          => (int) $cart['id'],
				'template'      => (int) $template['id'],
				'title'         => (string) $message['title'],
				'channel'       => (string) $message['channel'],
				'to'            => '' !== $cart['email'] ? (string) $cart['email'] : (string) $cart['phone'],
				'coupon'        => (string) $message['coupon_code'],
				'gateway_id'    => (string) $message['gateway_id'],
				'due_at'        => (string) $message['scheduled_at'],
				'sent_at'       => (string) $message['sent_at'],
			)
		);
		/**
		 * Fires after a message was sent.
		 *
		 * @param array $message  Message.
		 * @param array $cart     Cart.
		 * @param array $template Template.
		 */
		do_action( 'cartwin_message_sent', $message, $cart, $template );
		CartWin_Webhooks::fire( 'sent', CartWin_Webhooks::payload( $cart, 'sent', $message ) );
	}

	/**
	 * Sends the out-of-stock notice instead of the reminder, then cancels what
	 * else was queued for the cart.
	 *
	 * @param array    $cart     Cart.
	 * @param array    $message  The message that was due.
	 * @param callable $close    Ends the message with a status.
	 * @return string Status.
	 */
	private function deliver_out_of_stock( array $cart, array $message, $close ) {
		$data = CartWin_Data::instance();

		CartWin_Data::instance()->cancel_pending( $cart['id'], __( 'An item in the cart is out of stock.', 'cartwin' ) );

		$result = CartWin_Channel_Email::instance()->send_out_of_stock( $cart, $message );
		if ( is_wp_error( $result ) ) {
			return $close(
				'blocked' === $result->get_error_code() ? CartWin_Data::MSG_SKIPPED : CartWin_Data::MSG_FAILED,
				$result->get_error_message()
			);
		}

		$data->update_message(
			$message['id'],
			array(
				'title'    => __( 'Out-of-stock notice', 'cartwin' ),
				'status'   => CartWin_Data::MSG_SENT,
				'sent_at'  => cartwin_now(),
				'note'     => __( 'Sent instead of the reminder: an item is out of stock.', 'cartwin' ),
			)
		);
		$data->mark_reminded( $cart['id'] );

		return CartWin_Data::MSG_SENT;
	}

	/**
	 * Whether any item of the cart can no longer be bought.
	 *
	 * @param array $cart Cart.
	 * @return bool
	 */
	public static function has_unavailable_items( array $cart ) {
		foreach ( (array) $cart['items'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['product_id'] ) ) {
				return true;
			}
			$product = wc_get_product( ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'] );
			if ( ! $product instanceof WC_Product || ! $product->exists() || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return true;
			}
		}

		return empty( $cart['items'] );
	}

	/**
	 * Whether the customer already placed a qualifying order with these items.
	 *
	 * Only orders placed around or after the cart was captured count, so a
	 * repeat purchase of something bought months ago does not look like one.
	 *
	 * @param array $cart Cart.
	 * @return bool
	 */
	public static function already_purchased( array $cart ) {
		$statuses = array_values( array_intersect( array_keys( cartwin_order_statuses() ), (array) CartWin_Settings::get( 'exclude_order_statuses' ) ) );
		$wanted   = array();
		foreach ( (array) $cart['items'] as $item ) {
			if ( is_array( $item ) && ! empty( $item['product_id'] ) ) {
				$wanted[] = (int) $item['product_id'];
			}
		}
		if ( ! $statuses || ! $wanted || empty( $cart['cart_time'] ) ) {
			return false;
		}

		$args = array(
			'status'  => $statuses,
			'limit'   => 20,
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
		);
		if ( ! empty( $cart['user_id'] ) ) {
			$args['customer_id'] = (int) $cart['user_id'];
		} elseif ( is_email( $cart['email'] ) ) {
			$args['billing_email'] = (string) $cart['email'];
		} else {
			return false;
		}

		$floor = cartwin_time( $cart['cart_time'] ) - DAY_IN_SECONDS;
		$wanted = array_unique( $wanted );

		foreach ( wc_get_orders( $args ) as $order ) {
			$created = $order->get_date_created();
			if ( $created && $created->getTimestamp() < $floor ) {
				break; // Newest first: everything after this is older still.
			}
			$found = array();
			foreach ( $order->get_items() as $item ) {
				$found[] = (int) $item->get_product_id();
			}
			if ( ! array_diff( $wanted, $found ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sends the weekly summary on the configured weekday, once.
	 */
	private function maybe_weekly() {
		if ( ! CartWin_Settings::get( 'weekly_enabled' ) ) {
			return;
		}

		$local = time() + (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		$week  = gmdate( 'o-W', $local );

		if ( (int) gmdate( 'w', $local ) !== (int) CartWin_Settings::get( 'weekly_day' ) || (int) gmdate( 'G', $local ) < 9 || get_option( 'cartwin_weekly_last' ) === $week ) {
			return;
		}

		if ( CartWin_Weekly_Report::send() ) {
			update_option( 'cartwin_weekly_last', $week, false );
			CartWin_Logger::info( 'email', 'Weekly summary sent to the store owner', array( 'to' => (string) CartWin_Settings::get( 'weekly_address' ) ) );
		}
	}
}
