<?php
// Table names come from a fixed map (this plugin's and the other plugin's) and every value is prepared;
// the only pieces put into a query as text are the fixed text "email <> '' AND cart_contents <> ''" and
// the constant TYCHE_GUEST_ID.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time import reads the tables the previous plugin left behind; nothing of it is worth caching.
/**
 * Imports what abandoned-cart plugins left behind on a site, whatever their
 * age: the carts with the emails already sent for them, and the templates
 * they knew. Supported today: CartFlows ("Cart Abandonment Recovery") and
 * Abandoned Cart Lite / Pro (Tyche Softwares).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

class CartWin_Admin_Legacy_Import {

	/**
	 * The plugin file of CartFlows ("Cart Abandonment Recovery").
	 */
	const PLUGIN = 'woo-cart-abandonment-recovery/woo-cart-abandonment-recovery.php';

	/**
	 * The plugin file of Abandoned Cart Lite / Pro (Tyche Softwares).
	 */
	const PLUGIN_TYCHE = 'woocommerce-abandoned-cart/woocommerce-ac.php';

	/**
	 * How many carts are read at a time.
	 */
	const BATCH = 100;

	/**
	 * Where Tyche's guest carts start: below this, user_id names a real user.
	 */
	const TYCHE_GUEST_ID = 63000000;

	/**
	 * @var CartWin_Admin_Legacy_Import|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Admin_Legacy_Import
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
	 * The table names of one source plugin.
	 *
	 * @param string $source Source id: cartflows or tyche.
	 * @return array Array( carts, templates, history ), plus guests for tyche.
	 */
	private function tables( $source ) {
		global $wpdb;

		if ( 'tyche' === $source ) {
			$suffix = $this->tyche_suffix();

			return array(
				'carts'     => $wpdb->prefix . 'ac_abandoned_cart_history' . $suffix,
				'guests'    => $wpdb->prefix . 'ac_guest_abandoned_cart_history' . $suffix,
				'templates' => $wpdb->prefix . 'ac_email_templates' . $suffix,
				'history'   => $wpdb->prefix . 'ac_sent_history' . $suffix,
			);
		}

		return array(
			'carts'     => $wpdb->prefix . 'cartflows_ca_cart_abandonment',
			'templates' => $wpdb->prefix . 'cartflows_ca_email_templates',
			'history'   => $wpdb->prefix . 'cartflows_ca_email_history',
		);
	}

	/**
	 * The table suffix of the Tyche plugin: "_lite" for the free one, empty for
	 * the pro one, or false when neither ever ran on this site.
	 *
	 * @return string|false
	 */
	private function tyche_suffix() {
		global $wpdb;

		foreach ( array( '_lite', '' ) as $suffix ) {
			if ( $this->exists( $wpdb->prefix . 'ac_abandoned_cart_history' . $suffix ) ) {
				return $suffix;
			}
		}

		return false;
	}

	/**
	 * The source plugins this site has data from.
	 *
	 * @return array Array( 'cartflows', 'tyche', ... ) of those with tables.
	 */
	private function sources() {
		$found = array();
		if ( $this->exists( $this->tables( 'cartflows' )['carts'] ) ) {
			$found[] = 'cartflows';
		}
		if ( false !== $this->tyche_suffix() ) {
			$found[] = 'tyche';
		}

		return $found;
	}

	/**
	 * The name of a source, as the store owner knows it.
	 *
	 * @param string $source Source id.
	 * @return string
	 */
	private function source_label( $source ) {
		if ( 'tyche' === $source ) {
			return __( 'Abandoned Cart Lite / Pro', 'cartwin' );
		}

		return __( 'CartFlows', 'cartwin' );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private function exists( $table ) {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	/**
	 * Whether one of the source plugins is still running on this site.
	 *
	 * @return bool
	 */
	public static function previous_plugin_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			return false;
		}

		return is_plugin_active( self::PLUGIN ) || is_plugin_active( self::PLUGIN_TYCHE );
	}

	/**
	 * What the old plugins left behind on this site, counted the way the import will take it.
	 *
	 * @return array Array( available, carts, open, lost, recovered, templates, sent, active, sources ),
	 *               or only available when no old plugin left data.
	 */
	public function status() {
		global $wpdb;

		$sources = $this->sources();
		if ( ! $sources ) {
			return array( 'available' => false );
		}

		$totals = array(
			'carts'     => 0,
			'open'      => 0,
			'lost'      => 0,
			'recovered' => 0,
			'templates' => 0,
			'sent'      => 0,
		);

		foreach ( $sources as $source ) {
			$tables = $this->tables( $source );

			if ( 'tyche' === $source ) {
				// The Tyche tables: user_id names a real user below the guest marker, a guest row
				// above it. The literals travel as placeholders, so the query mixes no collations.
				$sql = "SELECT COALESCE( SUM( h.recovered_cart > 0 ), 0 ) AS recovered,"
					. ' COALESCE( SUM( h.recovered_cart = 0 AND h.cart_ignored = %s ), 0 ) AS lost,'
					. ' COALESCE( SUM( h.recovered_cart = 0 AND h.cart_ignored <> %s ), 0 ) AS open,'
					. ' COUNT(*) AS carts FROM ' . $tables['carts'] . ' h'
					. ' LEFT JOIN ' . $tables['guests'] . ' g ON h.user_id >= ' . self::TYCHE_GUEST_ID . ' AND g.id = h.user_id'
					. ' LEFT JOIN ' . $wpdb->users . ' u ON h.user_id < ' . self::TYCHE_GUEST_ID . ' AND u.ID = h.user_id'
					. ' WHERE h.abandoned_cart_info <> %s AND COALESCE( NULLIF( g.email_id, %s ), u.user_email, %s ) <> %s';
				$counts = $wpdb->get_row( $wpdb->prepare( $sql, array( '1', '1', '', '', '', '' ) ) );
				$counts = $counts ? $counts : (object) array( 'open' => 0, 'lost' => 0, 'recovered' => 0, 'carts' => 0 );

				$totals['carts']     += (int) $counts->carts;
				$totals['open']      += (int) $counts->open;
				$totals['lost']      += (int) $counts->lost;
				$totals['recovered'] += (int) $counts->recovered;
				$totals['templates'] += $this->exists( $tables['templates'] ) ? (int) $wpdb->get_var( "SELECT COUNT( * ) FROM {$tables['templates']}" ) : 0;
				$totals['sent']      += $this->exists( $tables['history'] ) ? (int) $wpdb->get_var( "SELECT COUNT( * ) FROM {$tables['history']}" ) : 0;
				continue;
			}

			// CartFlows keeps its times in the site's timezone; a cart without one counts as new.
			// Counted the way the import takes the carts, so that "lost" here is "lost" there.
			$usable  = "email <> '' AND cart_contents <> ''";
			$now     = current_time( 'mysql' );
			$cutoff  = get_date_from_gmt( cartwin_shift( cartwin_now(), - DAY_IN_SECONDS * $this->lost_days() ) );
			$minutes = $this->lost_minutes();
			$sql     = "SELECT COALESCE( SUM( order_status = 'normal' ), 0 ) AS open,"
				. ' COALESCE( SUM( order_status = \'abandoned\' AND DATE_ADD( COALESCE( `time`, %s ), INTERVAL %d MINUTE ) > %s ), 0 ) AS recent,'
				. ' COALESCE( SUM( order_status = \'lost\' OR ( order_status = \'abandoned\' AND DATE_ADD( COALESCE( `time`, %s ), INTERVAL %d MINUTE ) <= %s ) ), 0 ) AS lost,'
				. " COALESCE( SUM( order_status = 'completed' ), 0 ) AS recovered FROM {$tables['carts']} WHERE {$usable}";
			$counts = $wpdb->get_row( $wpdb->prepare( $sql, array( $now, $minutes, $cutoff, $now, $minutes, $cutoff ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
			$counts = $counts ? $counts : (object) array( 'open' => 0, 'recent' => 0, 'lost' => 0, 'recovered' => 0 );
			$exists = array(
				'templates' => $this->exists( $tables['templates'] ),
				'history'   => $this->exists( $tables['history'] ),
			);

			$totals['carts']     += (int) ( $counts->open + $counts->recent + $counts->lost + $counts->recovered );
			$totals['open']      += (int) ( $counts->open + $counts->recent );
			$totals['lost']      += (int) $counts->lost;
			$totals['recovered'] += (int) $counts->recovered;
			$totals['templates'] += $exists['templates'] ? (int) $wpdb->get_var( "SELECT COUNT( * ) FROM {$tables['templates']}" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$totals['sent']      += $exists['history'] ? (int) $wpdb->get_var( "SELECT COUNT( * ) FROM {$tables['history']} WHERE email_sent = 1 AND ca_session_id IN ( SELECT session_id FROM {$tables['carts']} WHERE {$usable} )" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return array(
			'available'     => true,
			'carts'         => $totals['carts'],
			'open'          => $totals['open'],
			'lost'          => $totals['lost'],
			'recovered'     => $totals['recovered'],
			'templates'     => $totals['templates'],
			'sent'          => $totals['sent'],
			'active'        => self::previous_plugin_active(),
			'source_labels' => array_map( array( $this, 'source_label' ), $sources ),
		);
	}

	/**
	 * Days after which this plugin counts an abandoned cart as lost.
	 *
	 * @return int
	 */
	private function lost_days() {
		return max( 1, (int) CartWin_Settings::get( 'cart_lost_days' ) );
	}

	/**
	 * Runs the import over every source plugin that left data here.
	 *
	 * @return array Array( ok, message, carts, open, lost, recovered, templates, messages, cancelled,
	 *               existing, skipped, unsent ), or ok and message when there is nothing to import.
	 */
	public function import() {
		$sources = $this->sources();
		if ( ! $sources ) {
			return array( 'ok' => false, 'message' => __( 'Nothing to import: no old cart-recovery plugin left data on this site.', 'cartwin' ) );
		}

		$result = array(
			'ok'        => true,
			'carts'     => 0,
			'open'      => 0,
			'lost'      => 0,
			'recovered' => 0,
			'messages'  => 0,
			'cancelled' => 0,
			'existing'  => 0,
			'skipped'   => 0,
			'unsent'    => 0,
		);

		foreach ( $sources as $source ) {
			if ( 'tyche' === $source ) {
				$this->import_tyche( $result );
			} else {
				$this->import_cartflows( $result );
			}
		}

		if ( $result['carts'] ) {
			CartWin_Data::instance()->unplan_abandoned_carts();
		}

		$parts = array();
		if ( $result['carts'] ) {
			/* translators: 1: carts, 2: open, 3: lost, 4: recovered */
			$parts[] = sprintf( _n( '%1$s cart imported: %2$s open, %3$s lost, %4$s recovered.', '%1$s carts imported: %2$s open, %3$s lost, %4$s recovered.', $result['carts'], 'cartwin' ), number_format_i18n( $result['carts'] ), number_format_i18n( $result['open'] ), number_format_i18n( $result['lost'] ), number_format_i18n( $result['recovered'] ) );
		}
		if ( $result['messages'] ) {
			/* translators: placeholders are replaced with the values shown on the screen. */
			$parts[] = sprintf( _n( '%s email the previous plugin already sent was recorded.', '%s emails the previous plugin already sent were recorded.', $result['messages'], 'cartwin' ), number_format_i18n( $result['messages'] ) );
		}
		if ( $result['cancelled'] ) {
			/* translators: placeholders are replaced with the values shown on the screen. */
			$parts[] = sprintf( _n( '%s email the previous plugin skipped because the order came in was recorded as not sent.', '%s emails the previous plugin skipped because the order came in were recorded as not sent.', $result['cancelled'], 'cartwin' ), number_format_i18n( $result['cancelled'] ) );
		}
		if ( ! $parts ) {
			$parts[] = __( 'Everything was already here.', 'cartwin' );
		}
		if ( $result['existing'] ) {
			/* translators: placeholders are replaced with the values shown on the screen. */
			$parts[] = sprintf( _n( '%s cart was imported before.', '%s carts were imported before.', $result['existing'], 'cartwin' ), number_format_i18n( $result['existing'] ) );
		}
		if ( $result['skipped'] ) {
			/* translators: placeholders are replaced with the values shown on the screen. */
			$parts[] = sprintf( _n( '%s cart was left out: it has no email address or no products.', '%s carts were left out: they have no email address or no products.', $result['skipped'], 'cartwin' ), number_format_i18n( $result['skipped'] ) );
		}

		CartWin_Logger::info( 'import', wp_strip_all_tags( implode( ' ', $parts ) ), $result );

		return array_merge( $result, array( 'message' => implode( ' ', $parts ) ) );
	}

	/**
	 * Imports the carts CartFlows left behind. The shape of the source pipeline:
	 * every cart is read once, deduplicated by its session id, and its recorded
	 * emails are put on record again.
	 *
	 * @param array $result The running totals, updated in place.
	 * @return void
	 */
	private function import_cartflows( array &$result ) {
		global $wpdb;

		$tables  = $this->tables( 'cartflows' );
		$data    = CartWin_Data::instance();
		$history = $this->exists( $tables['history'] );

		/* 1. The names of the old plugin's email templates: imported history is titled after
		 *    them. The templates themselves are not imported — the store keeps its own. */
		$names = array();
		if ( $this->exists( $tables['templates'] ) ) {
			foreach ( (array) $wpdb->get_results( "SELECT * FROM {$tables['templates']} ORDER BY id ASC" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$names[ (string) $row->id ] = (string) $row->template_name;
			}
		}

		/* 2. Carts of every status, in batches, each with the emails already sent for it. */
		$last = 0;
		while ( true ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['carts']} WHERE id > %d ORDER BY id ASC LIMIT %d", array( $last, self::BATCH ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $rows ) {
				break;
			}

			foreach ( $rows as $row ) {
				$last  = (int) $row->id;
				$email = strtolower( sanitize_email( (string) $row->email ) );
				if ( '' === $row->session_id ) {
					$result['skipped']++;
					continue;
				}
				$emails = $history ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . $tables['history'] . ' WHERE ca_session_id = %s ORDER BY id ASC', (string) $row->session_id ) ) : array();

				$this->import_row( $row, $email, $emails, $names, $result );
			}

			if ( count( $rows ) < self::BATCH ) {
				break;
			}
		}
	}

	/**
	 * Imports the carts Abandoned Cart Lite / Pro (Tyche Softwares) left behind.
	 *
	 * The rows are normalised into the same shape the CartFlows pipeline takes,
	 * so both sources share the deduplication, the status rules and the records.
	 *
	 * @param array $result The running totals, updated in place.
	 * @return void
	 */
	private function import_tyche( array &$result ) {
		global $wpdb;

		$tables = $this->tables( 'tyche' );
		if ( ! $this->exists( $tables['carts'] ) ) {
			return;
		}

		// The legacy id of a Tyche cart: "ac_lite_5" or "ac_pro_5", so it never collides
		// with a CartFlows session id, and passes this plugin's id format.
		$prefix = '_lite' === $this->tyche_suffix() ? 'ac_lite_' : 'ac_pro_';

		/* The names of the old templates, for the titles of imported history. */
		$names = array();
		if ( $this->exists( $tables['templates'] ) ) {
			foreach ( (array) $wpdb->get_results( "SELECT * FROM {$tables['templates']} ORDER BY id ASC" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$names[ (string) $row->id ] = (string) $row->email_name;
			}
		}

		$last = 0;
		while ( true ) {
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT h.*, COALESCE( NULLIF( g.email_id, '' ), u.user_email, '' ) AS email,
						COALESCE( g.first_name, '' ) AS guest_first, COALESCE( g.last_name, '' ) AS guest_last
					FROM {$tables['carts']} h
					LEFT JOIN {$tables['guests']} g ON h.user_id >= " . self::TYCHE_GUEST_ID . ' AND g.id = h.user_id
					LEFT JOIN ' . $wpdb->users . " u ON h.user_id < " . self::TYCHE_GUEST_ID . ' AND u.ID = h.user_id
					WHERE h.id > %d AND h.abandoned_cart_info <> %s
						AND COALESCE( NULLIF( g.email_id, %s ), u.user_email, %s ) <> %s
					ORDER BY h.id ASC LIMIT %d',
					array( $last, '', '', '', '', self::BATCH )
				)
			);
			if ( ! $rows ) {
				break;
			}

			foreach ( $rows as $raw ) {
				$last = (int) $raw->id;
				$row  = $this->tyche_row( $raw, $prefix );
				if ( '' === $row->email ) {
					$result['skipped']++;
					continue;
				}

				$emails = array();
				if ( $this->exists( $tables['history'] ) ) {
					foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . $tables['history'] . ' WHERE abandoned_order_id = %d ORDER BY id ASC', (int) $raw->id ) ) as $sent_row ) {
						$emails[] = $this->tyche_history( $sent_row );
					}
				}

				$this->import_row( $row, $row->email, $emails, $names, $result );
			}

			if ( count( $rows ) < self::BATCH ) {
				break;
			}
		}
	}

	/**
	 * Turns one source row into a cart here, deduplicating by its session id,
	 * and puts the emails recorded for it on record again. Shared by both
	 * sources: the row already carries the same fields either way.
	 *
	 * @param object $row    Normalised row of the source.
	 * @param string $email  Email address, lower case.
	 * @param array  $emails Recorded emails of the cart, normalised.
	 * @param array  $names  Old template id => name, for the titles.
	 * @param array  $result The running totals, updated in place.
	 * @return void
	 */
	private function import_row( $row, $email, array $emails, array $names, array &$result ) {
		$data = CartWin_Data::instance();

		$here = $data->get_cart_by_legacy_id( (string) $row->session_id );
		if ( $here ) {
			// Imported before. Only an email of the old plugin that is not on record for it is added.
			$result['existing']++;
			$added               = $this->record_history( $emails, (int) $here['id'], $names, (string) $row->coupon_code );
			$result['messages']  += $added['sent'];
			$result['cancelled'] += $added['cancelled'];
			return;
		}

		$items = $this->convert_items( maybe_unserialize( (string) $row->cart_contents ) );
		if ( ! $items || '' === $email ) {
			$result['skipped']++;
			return;
		}

		$sent = 0;
		foreach ( $emails as $email_row ) {
			if ( 1 === (int) $email_row->email_sent ) {
				$sent++;
			}
		}

		$cart    = $this->cart( $row, $email, $items, $sent );
		$cart_id = $data->insert_cart( $cart );
		if ( ! $cart_id ) {
			$result['skipped']++;
			return;
		}
		$result['carts']++;
		$bucket = CartWin_Data::STATUS_COMPLETED === $cart['status'] ? 'recovered' : ( CartWin_Data::STATUS_LOST === $cart['status'] ? 'lost' : 'open' );
		$result[ $bucket ]++;

		$added               = $this->record_history( $emails, $cart_id, $names, (string) $row->coupon_code );
		$result['messages']  += $added['sent'];
		$result['cancelled'] += $added['cancelled'];
		$result['unsent']    += $added['unsent'];
	}

	/**
	 * Normalises one Tyche cart row into the shape the shared pipeline takes.
	 *
	 * @param object $raw    Row of the Tyche cart history table, with the email joined in.
	 * @param string $prefix Prefix of the legacy id: "ac_lite_" or "ac_pro_".
	 * @return object
	 */
	private function tyche_row( $raw, $prefix ) {
		$items = (array) maybe_unserialize( (string) $raw->abandoned_cart_info );
		$total = 0.0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$total += (float) ( $item['line_subtotal'] ?? 0 ) + (float) ( $item['line_subtotal_tax'] ?? 0 );
		}

		if ( (int) $raw->recovered_cart > 0 ) {
			$status = 'completed';
		} elseif ( '1' === (string) $raw->cart_ignored ) {
			$status = 'lost';
		} else {
			$status = 'abandoned';
		}

		$customer = array();
		foreach ( array( 'guest_first' => 'first_name', 'guest_last' => 'last_name' ) as $from => $key ) {
			if ( '' !== (string) ( $raw->$from ?? '' ) ) {
				$customer[ 'wcf_billing_' . $key ] = (string) $raw->$from;
			}
		}

		return (object) array(
			'id'                 => (int) $raw->id,
			'session_id'         => $prefix . (int) $raw->id,
			'email'              => strtolower( sanitize_email( (string) $raw->email ) ),
			'cart_contents'      => serialize( $items ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the row follows the layout of the other plugin's table; import_row() reads it back in this same request, and nothing is stored.
			'other_fields'       => $customer ? serialize( $customer ) : '', // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- same as cart_contents.
			'cart_total'         => round( $total, 2 ),
			'time'               => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', max( 0, (int) $raw->abandoned_cart_time ) ) ),
			'order_status'       => $status,
			'unsubscribed'       => 0,
			'coupon_code'        => '',
			'order_id'           => (int) $raw->recovered_cart,
		);
	}

	/**
	 * Normalises one Tyche sent-history row. The rows exist only for emails
	 * that did go out, so every one arrives as sent.
	 *
	 * @param object $raw Row of the Tyche sent history table.
	 * @return object
	 */
	private function tyche_history( $raw ) {
		return (object) array(
			'ca_session_id'  => '',
			'email_sent'     => 1,
			'template_id'    => isset( $raw->template_id ) ? (string) $raw->template_id : '',
			'scheduled_time' => (string) $raw->sent_time,
			'coupon_code'    => '',
		);
	}

	/**
	 * The status an old cart arrives with.
	 *
	 * The old plugin's statuses mean the same as here, with one addition: an abandoned cart
	 * that has been abandoned for longer than this plugin's "lost" setting would be marked
	 * lost by the engine on its first run anyway, and planned in the meantime. It arrives
	 * as lost at once, so nothing is ever sent for it.
	 *
	 * @param object $row Row of the old plugin.
	 * @return string
	 */
	private function status_of( $row ) {
		if ( 'completed' === $row->order_status ) {
			return CartWin_Data::STATUS_COMPLETED;
		}
		if ( 'lost' === $row->order_status ) {
			return CartWin_Data::STATUS_LOST;
		}
		if ( 'abandoned' === $row->order_status ) {
			$cutoff = cartwin_shift( cartwin_now(), - DAY_IN_SECONDS * $this->lost_days() );

			return cartwin_time( $this->abandoned_at( $row ) ) <= cartwin_time( $cutoff ) ? CartWin_Data::STATUS_LOST : CartWin_Data::STATUS_ABANDONED;
		}

		return CartWin_Data::STATUS_NORMAL;
	}

	/**
	 * When an old cart counts as abandoned: its time plus the quiet minutes of this plugin.
	 *
	 * @param object $row Row of the old plugin.
	 * @return string GMT datetime.
	 */
	private function abandoned_at( $row ) {
		return cartwin_shift( $this->gmt( (string) $row->time ), $this->lost_minutes() * MINUTE_IN_SECONDS );
	}

	/**
	 * Minutes without activity before a cart counts as abandoned, as set for this plugin.
	 *
	 * @return int
	 */
	private function lost_minutes() {
		return max( 1, (int) CartWin_Settings::get( 'cart_lost_minutes' ) );
	}

	/**
	 * Builds the cart row for an old cart.
	 *
	 * @param object $row   Row of the old plugin.
	 * @param string $email Email address, lower case.
	 * @param array  $items Converted items.
	 * @param int    $sent  Number of emails the old plugin sent for this cart.
	 * @return array
	 */
	private function cart( $row, $email, array $items, $sent ) {
		$customer = $this->convert_customer( maybe_unserialize( (string) $row->other_fields ) );
		$captured = $this->gmt( (string) $row->time );
		$status   = $this->status_of( $row );
		// Once a cart was recovered, the old plugin wrote the order's total over the cart's own one
		// and kept the latter as "original_cart_total".
		$total = property_exists( $row, 'original_cart_total' ) && (float) $row->original_cart_total > 0 ? (float) $row->original_cart_total : (float) $row->cart_total;
		$cart  = array(
			'legacy_id'    => (string) $row->session_id,
			'email'        => $email,
			'first_name'   => $customer['first_name'],
			'last_name'    => $customer['last_name'],
			'cart_contents' => wp_json_encode( $items ),
			'other_fields' => wp_json_encode( $customer['fields'] ),
			'cart_total'   => $total,
			'currency'     => get_woocommerce_currency(),
			'status'       => $status,
			// A follow-up went out before, so a later order of this customer counts as recovered.
			'reminded'     => $sent ? 1 : 0,
			'unsubscribed' => (int) $row->unsubscribed,
			'coupon_code'  => (string) $row->coupon_code,
			'cart_time'    => $captured,
			'items'        => $items,
		);

		if ( CartWin_Data::STATUS_NORMAL !== $status ) {
			$cart['abandoned_at'] = $this->abandoned_at( $row );
		}
		if ( CartWin_Data::STATUS_COMPLETED === $status ) {
			$order = $this->recovered_order( $row, $email, $captured );

			$cart['recovered']          = $sent ? 1 : 0;
			$cart['recovered_order_id'] = $order ? $order->get_id() : 0;
			$cart['recovered_total']    = $order ? (float) $order->get_total() : (float) $row->cart_total;
			if ( $order && $order->get_date_created() ) {
				$cart['completed_at'] = gmdate( 'Y-m-d H:i:s', $order->get_date_created()->getTimestamp() );
			}
		}

		return $cart;
	}

	/**
	 * Puts the emails the old plugin recorded for a cart on record here, each once.
	 *
	 * An email is recognised by its template, its time and its status. So a record that went
	 * missing, or an import that was cut short, is completed on the next run, and nothing is
	 * ever on record twice.
	 *
	 * The old plugin's flags are: 1 = sent, 0 = queued there and not sent yet, -1 = skipped
	 * because the order came in. The queued ones are not taken over: whether a follow-up goes
	 * out for the cart from now on is decided by this plugin's own sequence.
	 *
	 * @param array  $emails      Rows of the old history of the cart.
	 * @param int    $cart_id     Cart.
	 * @param array  $template_map Old template id => id here.
	 * @param array  $names       Old template id => name.
	 * @param string $cart_coupon Coupon code of the cart, for emails without one of their own.
	 * @return array Array( sent, cancelled, unsent ): what this call added, and what it left.
	 */
	private function record_history( array $emails, $cart_id, array $names, $cart_coupon ) {
		global $wpdb;

		$added = array( 'sent' => 0, 'cancelled' => 0, 'unsent' => 0 );
		if ( ! $emails ) {
			return $added;
		}

		$data      = CartWin_Data::instance();
		$on_record = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT title, scheduled_at, status FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE cart_id = %d', $cart_id ) ) as $known ) {
			// The record's own title, time and status identify it — never the template it was
			// once tied to: the store may have deleted that template since.
			$on_record[ (string) $known->title . '|' . (string) $known->scheduled_at . '|' . (string) $known->status ] = true;
		}

		foreach ( $emails as $email_row ) {
			$flag = (int) $email_row->email_sent;
			if ( 0 === $flag ) {
				$added['unsent']++;
				continue;
			}
			$name  = (string) ( $names[ (string) $email_row->template_id ] ?? '' );
			if ( '' === $name && '' === (string) $email_row->template_id ) {
				// A source that does not note which template an email used.
				$name = __( 'Email from the previous plugin', 'cartwin' );
			}
			$when  = $this->gmt( (string) $email_row->scheduled_time );
			$status = 1 === $flag ? CartWin_Data::MSG_SENT : CartWin_Data::MSG_CANCELLED;
			$key    = $name . '|' . $when . '|' . $status;
			if ( isset( $on_record[ $key ] ) ) {
				continue;
			}

			$saved = $data->insert_message(
				array(
					'cart_id'      => $cart_id,
					'template_id'  => 0,
					'channel'      => 'email',
					'title'        => $name,
					'status'       => $status,
					'scheduled_at' => $when,
					'sent_at'      => 1 === $flag ? $when : '',
					'note'         => 1 === $flag ? __( 'Imported from the previous plugin.', 'cartwin' ) : __( 'Not sent: the customer had placed the order. (Previous plugin.)', 'cartwin' ),
					'coupon_code'  => (string) ( '' !== (string) $email_row->coupon_code ? $email_row->coupon_code : $cart_coupon ),
				)
			);
			if ( false !== $saved ) {
				$added[ 1 === $flag ? 'sent' : 'cancelled' ]++;
				$on_record[ $key ] = true;
			}
		}

		return $added;
	}

	/**
	 * The order that recovered a cart: the one the old plugin noted, or else the first order of
	 * this customer within 30 days after the cart that counts as a purchase.
	 *
	 * @param object $row      Row of the old plugin.
	 * @param string $email    Email address.
	 * @param string $captured GMT datetime of the cart.
	 * @return WC_Order|null
	 */
	private function recovered_order( $row, $email, $captured ) {
		if ( property_exists( $row, 'order_id' ) && (int) $row->order_id ) {
			$order = wc_get_order( (int) $row->order_id );
			if ( $order ) {
				return $order;
			}
		}
		if ( '' === $email ) {
			return null;
		}

		$from = cartwin_time( $captured ) - DAY_IN_SECONDS;
		$until = $from + 31 * DAY_IN_SECONDS;
		// The statuses that count as a purchase are those of the engine. The setting is named after
		// what happens to the cart once such an order comes in: it is excluded from further follow-ups.
		$purchases = array_map( 'strval', (array) CartWin_Settings::get( 'exclude_order_statuses' ) );
		foreach ( (array) wc_get_orders( array( 'billing_email' => $email, 'limit' => 500, 'orderby' => 'date', 'order' => 'ASC' ) ) as $order ) {
			$date = $order->get_date_created();
			if ( $date && in_array( $order->get_status(), $purchases, true ) ) {
				$stamp = $date->getTimestamp();
				if ( $stamp >= $from && $stamp <= $until ) {
					return $order;
				}
				if ( $stamp > $until ) {
					break;
				}
			}
		}

		return null;
	}

	/**
	 * A date of the old plugin (site timezone) as GMT. None, or one from before 2001, counts as "now".
	 *
	 * @param string $local Date and time.
	 * @return string GMT datetime.
	 */
	private function gmt( $local ) {
		$gmt = '' !== (string) $local ? get_gmt_from_date( $local ) : '';

		return $gmt && cartwin_time( $gmt ) > 946684800 ? $gmt : cartwin_now();
	}

	/**
	 * Converts the old plugin's stored cart items into this plugin's format.
	 *
	 * @param mixed $legacy Unserialized cart contents.
	 * @return array
	 */
	private function convert_items( $legacy ) {
		$items = array();
		if ( ! is_array( $legacy ) ) {
			return $items;
		}

		foreach ( $legacy as $item ) {
			if ( ! is_array( $item ) || empty( $item['product_id'] ) || isset( $item['bundled_by'] ) ) {
				continue;
			}
			$items[] = array(
				'product_id'   => (int) $item['product_id'],
				'variation_id' => ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : 0,
				'variation'    => isset( $item['variation'] ) && is_array( $item['variation'] ) ? array_map( 'strval', $item['variation'] ) : array(),
				'quantity'     => isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1,
				'line_total'   => isset( $item['line_total'] ) ? (float) $item['line_total'] : 0,
				'line_tax'     => isset( $item['line_tax'] ) ? (float) $item['line_tax'] : 0,
				// Names, prices and images are looked up from the live product when an email is written.
				'name'         => '',
				'sku'          => '',
				'price'        => 0,
				'image'        => '',
				'url'          => '',
			);
		}

		return $items;
	}

	/**
	 * Converts the old plugin's stored address fields.
	 *
	 * The old plugin stores keys such as "wcf_billing_city".
	 *
	 * @param mixed $legacy Unserialized other fields.
	 * @return array Array( first_name, last_name, fields ).
	 */
	private function convert_customer( $legacy ) {
		$result = array(
			'first_name' => '',
			'last_name'  => '',
			'fields'     => array(
				'billing'  => array(),
				'shipping' => array(),
			),
		);
		if ( ! is_array( $legacy ) ) {
			return $result;
		}

		$allowed = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );
		foreach ( $legacy as $key => $value ) {
			if ( ! is_scalar( $value ) || '' === trim( (string) $value ) || ! preg_match( '/^wcf_(billing|shipping)_([a-z0-9_]+)$/', strtolower( (string) $key ), $match ) || ! in_array( $match[2], $allowed, true ) ) {
				continue;
			}
			$result['fields'][ $match[1] ][ $match[2] ] = sanitize_text_field( (string) $value );
		}

		foreach ( array( 'first_name', 'last_name' ) as $key ) {
			$result[ $key ] = (string) ( $result['fields']['billing'][ $key ] ?? '' );
			if ( '' === $result[ $key ] ) {
				$result[ $key ] = (string) ( $result['fields']['shipping'][ $key ] ?? '' );
			}
		}

		return $result;
	}
}
