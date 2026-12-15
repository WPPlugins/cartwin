<?php
/**
 * Data access for the five custom tables: carts, cart items, messages, templates and rules.
 *
 * Nothing outside this class talks to the plugin's tables directly.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

// Every query here is prepared; the table names come from CartWin_Install::tables(), a fixed map.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin reads and writes its own tables; their rows change with every capture and every engine run, so a cached result would show carts that are gone or outdated.

final class CartWin_Data {

	const STATUS_NORMAL    = 'normal';
	const STATUS_ABANDONED = 'abandoned';
	const STATUS_COMPLETED = 'completed';
	const STATUS_LOST      = 'lost';

	const MSG_PENDING   = 'pending';
	const MSG_SENDING   = 'sending';
	const MSG_SENT      = 'sent';
	const MSG_FAILED    = 'failed';
	const MSG_SKIPPED   = 'skipped';
	const MSG_CANCELLED = 'cancelled';

	/**
	 * Stands for "no date" in DATETIME columns.
	 */
	const NIL = '1970-01-01 00:00:00';

	const CHANNELS = array( 'email', 'sms', 'whatsapp' );

	/**
	 * @var CartWin_Data|null
	 */
	private static $instance = null;

	/**
	 * Order ids already handled during this request.
	 *
	 * @var array
	 */
	private $handled_orders = array();

	/**
	 * Column => placeholder for the carts table.
	 *
	 * @var array
	 */
	private $cart_formats = array(
		'token'              => '%s',
		'user_id'            => '%d',
		'email'              => '%s',
		'phone'              => '%s',
		'first_name'         => '%s',
		'last_name'          => '%s',
		'cart_contents'      => '%s',
		'other_fields'       => '%s',
		'cart_total'         => '%f',
		'currency'           => '%s',
		'language'           => '%s',
		'status'             => '%s',
		'reminded'           => '%d',
		'planned'            => '%d',
		'recovered'          => '%d',
		'recovered_order_id' => '%d',
		'recovered_total'    => '%f',
		'unsubscribed'       => '%d',
		'unsubscribed_at'    => '%s',
		'consent'            => '%d',
		'coupon_code'        => '%s',
		'legacy_id'          => '%s',
		'cart_time'          => '%s',
		'abandoned_at'       => '%s',
		'completed_at'       => '%s',
	);

	/**
	 * Column => placeholder for the messages table.
	 *
	 * @var array
	 */
	private $message_formats = array(
		'cart_id'      => '%d',
		'template_id'  => '%d',
		'channel'      => '%s',
		'title'        => '%s',
		'status'       => '%s',
		'scheduled_at' => '%s',
		'sent_at'      => '%s',
		'note'         => '%s',
		'track_token'  => '%s',
		'opened_at'    => '%s',
		'open_count'   => '%d',
		'clicked_at'   => '%s',
		'click_count'  => '%d',
		'unsubscribed_at' => '%s',
		'coupon_code'  => '%s',
		'gateway_id'   => '%s',
		'attempts'     => '%d',
		'subject'      => '%s',
	);

	/**
	 * Singleton.
	 *
	 * @return CartWin_Data
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
	}

	/* ------------------------------------------------------------------ *
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Encodes a value as JSON, never returning false.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function json( $value ) {
		$encoded = wp_json_encode( $value );

		return false === $encoded ? '[]' : $encoded;
	}

	/**
	 * Decodes a JSON column.
	 *
	 * @param string $json     Raw column value.
	 * @param array  $fallback Used when the value is not a JSON array.
	 * @return array
	 */
	private function decode( $json, array $fallback = array() ) {
		$value = json_decode( (string) $json, true );

		return is_array( $value ) ? $value : $fallback;
	}

	/**
	 * Converts a stored date into '' when it is the "not set" marker.
	 *
	 * @param mixed $date Stored date.
	 * @return string
	 */
	private function read_date( $date ) {
		return ( self::NIL === $date || null === $date ) ? '' : (string) $date;
	}

	/**
	 * Converts '' into the "not set" marker for storage.
	 *
	 * @param mixed $date Date.
	 * @return string
	 */
	private function write_date( $date ) {
		return $date ? (string) $date : self::NIL;
	}

	/**
	 * Returns a short, sanitized string from an array.
	 *
	 * @param array  $data   Source.
	 * @param string $key    Key.
	 * @param int    $length Maximum length.
	 * @return string
	 */
	private function clip( array $data, $key, $length ) {
		return isset( $data[ $key ] ) ? substr( sanitize_text_field( (string) $data[ $key ] ), 0, $length ) : '';
	}

	/**
	 * Filters a payload down to known columns and builds the matching placeholder list.
	 *
	 * @param array $formats Column => placeholder map.
	 * @param array $data    Columns to write.
	 * @param array $dates   Date columns.
	 * @return array Array( data, formats ).
	 */
	private function prepare_payload( array $formats, array $data, array $dates = array() ) {
		$clean      = array();
		$clean_args = array();

		foreach ( $data as $column => $value ) {
			if ( ! array_key_exists( $column, $formats ) ) {
				continue;
			}
			if ( in_array( $column, $dates, true ) ) {
				$value = $this->write_date( $value );
			}
			$clean[ $column ]      = $value;
			$clean_args[ $column ] = $formats[ $column ];
		}

		return array( $clean, array_values( $clean_args ) );
	}

	/* ------------------------------------------------------------------ *
	 * Carts
	 * ------------------------------------------------------------------ */

	/**
	 * Converts a database row into a cart array.
	 *
	 * @param object|null $row Row.
	 * @return array|null
	 */
	public function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}

		return array(
			'id'                 => (int) $row->id,
			'token'              => (string) $row->token,
			'user_id'            => (int) $row->user_id,
			'email'              => (string) $row->email,
			'phone'              => (string) $row->phone,
			'first_name'         => (string) $row->first_name,
			'last_name'          => (string) $row->last_name,
			'cart_total'         => (float) $row->cart_total,
			'currency'           => (string) $row->currency,
			'language'           => (string) $row->language,
			'status'             => (string) $row->status,
			'reminded'           => (int) $row->reminded,
			'planned'            => (int) $row->planned,
			'recovered'          => (int) $row->recovered,
			'recovered_order_id' => (int) $row->recovered_order_id,
			'recovered_total'    => (float) $row->recovered_total,
			'unsubscribed'       => (int) $row->unsubscribed,
			'consent'            => (int) $row->consent,
			'coupon_code'        => (string) $row->coupon_code,
			'legacy_id'          => (string) $row->legacy_id,
			'cart_time'          => $this->read_date( $row->cart_time ),
			'abandoned_at'       => $this->read_date( $row->abandoned_at ),
			'completed_at'       => $this->read_date( $row->completed_at ),
			'unsubscribed_at'    => $this->read_date( $row->unsubscribed_at ),
			'items'              => $this->decode( $row->cart_contents ),
			'fields'             => $this->decode( $row->other_fields ),
		);
	}

	/**
	 * Returns one cart.
	 *
	 * @param int $cart_id Cart id.
	 * @return array|null
	 */
	public function get_cart( $cart_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE id = %d', (int) $cart_id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.

		return $this->hydrate( $row );
	}

	/**
	 * Returns one cart by its secret token.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	public function get_cart_by_token( $token ) {
		global $wpdb;

		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			return null;
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE token = %s', $token ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.

		return $this->hydrate( $row );
	}

	/**
	 * Returns one cart by the session id it had in the plugin it was imported from.
	 *
	 * @param string $legacy_id Legacy session id.
	 * @return array|null
	 */
	public function get_cart_by_legacy_id( $legacy_id ) {
		global $wpdb;

		$legacy_id = (string) $legacy_id;
		if ( ! preg_match( '/^[A-Za-z0-9_]{8,64}$/', $legacy_id ) ) {
			return null;
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE legacy_id = %s ORDER BY id DESC LIMIT 1', $legacy_id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.

		return $this->hydrate( $row );
	}

	/**
	 * Returns the newest open (not completed, not lost) cart a capture belongs to.
	 *
	 * A cart is adopted through the visitor's own token, or through the account of
	 * a logged-in customer. An email address alone never adopts a cart: the capture
	 * endpoint is public, and anyone could name another shopper's address and write
	 * into their cart.
	 *
	 * @param string $token   Cart token.
	 * @param int    $user_id User id.
	 * @return array|null
	 */
	private function get_open_cart( $token = '', $user_id = 0 ) {
		global $wpdb;

		$lookups = array();
		if ( preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			$lookups[] = array( 'token', '%s', $token );
		}
		if ( $user_id ) {
			$lookups[] = array( 'user_id', '%d', (int) $user_id );
		}

		foreach ( $lookups as $lookup ) {
			$row = $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the placeholder comes from the lookup above and matches its value.
					'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE ' . $lookup[0] . ' = ' . $lookup[1] . " AND status IN (%s, %s) ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
					array( $lookup[2], self::STATUS_NORMAL, self::STATUS_ABANDONED )
				)
			);
			if ( $row ) {
				return $this->hydrate( $row );
			}
		}

		return null;
	}

	/**
	 * Returns all open carts that belong to an order's customer.
	 *
	 * @param int    $user_id Customer user id.
	 * @param string $email   Billing email.
	 * @param string $token   Optional cart token from the visitor's cookie.
	 * @return array
	 */
	public function get_open_carts_for_customer( $user_id, $email, $token = '' ) {
		global $wpdb;

		$where = array();
		$args  = array();
		if ( $user_id ) {
			$where[] = 'user_id = %d';
			$args[]  = (int) $user_id;
		}
		if ( $email ) {
			$where[] = 'email = %s';
			$args[]  = strtolower( (string) $email );
		}
		if ( preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			$where[] = 'token = %s';
			$args[]  = $token;
		}
		if ( ! $where ) {
			return array();
		}

		$rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the placeholders come from $where and the two statuses; every value is in the array below.
				'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE status IN (%s, %s) AND ( ' . implode( ' OR ', $where ) . ' ) ORDER BY id DESC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array_merge( array( self::STATUS_NORMAL, self::STATUS_ABANDONED ), $args )
			)
		);

		return array_values( array_filter( array_map( array( $this, 'hydrate' ), (array) $rows ) ) );
	}

	/**
	 * Creates or refreshes a cart from a capture.
	 *
	 * A visitor has at most one open cart. When they return to an abandoned
	 * cart the clock restarts and its queued messages are cancelled. A cart is
	 * only picked up through the visitor's token or a logged-in customer's
	 * account; an email address alone starts a new cart (the capture endpoint
	 * is public, and an address is not a proof of ownership).
	 *
	 * @param array $data Token, user_id, email, phone, first_name, last_name, items, fields, cart_total, currency, language, consent.
	 * @return array|null Cart with the extra key "is_new", or null when the cart could not be saved.
	 */
	public function save_capture( array $data ) {
		global $wpdb;

		$now     = cartwin_now();
		$token   = isset( $data['token'] ) ? (string) $data['token'] : '';
		$user_id = isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0;
		$email   = isset( $data['email'] ) ? strtolower( sanitize_email( (string) $data['email'] ) ) : '';
		$phone   = isset( $data['phone'] ) ? (string) $data['phone'] : '';
		$items   = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();
		$fields  = isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array();

		$cart     = $this->get_open_cart( $token, $user_id );
		$is_new   = null === $cart;
		$returned = $cart && self::STATUS_ABANDONED === $cart['status'];

		$payload = array(
			'user_id'       => $user_id,
			'email'         => $email,
			'phone'         => $phone,
			'first_name'    => $this->clip( $data, 'first_name', 100 ),
			'last_name'     => $this->clip( $data, 'last_name', 100 ),
			'cart_contents' => $this->json( $items ),
			'other_fields'  => $this->json( $fields ),
			'cart_total'    => round( isset( $data['cart_total'] ) ? (float) $data['cart_total'] : 0, 4 ),
			'currency'      => $this->clip( $data, 'currency', 8 ),
			'language'      => $this->clip( $data, 'language', 10 ),
			// Consent once given stays on record: a later capture that carries no consent box
			// (the order POST after "No, thanks") keeps the address, so it keeps the consent too.
			'consent'       => ! empty( $data['consent'] ) || ( $cart && ! empty( $cart['consent'] ) ) ? 1 : 0,
			'status'        => self::STATUS_NORMAL,
			'planned'       => 0,
			'cart_time'     => $now,
			'abandoned_at'  => '',
		);

		// Keep details the visitor did not type again this time.
		if ( $cart ) {
			foreach ( array( 'email', 'phone', 'first_name', 'last_name' ) as $key ) {
				if ( '' === $payload[ $key ] ) {
					$payload[ $key ] = $cart[ $key ];
				}
			}
			if ( (int) $cart['user_id'] ) {
				$payload['user_id'] = (int) $cart['user_id'];
			}
		}

		if ( $is_new ) {
			$token                   = cartwin_token();
			$payload['token']        = $token;
			$payload['unsubscribed'] = $this->is_contact_unsubscribed( $email, $phone ) ? 1 : 0;

			list( $clean, $formats ) = $this->prepare_payload( $this->cart_formats, $payload, array( 'cart_time', 'abandoned_at' ) );
			if ( false === $wpdb->insert( CartWin_Install::table( 'carts' ), $clean, $formats ) ) {
				return null;
			}
			$cart_id = (int) $wpdb->insert_id;
		} else {
			$cart_id = (int) $cart['id'];
			// The cart keeps the moment it was abandoned: the reports count every cart that was abandoned once,
			// including those whose shopper came back and ordered.
			unset( $payload['abandoned_at'] );

			if ( $returned ) {
				$this->cancel_pending( $cart_id, __( 'Customer came back.', 'cartwin' ) );
			}
			list( $clean, $formats ) = $this->prepare_payload( $this->cart_formats, $payload, array( 'cart_time', 'abandoned_at' ) );
			$wpdb->update( CartWin_Install::table( 'carts' ), $clean, array( 'id' => $cart_id ), $formats, array( '%d' ) );
		}

		$this->replace_items( $cart_id, $items );

		$cart = $this->get_cart( $cart_id );
		if ( $cart ) {
			$cart['is_new'] = $is_new;
		}

		return $cart;
	}

	/**
	 * Inserts a complete cart in one go, for imports.
	 *
	 * @param array $data Cart columns, plus "items" for the item rows.
	 * @return int Cart id, or 0 when the cart could not be inserted.
	 */
	public function insert_cart( array $data ) {
		global $wpdb;

		$defaults = array(
			'token'              => cartwin_token(),
			'user_id'            => 0,
			'email'              => '',
			'phone'              => '',
			'first_name'         => '',
			'last_name'          => '',
			'cart_contents'      => '[]',
			'other_fields'       => '{}',
			'cart_total'         => 0,
			'currency'           => '',
			'language'           => '',
			'status'             => self::STATUS_NORMAL,
			'reminded'           => 0,
			'planned'            => 0,
			'recovered'          => 0,
			'recovered_order_id' => 0,
			'recovered_total'    => 0,
			'unsubscribed'       => 0,
			'consent'            => 0,
			'coupon_code'        => '',
			'legacy_id'          => '',
			'cart_time'          => cartwin_now(),
			'abandoned_at'       => '',
			'completed_at'       => '',
			'unsubscribed_at'    => '',
		);
		$payload   = array_replace( $defaults, array_intersect_key( $data, $defaults ) );
		$date_keys = array( 'cart_time', 'abandoned_at', 'completed_at', 'unsubscribed_at' );

		list( $clean, $formats ) = $this->prepare_payload( $this->cart_formats, $payload, $date_keys );
		if ( false === $wpdb->insert( CartWin_Install::table( 'carts' ), $clean, $formats ) ) {
			return 0;
		}

		$cart_id = (int) $wpdb->insert_id;
		if ( ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
			$this->replace_items( $cart_id, $data['items'] );
		}

		return $cart_id;
	}

	/**
	 * Replaces the normalised item rows of a cart.
	 *
	 * @param int   $cart_id Cart id.
	 * @param array $items   Cart items from the snapshot.
	 */
	private function replace_items( $cart_id, array $items ) {
		global $wpdb;

		$table = CartWin_Install::table( 'items' );
		$wpdb->delete( $table, array( 'cart_id' => $cart_id ), array( '%d' ) );

		foreach ( $items as $item ) {
			if ( empty( $item['product_id'] ) ) {
				continue;
			}
			$wpdb->insert(
				$table,
				array(
					'cart_id'      => $cart_id,
					'product_id'   => absint( $item['product_id'] ),
					'variation_id' => isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0,
					'quantity'     => isset( $item['quantity'] ) ? (int) $item['quantity'] : 1,
					'line_total'   => isset( $item['line_total'] ) ? round( (float) $item['line_total'] + ( isset( $item['line_tax'] ) ? (float) $item['line_tax'] : 0 ), 4 ) : 0,
				),
				array( '%d', '%d', '%d', '%d', '%f' )
			);
		}
	}

	/**
	 * Whether the given email or phone asked not to be contacted.
	 *
	 * @param string $email Email.
	 * @param string $phone Phone.
	 * @return bool
	 */
	public function is_contact_unsubscribed( $email, $phone = '' ) {
		global $wpdb;

		$email = strtolower( (string) $email );
		$phone = (string) $phone;

		$where = array();
		$args  = array();
		if ( '' !== $email ) {
			$where[] = 'email = %s';
			$args[]  = $email;
		}
		if ( '' !== $phone ) {
			$where[] = 'phone = %s';
			$args[]  = $phone;
		}
		if ( ! $where ) {
			return false;
		}

		return (bool) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT id FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE unsubscribed = 1 AND ( ' . implode( ' OR ', $where ) . ' ) LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name from the plugin's fixed map; the placeholders come from $where and every value is in $args.
				$args
			)
		);
	}

	/**
	 * Updates chosen columns of a cart.
	 *
	 * @param int   $cart_id Cart id.
	 * @param array $data    Column => value.
	 * @return bool False only when the query itself failed.
	 */
	public function update_cart( $cart_id, array $data ) {
		global $wpdb;

		if ( ! $data ) {
			return true;
		}
		list( $clean, $formats ) = $this->prepare_payload(
			$this->cart_formats,
			$data,
			array( 'cart_time', 'abandoned_at', 'completed_at', 'unsubscribed_at' )
		);
		if ( ! $clean ) {
			return true;
		}

		return false !== $wpdb->update( CartWin_Install::table( 'carts' ), $clean, array( 'id' => (int) $cart_id ), $formats, array( '%d' ) );
	}

	/**
	 * Moves quiet carts to "abandoned".
	 *
	 * @param int $lost_minutes Minutes of inactivity before a cart counts as abandoned.
	 * @param int $limit        Maximum number of carts per run.
	 * @return array The carts that just became abandoned.
	 */
	public function mark_abandoned( $lost_minutes, $limit = 500 ) {
		global $wpdb;

		$minutes = max( 1, (int) $lost_minutes );
		$cutoff  = cartwin_shift( cartwin_now(), - MINUTE_IN_SECONDS * $minutes );
		$ids     = $wpdb->get_col( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT id FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE status = %s AND cart_time <= %s ORDER BY id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::STATUS_NORMAL, $cutoff, $limit )
			)
		);

		$abandoned = array();
		foreach ( (array) $ids as $id ) {
			$cart = $this->get_cart( $id );
			if ( ! $cart ) {
				continue;
			}
			$this->update_cart(
				$cart['id'],
				array(
					'status'       => self::STATUS_ABANDONED,
					'abandoned_at' => cartwin_shift( $cart['cart_time'], MINUTE_IN_SECONDS * $minutes ),
				)
			);
			$cart['status']       = self::STATUS_ABANDONED;
			$cart['abandoned_at'] = cartwin_shift( $cart['cart_time'], MINUTE_IN_SECONDS * $minutes );
			$abandoned[]          = $cart;
		}

		return $abandoned;
	}

	/**
	 * Moves long-abandoned carts whose sequence has finished to "lost".
	 *
	 * @param int $lost_days Days before an abandoned cart counts as lost.
	 * @return int Number of carts.
	 */
	public function mark_lost( $lost_days ) {
		global $wpdb;

		$cutoff = cartwin_shift( cartwin_now(), - DAY_IN_SECONDS * max( 1, (int) $lost_days ) );

		return (int) $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'UPDATE ' . CartWin_Install::table( 'carts' ) . ' c SET c.status = %s WHERE c.status = %s AND c.abandoned_at <= %s' // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				. ' AND NOT EXISTS ( SELECT 1 FROM ' . CartWin_Install::table( 'messages' ) . ' m WHERE m.cart_id = c.id AND m.status = %s )', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::STATUS_LOST, self::STATUS_ABANDONED, $cutoff, self::MSG_PENDING )
			)
		);
	}

	/**
	 * Closes the customer's open carts once they placed an order.
	 *
	 * A cart counts as recovered when the customer had already been reminded
	 * about it (a follow-up was sent, or they used a restore link) before the
	 * order arrived. Each order is processed once per request.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $token Optional cart token from the visitor's cookie.
	 * @return array The carts that were recovered.
	 */
	public function complete_for_order( $order, $token = '' ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return array();
		}

		$order_id = (int) $order->get_id();
		if ( isset( $this->handled_orders[ $order_id ] ) ) {
			return array();
		}
		$this->handled_orders[ $order_id ] = true;

		$recovered = array();
		foreach ( $this->get_open_carts_for_customer( $order->get_user_id(), $order->get_billing_email(), $token ) as $cart ) {
			$was_reminded = ! empty( $cart['reminded'] );
			$this->update_cart(
				$cart['id'],
				array(
					'status'             => self::STATUS_COMPLETED,
					'completed_at'       => cartwin_now(),
					'recovered'          => $was_reminded ? 1 : 0,
					'recovered_order_id' => $order_id,
					'recovered_total'    => (float) $order->get_total(),
				)
			);
			$this->cancel_pending( $cart['id'], __( 'Order placed.', 'cartwin' ) );

			if ( $was_reminded ) {
				$cart['status']             = self::STATUS_COMPLETED;
				$cart['recovered']          = 1;
				$cart['recovered_order_id'] = $order_id;
				$cart['recovered_total']    = (float) $order->get_total();
				$recovered[]                = $cart;
			}
		}

		return $recovered;
	}

	/**
	 * Flags a cart as reminded and restarts its abandonment clock.
	 *
	 * Called when the customer comes back through a restore link: the queued
	 * messages are cancelled, but the cart keeps its "reminded" flag so a later
	 * order still counts as recovered.
	 *
	 * @param int $cart_id Cart id.
	 */
	public function restart_cart( $cart_id ) {
		$this->update_cart(
			$cart_id,
			array(
				'status'    => self::STATUS_NORMAL,
				'planned'   => 0,
				'cart_time' => cartwin_now(),
				'reminded'  => 1,
			)
		);
		$this->cancel_pending( $cart_id, __( 'Customer used the restore link.', 'cartwin' ) );
	}

	/**
	 * Flags a cart as reminded without touching anything else.
	 *
	 * @param int $cart_id Cart id.
	 */
	public function mark_reminded( $cart_id ) {
		$this->update_cart( $cart_id, array( 'reminded' => 1 ) );
	}

	/**
	 * Abandoned carts whose follow-ups are not planned yet.
	 *
	 * The carts of the current "lost after" window are taken, whatever moment sending was
	 * switched on: a cart that is abandoned but not yet lost still deserves its reminders,
	 * also when sending was off while it was abandoned. Carts older than that window are
	 * about to be marked lost, so nothing is queued for them.
	 *
	 * @param string $since Unused; kept for callers of older builds.
	 * @param int    $limit Maximum number of carts.
	 * @return array
	 */
	public function get_unplanned_carts( $since = '', $limit = 200 ) {
		global $wpdb;

		$days   = max( 1, (int) CartWin_Settings::get( 'cart_lost_days' ) );
		$cutoff = cartwin_shift( cartwin_now(), - $days * DAY_IN_SECONDS );

		$rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE status = %s AND unsubscribed = 0 AND planned = 0 AND abandoned_at >= %s ORDER BY id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::STATUS_ABANDONED, $cutoff, $limit )
			)
		);

		return array_values( array_filter( array_map( array( $this, 'hydrate' ), (array) $rows ) ) );
	}

	/**
	 * Makes every abandoned cart get its messages planned again.
	 *
	 * Called after a template, rule or channel setting changed. Messages
	 * that were already queued or sent are not duplicated.
	 */
	public function unplan_abandoned_carts() {
		global $wpdb;

		$wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'UPDATE ' . CartWin_Install::table( 'carts' ) . ' SET planned = 0 WHERE status = %s AND unsubscribed = 0', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::STATUS_ABANDONED )
			)
		);
	}

	/**
	 * Moves one cart to "lost" (also used by the admin).
	 *
	 * @param int $cart_id Cart id.
	 */
	public function mark_lost_cart( $cart_id ) {
		$this->update_cart( $cart_id, array( 'status' => self::STATUS_LOST ) );
		$this->cancel_pending( $cart_id, __( 'Marked as lost.', 'cartwin' ) );
	}

	/**
	 * Opts a cart out of all future messages.
	 *
	 * @param int $cart_id Cart id.
	 * @return bool
	 */
	public function unsubscribe_cart( $cart_id ) {
		$done = $this->update_cart(
			$cart_id,
			array(
				'unsubscribed'    => 1,
				'unsubscribed_at' => cartwin_now(),
			)
		);
		$this->cancel_pending( $cart_id, __( 'Customer unsubscribed.', 'cartwin' ) );

		return $done;
	}

	/**
	 * Opts out every cart that carries a phone number (SMS "STOP").
	 *
	 * @param string $phone Phone number in E.164 format.
	 * @return int Number of carts.
	 */
	public function unsubscribe_phone( $phone ) {
		global $wpdb;

		$wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'UPDATE ' . CartWin_Install::table( 'messages' ) . ' SET status = %s, note = %s WHERE status = %s AND cart_id IN ( SELECT id FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE phone = %s )', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::MSG_CANCELLED, __( 'Customer unsubscribed.', 'cartwin' ), self::MSG_PENDING, $phone )
			)
		);
		$updated = (int) $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'UPDATE ' . CartWin_Install::table( 'carts' ) . ' SET unsubscribed = 1, unsubscribed_at = %s WHERE phone = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( cartwin_now(), $phone )
			)
		);

		return $updated;
	}

	/**
	 * Cancels the queued messages of a cart.
	 *
	 * @param int    $cart_id Cart id.
	 * @param string $note    Reason.
	 */
	public function cancel_pending( $cart_id, $note = '' ) {
		global $wpdb;

		$wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'UPDATE ' . CartWin_Install::table( 'messages' ) . ' SET status = %s, note = %s WHERE cart_id = %d AND status = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::MSG_CANCELLED, substr( (string) $note, 0, 191 ), $cart_id, self::MSG_PENDING )
			)
		);
	}

	/**
	 * When a reminder for this cart last went out.
	 *
	 * Used to keep several messages that come due at the same time from arriving in
	 * the same minute.
	 *
	 * @param int $cart_id   Cart id.
	 * @param int $ignore_id Message to leave out: the one being delivered.
	 * @return string GMT datetime, '' when nothing has been sent for the cart yet.
	 */
	public function last_sent_at( $cart_id, $ignore_id = 0 ) {
		global $wpdb;

		$sent_at = $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT sent_at FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE cart_id = %d AND id <> %d AND sent_at > %s ORDER BY sent_at DESC LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( (int) $cart_id, (int) $ignore_id, '1970-01-01 00:00:01' )
			)
		);

		return (string) $sent_at;
	}

	/**
	 * Deletes a cart with its items and messages.
	 *
	 * @param int $cart_id Cart id.
	 */
	public function delete_cart( $cart_id ) {
		global $wpdb;

		$cart_id = (int) $cart_id;
		$wpdb->delete( CartWin_Install::table( 'messages' ), array( 'cart_id' => $cart_id ), array( '%d' ) );
		$wpdb->delete( CartWin_Install::table( 'items' ), array( 'cart_id' => $cart_id ), array( '%d' ) );
		$wpdb->delete( CartWin_Install::table( 'carts' ), array( 'id' => $cart_id ), array( '%d' ) );
	}

	/**
	 * Deletes the open carts of a visitor who emptied their cart.
	 *
	 * @param string $token   Cart token.
	 * @param int    $user_id User id.
	 * @return int Number of carts.
	 */
	public function delete_open_carts( $token = '', $user_id = 0 ) {
		global $wpdb;

		$where = array();
		$args  = array( self::STATUS_NORMAL, self::STATUS_ABANDONED );
		if ( preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			$where[] = 'token = %s';
			$args[]  = $token;
		}
		if ( $user_id ) {
			$where[] = 'user_id = %d';
			$args[]  = (int) $user_id;
		}
		if ( ! $where ) {
			return 0;
		}

		$ids = $wpdb->get_col( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the placeholders come from $where and the two statuses; every value is in $args.
				'SELECT id FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE status IN (%s, %s) AND ( ' . implode( ' OR ', $where ) . ' )', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				$args
			)
		);
		foreach ( (array) $ids as $id ) {
			$this->delete_cart( $id );
		}

		return count( (array) $ids );
	}

	/* ------------------------------------------------------------------ *
	 * Messages
	 * ------------------------------------------------------------------ */

	/**
	 * Converts a database row into a message array.
	 *
	 * @param object|null $row Row.
	 * @return array|null
	 */
	public function hydrate_message( $row ) {
		if ( ! $row ) {
			return null;
		}

		return array(
			'id'            => (int) $row->id,
			'cart_id'       => (int) $row->cart_id,
			'template_id'   => (int) $row->template_id,
			'channel'       => (string) $row->channel,
			'title'         => (string) $row->title,
			'status'        => (string) $row->status,
			'scheduled_at'  => $this->read_date( $row->scheduled_at ),
			'sent_at'       => $this->read_date( $row->sent_at ),
			'note'          => (string) $row->note,
			'track_token'   => (string) $row->track_token,
			'opened_at'     => $this->read_date( $row->opened_at ),
			'open_count'    => (int) $row->open_count,
			'clicked_at'    => $this->read_date( $row->clicked_at ),
			'click_count'   => (int) $row->click_count,
			'unsubscribed_at' => $this->read_date( $row->unsubscribed_at ),
			'coupon_code'   => (string) $row->coupon_code,
			'gateway_id'    => (string) $row->gateway_id,
			'attempts'      => isset( $row->attempts ) ? (int) $row->attempts : 0,
			'subject'       => isset( $row->subject ) ? (string) $row->subject : '',
		);
	}

	/**
	 * The messages of a cart, oldest first.
	 *
	 * @param int $cart_id Cart id.
	 * @return array
	 */
	public function get_cart_messages( $cart_id ) {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT * FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE cart_id = %d ORDER BY id ASC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				(int) $cart_id
			)
		);

		return array_values( array_filter( array_map( array( $this, 'hydrate_message' ), (array) $rows ) ) );
	}

	/**
	 * How many carts there are in each state.
	 *
	 * @return array Keys: normal, abandoned, lost, completed, recovered.
	 */
	public function count_by_status() {
		global $wpdb;

		$rows  = $wpdb->get_results( 'SELECT status, recovered, COUNT( * ) AS total FROM ' . CartWin_Install::table( 'carts' ) . ' GROUP BY status, recovered', ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
		$counts = array_fill_keys( array( 'normal', 'abandoned', 'lost', 'completed', 'recovered' ), 0 );

		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] += (int) $row['total'];
			}
			if ( (int) $row['recovered'] ) {
				$counts['recovered'] += (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * The most recently sent message of a cart.
	 *
	 * @param int $cart_id Cart id.
	 * @return array|null
	 */
	public function get_latest_sent_message( $cart_id ) {
		global $wpdb;

		$row = $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT * FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE cart_id = %d AND status = %s ORDER BY sent_at DESC, id DESC LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( $cart_id, self::MSG_SENT )
			)
		);

		return $this->hydrate_message( $row );
	}

	/**
	 * Returns one message.
	 *
	 * @param int $message_id Message id.
	 * @return array|null
	 */
	public function get_message( $message_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE id = %d', (int) $message_id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.

		return $this->hydrate_message( $row );
	}

	/**
	 * Returns one message by its tracking token.
	 *
	 * @param string $token Tracking token.
	 * @return array|null
	 */
	public function get_message_by_token( $token ) {
		global $wpdb;

		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			return null;
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE track_token = %s LIMIT 1', $token ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.

		return $this->hydrate_message( $row );
	}

	/**
	 * Whether a template was already queued, sent or failed for a cart.
	 *
	 * @param int $cart_id     Cart id.
	 * @param int $template_id Template id.
	 * @return bool
	 */
	public function message_exists( $cart_id, $template_id ) {
		global $wpdb;

		return (bool) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT id FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE cart_id = %d AND template_id = %d AND status IN (%s, %s, %s, %s) LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( $cart_id, $template_id, self::MSG_PENDING, self::MSG_SENDING, self::MSG_SENT, self::MSG_FAILED )
			)
		);
	}

	/**
	 * Queues a message.
	 *
	 * @param array $data Column => value.
	 * @return int|false Message id, or false when the row could not be inserted.
	 */
	public function insert_message( array $data ) {
		global $wpdb;

		list( $clean, $formats ) = $this->prepare_payload(
			$this->message_formats,
			array_merge(
				array(
					'cart_id'      => 0,
					'template_id'  => 0,
					'channel'      => 'email',
					'title'        => '',
					'status'       => self::MSG_PENDING,
					'scheduled_at' => cartwin_now(),
					'attempts'     => 0,
					'subject'      => '',
				),
				$data
			),
			array( 'scheduled_at', 'sent_at', 'opened_at', 'clicked_at', 'unsubscribed_at' )
		);

		if ( false === $wpdb->insert( CartWin_Install::table( 'messages' ), $clean, $formats ) ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates chosen columns of a message.
	 *
	 * @param int   $message_id Message id.
	 * @param array $data       Column => value.
	 * @return bool False only when the query itself failed.
	 */
	public function update_message( $message_id, array $data ) {
		global $wpdb;

		list( $clean, $formats ) = $this->prepare_payload( $this->message_formats, $data, array( 'scheduled_at', 'sent_at', 'opened_at', 'clicked_at', 'unsubscribed_at' ) );
		if ( ! $clean ) {
			return true;
		}

		return false !== $wpdb->update( CartWin_Install::table( 'messages' ), $clean, array( 'id' => (int) $message_id ), $formats, array( '%d' ) );
	}

	/**
	 * Queued messages whose time has come, oldest first.
	 *
	 * @param int $limit Maximum number of messages.
	 * @return int[] Message ids.
	 */
	public function get_due_message_ids( $limit = 20 ) {
		global $wpdb;

		$ids = $wpdb->get_col( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT id FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE status = %s AND scheduled_at <= %s ORDER BY scheduled_at ASC, id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::MSG_PENDING, cartwin_now(), max( 1, (int) $limit ) )
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Takes a queued message for this request, so that no other request sends it too.
	 *
	 * The claim is one atomic statement: between two processes that try the same message,
	 * MySQL lets exactly one change the row, and the other sees it is no longer pending.
	 * A process that stops between the claim and its outcome leaves the row "sending";
	 * release_stale_sending() puts such rows back in the queue.
	 *
	 * @param int $message_id Message id.
	 * @return bool Whether the message was still queued and is now this request's to send.
	 */
	public function claim_message( $message_id ) {
		global $wpdb;

		$changed = $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'UPDATE ' . CartWin_Install::table( 'messages' ) . ' SET status = %s, note = %s WHERE id = %d AND status = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( self::MSG_SENDING, 'Claimed ' . cartwin_now(), (int) $message_id, self::MSG_PENDING )
			)
		);

		return 1 === (int) $changed;
	}

	/**
	 * Puts messages back in the queue that a stopped request left claimed.
	 *
	 * The claim carries its own time in the note, so this only ever touches rows whose
	 * claim is older than the cutoff, and never a delivery that is still in flight.
	 *
	 * @param int $minutes How old a claim has to be to count as abandoned.
	 * @return int Number of messages put back.
	 */
	public function release_stale_sending( $minutes = 30 ) {
		global $wpdb;

		$table  = CartWin_Install::table( 'messages' );
		$cutoff = cartwin_shift( cartwin_now(), -absint( $minutes ) * MINUTE_IN_SECONDS );
		$rows   = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; the value is prepared.
			$wpdb->prepare( 'SELECT id, note FROM ' . $table . ' WHERE status = %s', self::MSG_SENDING ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);
		$released = 0;

		foreach ( (array) $rows as $row ) {
			$claimed = preg_match( '/^Claimed (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})$/', (string) $row['note'], $m ) ? (string) $m[1] : '';
			if ( '' !== $claimed && $claimed >= $cutoff ) {
				continue;
			}
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'status' => self::MSG_PENDING,
					'note'   => __( 'Queued again: the previous delivery stopped before it finished.', 'cartwin' ),
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			$released++;
		}

		return $released;
	}

	/* ------------------------------------------------------------------ *
	 * Templates
	 * ------------------------------------------------------------------ */

	/**
	 * Converts a database row into a template array.
	 *
	 * @param object|null $row Row.
	 * @return array|null
	 */
	private function hydrate_template( $row ) {
		if ( ! $row ) {
			return null;
		}

		return array(
			'id'             => (int) $row->id,
			'channel'        => (string) $row->channel,
			'name'           => (string) $row->name,
			'subject'        => (string) $row->subject,
			'body'           => (string) $row->body,
			'frequency'      => (int) $row->frequency,
			'frequency_unit' => strtolower( (string) $row->frequency_unit ),
			'is_active'      => (int) $row->is_active,
			'sort_order'     => (int) $row->sort_order,
			'meta'           => $this->decode( $row->meta ),
			'created_at'     => $this->read_date( $row->created_at ),
			'updated_at'     => $this->read_date( $row->updated_at ),
		);
	}

	/**
	 * Returns one template.
	 *
	 * @param int $template_id Template id.
	 * @return array|null
	 */
	public function get_template( $template_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'templates' ) . ' WHERE id = %d', (int) $template_id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.

		return $this->hydrate_template( $row );
	}

	/**
	 * Returns templates, optionally for one channel and only active ones.
	 *
	 * @param string $channel     Optional channel: email|sms|whatsapp.
	 * @param bool   $active_only Only active templates.
	 * @return array
	 */
	public function get_templates( $channel = '', $active_only = false ) {
		global $wpdb;

		$where = array( '1=1' );
		$args  = array();
		if ( in_array( $channel, self::CHANNELS, true ) ) {
			$where[] = 'channel = %s';
			$args[]  = $channel;
		}
		if ( $active_only ) {
			$where[] = 'is_active = 1';
		}

		$sql = 'SELECT * FROM ' . CartWin_Install::table( 'templates' ) . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY sort_order ASC, frequency ASC, id ASC';

		$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is built in this method from the fixed table name and static fragments; $args carry the values, and there is nothing to prepare when the list is empty.

		return array_values( array_filter( array_map( array( $this, 'hydrate_template' ), (array) $rows ) ) );
	}

	/**
	 * Creates or updates a template.
	 *
	 * @param int   $template_id Template id, or 0 to create.
	 * @param array $template    Channel, name, subject, body, frequency, frequency_unit, is_active, sort_order, meta.
	 * @return int|false Template id, or false when the row could not be saved.
	 */
	public function save_template( $template_id, array $template ) {
		global $wpdb;

		$units  = array( 'minute', 'hour', 'day' );
		$now    = cartwin_now();
		$data   = array(
			'channel'        => in_array( $template['channel'], self::CHANNELS, true ) ? $template['channel'] : 'email',
			'name'           => substr( sanitize_text_field( (string) $template['name'] ), 0, 191 ),
			'subject'        => (string) $template['subject'],
			'body'           => (string) $template['body'],
			'frequency'      => max( 0, (int) $template['frequency'] ),
			'frequency_unit' => in_array( $template['frequency_unit'], $units, true ) ? $template['frequency_unit'] : 'minute',
			'is_active'      => empty( $template['is_active'] ) ? 0 : 1,
			'sort_order'     => isset( $template['sort_order'] ) ? (int) $template['sort_order'] : 0,
			'meta'           => $this->json( isset( $template['meta'] ) && is_array( $template['meta'] ) ? $template['meta'] : array() ),
			'updated_at'     => $now,
		);
		$format = array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s' );

		if ( $template_id ) {
			$saved = $wpdb->update( CartWin_Install::table( 'templates' ), $data, array( 'id' => (int) $template_id ), $format, array( '%d' ) );

			return false === $saved ? false : (int) $template_id;
		}

		$data['created_at'] = $now;
		if ( false === $wpdb->insert( CartWin_Install::table( 'templates' ), $data, array_merge( $format, array( '%s' ) ) ) ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes a template and its queued messages.
	 *
	 * @param int $template_id Template id.
	 */
	public function delete_template( $template_id ) {
		global $wpdb;

		$template_id = (int) $template_id;
		$wpdb->delete( CartWin_Install::table( 'templates' ), array( 'id' => $template_id ), array( '%d' ) );

		// Keep the history of what was sent; only drop what was never delivered.
		$wpdb->delete( CartWin_Install::table( 'messages' ), array( 'template_id' => $template_id, 'status' => self::MSG_PENDING ), array( '%d', '%s' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Rules
	 * ------------------------------------------------------------------ */

	/**
	 * Converts a database row into a rule array.
	 *
	 * @param object|null $row Row.
	 * @return array|null
	 */
	private function hydrate_rule( $row ) {
		if ( ! $row ) {
			return null;
		}

		return array(
			'id'            => (int) $row->id,
			'name'          => (string) $row->name,
			'is_active'     => (int) $row->is_active,
			'priority'      => (int) $row->priority,
			'match_type'    => (string) $row->match_type,
			'conditions'    => $this->decode( $row->conditions ),
			'action'        => (string) $row->action,
			'action_value'  => $this->decode( $row->action_value ),
			'created_at'    => $this->read_date( $row->created_at ),
			'updated_at'    => $this->read_date( $row->updated_at ),
		);
	}

	/**
	 * Returns one rule.
	 *
	 * @param int $rule_id Rule id.
	 * @return array|null
	 */
	public function get_rule( $rule_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'rules' ) . ' WHERE id = %d', (int) $rule_id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.

		return $this->hydrate_rule( $row );
	}

	/**
	 * Returns rules in evaluation order.
	 *
	 * @param bool $active_only Only active rules.
	 * @return array
	 */
	public function get_rules( $active_only = false ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			'SELECT * FROM ' . CartWin_Install::table( 'rules' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
			. ( $active_only ? ' WHERE is_active = 1' : '' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
			. ' ORDER BY priority ASC, id ASC'
		);

		return array_values( array_filter( array_map( array( $this, 'hydrate_rule' ), (array) $rows ) ) );
	}

	/**
	 * Creates or updates a rule.
	 *
	 * @param int   $rule_id Rule id, or 0 to create.
	 * @param array $rule    Name, is_active, priority, match_type, conditions, action, action_value.
	 * @return int|false Rule id, or false when the row could not be saved.
	 */
	public function save_rule( $rule_id, array $rule ) {
		global $wpdb;

		$now    = cartwin_now();
		$data   = array(
			'name'          => substr( sanitize_text_field( (string) $rule['name'] ), 0, 191 ),
			'is_active'     => empty( $rule['is_active'] ) ? 0 : 1,
			'priority'      => (int) $rule['priority'],
			'match_type'    => 'any' === $rule['match_type'] ? 'any' : 'all',
			'conditions'    => $this->json( array_values( array_filter( (array) $rule['conditions'], 'is_array' ) ) ),
			'action'        => (string) $rule['action'],
			'action_value'  => $this->json( isset( $rule['action_value'] ) && is_array( $rule['action_value'] ) ? $rule['action_value'] : array() ),
			'updated_at'    => $now,
		);
		$format = array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' );

		if ( $rule_id ) {
			$saved = $wpdb->update( CartWin_Install::table( 'rules' ), $data, array( 'id' => (int) $rule_id ), $format, array( '%d' ) );

			return false === $saved ? false : (int) $rule_id;
		}

		$data['created_at'] = $now;
		if ( false === $wpdb->insert( CartWin_Install::table( 'rules' ), $data, array_merge( $format, array( '%s' ) ) ) ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes a rule.
	 *
	 * @param int $rule_id Rule id.
	 */
	public function delete_rule( $rule_id ) {
		global $wpdb;

		$wpdb->delete( CartWin_Install::table( 'rules' ), array( 'id' => (int) $rule_id ), array( '%d' ) );
	}
}
