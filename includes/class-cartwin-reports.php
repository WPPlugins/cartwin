<?php
// Table names come from a fixed map and every value is prepared. The pieces that change inside a
// query — a list of %d placeholders, the static "LIKE %s" filter, column names picked from a fixed
// list — are built in the query's own method, which the sniffer cannot see.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- statistics are read from the plugin's own tables on every request of a report; they change with every capture, so they are not cached.
/**
 * Statistics for the dashboard, the reports and the weekly summary.
 *
 * A cart counts as "abandoned" from the moment it was marked abandoned, even
 * after it was recovered, so abandoned and recovered numbers stay comparable.
 * A cart counts as "recovered" when the customer had been reminded about it
 * before placing the order.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Reports {

	/**
	 * Carts that reached the abandoned state: still abandoned, lost, or abandoned once and then recovered.
	 */
	const ABANDONED_SQL = "( status IN ('abandoned','lost') OR reminded = 1 )";

	private function __construct() {
	}

	/* ------------------------------------------------------------------ *
	 * Time
	 * ------------------------------------------------------------------ */

	/**
	 * Seconds the site timezone is ahead of GMT.
	 *
	 * @return int
	 */
	private static function offset() {
		return (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	}

	/**
	 * Start of today in the site timezone, as a GMT timestamp.
	 *
	 * @return int
	 */
	private static function local_midnight() {
		$local = time() + self::offset();

		return $local - ( $local % DAY_IN_SECONDS ) - self::offset();
	}

	/**
	 * Start and end of a reporting period, as GMT datetimes.
	 *
	 * @param string|int $period Number of days (including today), "all" or "custom".
	 * @param string     $from   Local start date (Y-m-d), for custom periods.
	 * @param string     $to     Local end date (Y-m-d), for custom periods.
	 * @return array Array( from, to ).
	 */
	public static function range( $period, $from = '', $to = '' ) {
		// A value that arrives as a list, where one value is expected, counts as none.
		$period = is_scalar( $period ) ? (string) $period : '';
		$from   = is_scalar( $from ) ? $from : '';
		$to     = is_scalar( $to ) ? $to : '';

		if ( 'all' === $period ) {
			return array( '1970-01-02 00:00:00', '2999-12-31 23:59:59' );
		}

		$offset = self::offset();
		$first  = self::local_midnight();

		if ( 'custom' === $period ) {
			// The midnights (GMT) of the two local days, in whatever order they were typed.
			$start = $from ? strtotime( sanitize_text_field( $from ) . ' 00:00:00 UTC' ) : false;
			$end   = $to ? strtotime( sanitize_text_field( $to ) . ' 00:00:00 UTC' ) : false;
			$days  = array( false !== $start ? $start - $offset : $first, false !== $end ? $end - $offset : $first );

			$first = min( $days );
			$last  = max( $days ) + DAY_IN_SECONDS - 1;
		} else {
			$first -= ( max( 1, min( 3660, (int) $period ) ) - 1 ) * DAY_IN_SECONDS;
		}

		if ( ! isset( $last ) ) {
			$last = self::local_midnight() + DAY_IN_SECONDS - 1;
		}

		return array( gmdate( 'Y-m-d H:i:s', $first ), gmdate( 'Y-m-d H:i:s', $last ) );
	}

	/* ------------------------------------------------------------------ *
	 * Dashboard
	 * ------------------------------------------------------------------ */

	/**
	 * Headline numbers for a period.
	 *
	 * @param string $from GMT datetime, from range().
	 * @param string $to   GMT datetime, from range().
	 * @return array
	 */
	public static function totals( $from, $to ) {
		global $wpdb;

		$carts = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT
					SUM( CASE WHEN abandoned_at BETWEEN %s AND %s AND ' . self::ABANDONED_SQL . ' THEN 1 ELSE 0 END ) AS abandoned,
					SUM( CASE WHEN abandoned_at BETWEEN %s AND %s AND status = %s THEN 1 ELSE 0 END ) AS lost,
					SUM( CASE WHEN recovered = 1 AND completed_at BETWEEN %s AND %s THEN 1 ELSE 0 END ) AS recovered,
					SUM( CASE WHEN recovered = 1 AND completed_at BETWEEN %s AND %s THEN recovered_total ELSE 0 END ) AS revenue,
					SUM( CASE WHEN unsubscribed_at BETWEEN %s AND %s THEN 1 ELSE 0 END ) AS unsubscribed
				FROM ' . CartWin_Install::table( 'carts' ),
				array( $from, $to, $from, $to, CartWin_Data::STATUS_LOST, $from, $to, $from, $to, $from, $to )
			),
			ARRAY_A
		);

		$mail = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT
					SUM( CASE WHEN channel = %s THEN 1 ELSE 0 END ) AS email,
					SUM( CASE WHEN channel = %s THEN 1 ELSE 0 END ) AS sms,
					SUM( CASE WHEN channel = %s THEN 1 ELSE 0 END ) AS whatsapp,
					SUM( CASE WHEN channel = %s AND opened_at != %s THEN 1 ELSE 0 END ) AS opened,
					SUM( CASE WHEN channel = %s AND clicked_at != %s THEN 1 ELSE 0 END ) AS clicked
				FROM ' . CartWin_Install::table( 'messages' ) . ' WHERE status = %s AND sent_at BETWEEN %s AND %s',
				array( 'email', 'sms', 'whatsapp', 'email', CartWin_Data::NIL, 'email', CartWin_Data::NIL, CartWin_Data::MSG_SENT, $from, $to )
			),
			ARRAY_A
		);

		$keys   = array( 'abandoned', 'lost', 'recovered', 'unsubscribed', 'email', 'sms', 'whatsapp', 'opened', 'clicked' );
		$totals = array();

		foreach ( $keys as $key ) {
			$left  = (array) $carts;
			$right = (array) $mail;
			$totals[ $key ] = (int) ( isset( $left[ $key ] ) ? $left[ $key ] : ( isset( $right[ $key ] ) ? $right[ $key ] : 0 ) );
		}

		$totals['revenue'] = isset( $carts['revenue'] ) ? (float) $carts['revenue'] : 0.0;

		return array_merge(
			$totals,
			array(
				'recovery_rate' => $totals['abandoned'] ? round( 100 * $totals['recovered'] / $totals['abandoned'], 1 ) : 0.0,
				'open_rate'     => $totals['email'] ? round( 100 * $totals['opened'] / $totals['email'], 1 ) : 0.0,
				'click_rate'    => $totals['email'] ? round( 100 * $totals['clicked'] / $totals['email'], 1 ) : 0.0,
			)
		);
	}

	/**
	 * Abandoned and recovered carts per local day.
	 *
	 * The database only fetches the timestamps; the day is worked out here, in the site
	 * timezone. Time-of-day SQL of the CONVERT_TZ() kind does not exist on every database
	 * WordPress can run on, and the chart must draw on all of them.
	 *
	 * @param int $days Number of days, ending today.
	 * @return array Array of arrays with the keys day (Y-m-d), abandoned, recovered.
	 */
	public static function daily( $days ) {
		global $wpdb;

		$days  = max( 1, min( 366, (int) $days ) );
		$range = self::range( $days );
		$carts = CartWin_Install::table( 'carts' );

		$abandoned = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT abandoned_at FROM ' . $carts . ' WHERE abandoned_at BETWEEN %s AND %s AND ' . self::ABANDONED_SQL,
				array( $range[0], $range[1] )
			)
		);
		$recovered = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT completed_at FROM ' . $carts . ' WHERE recovered = 1 AND completed_at BETWEEN %s AND %s',
				array( $range[0], $range[1] )
			)
		);

		$offset  = self::offset();
		$counts  = array();
		$metrics = array(
			'abandoned' => $abandoned,
			'recovered' => $recovered,
		);
		foreach ( $metrics as $metric => $stamps ) {
			foreach ( (array) $stamps as $stamp ) {
				$time = strtotime( (string) $stamp . ' UTC' );
				if ( false !== $time ) {
					$day                       = gmdate( 'Y-m-d', $time + $offset );
					$counts[ $day ][ $metric ] = isset( $counts[ $day ][ $metric ] ) ? $counts[ $day ][ $metric ] + 1 : 1;
				}
			}
		}

		$series = array();
		$today  = self::local_midnight() + self::offset();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day     = gmdate( 'Y-m-d', $today - $i * DAY_IN_SECONDS );
			$series[] = array(
				'day'       => $day,
				'abandoned' => isset( $counts[ $day ]['abandoned'] ) ? $counts[ $day ]['abandoned'] : 0,
				'recovered' => isset( $counts[ $day ]['recovered'] ) ? $counts[ $day ]['recovered'] : 0,
			);
		}

		return $series;
	}

	/**
	 * The carts recovered most recently.
	 *
	 * @param int $limit Number of carts.
	 * @return array Carts.
	 */
	public static function recent_recovered( $limit = 5 ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE recovered = 1 ORDER BY completed_at DESC, id DESC LIMIT %d',
				max( 1, (int) $limit )
			)
		);

		return array_values( array_filter( array_map( array( CartWin_Data::instance(), 'hydrate' ), (array) $rows ) ) );
	}

	/**
	 * The newest carts, whatever their status: open, abandoned, lost or recovered.
	 *
	 * @param int $limit Maximum number of carts.
	 * @return array Hydrated carts, newest first.
	 */
	public static function recent_carts( $limit = 5 ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' ORDER BY cart_time DESC, id DESC LIMIT %d',
				max( 1, (int) $limit )
			)
		);

		return array_values( array_filter( array_map( array( CartWin_Data::instance(), 'hydrate' ), (array) $rows ) ) );
	}

	/**
	 * Queued, sent and failed message counts for a set of carts.
	 *
	 * @param array $cart_ids Cart ids.
	 * @return array Cart id => array( pending, sent, failed ).
	 */
	public static function message_counts( array $cart_ids ) {
		global $wpdb;

		$cart_ids = array_values( array_unique( array_filter( array_map( 'intval', $cart_ids ) ) ) );
		if ( ! $cart_ids ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $cart_ids ), '%d' ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT cart_id, SUM( status = 'sent' ) AS sent, SUM( status IN ( 'pending', 'sending' ) ) AS pending, SUM( status = 'failed' ) AS failed
				FROM " . CartWin_Install::table( 'messages' ) . " WHERE cart_id IN ( $placeholders ) GROUP BY cart_id", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; the ids go through %d placeholders.
				...$cart_ids
			),
			ARRAY_A
		);

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['cart_id'] ] = array(
				'sent'    => (int) $row['sent'],
				'pending' => (int) $row['pending'],
				'failed'  => (int) $row['failed'],
			);
		}

		return $counts;
	}

	/* ------------------------------------------------------------------ *
	 * Lists
	 * ------------------------------------------------------------------ */

	/**
	 * One page of carts.
	 *
	 * @param array $args See filter_args().
	 * @return array Carts.
	 */
	public static function get_carts( array $args ) {
		global $wpdb;

		// Rows come back as objects, which is what hydrate() reads.
		$rows = $wpdb->get_results( self::carts_sql( $args ) . $wpdb->prepare( ' LIMIT %d, %d', (int) $args['offset'], (int) $args['per_page'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array_values( array_filter( array_map( array( CartWin_Data::instance(), 'hydrate' ), (array) $rows ) ) );
	}

	/**
	 * Number of carts that match the filters.
	 *
	 * @param array $args See filter_args().
	 * @return int
	 */
	public static function count_carts( array $args ) {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT( * ) FROM ( ' . self::carts_sql( $args ) . ' ) c' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * The carts query without its LIMIT clause.
	 *
	 * @param array $args See filter_args().
	 * @return string
	 */
	private static function carts_sql( array $args ) {
		global $wpdb;

		$where    = array( '1=1' );
		$params   = array();
		$statuses = array( CartWin_Data::STATUS_NORMAL, CartWin_Data::STATUS_ABANDONED, CartWin_Data::STATUS_LOST, CartWin_Data::STATUS_COMPLETED );

		if ( 'recovered' === $args['status'] ) {
			$where[] = 'recovered = 1';
		} elseif ( in_array( $args['status'], $statuses, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( '' !== $args['search'] ) {
			$like = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			array_push( $where, '( email LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR phone LIKE %s OR id = %d )' );
			array_push( $params, $like, $like, $like, $like, absint( $args['search'] ) );
		}
		if ( $args['from'] && $args['to'] ) {
			array_push( $where, 'cart_time BETWEEN %s AND %s' );
			array_push( $params, $args['from'], $args['to'] );
		}

		$columns = array( 'id', 'email', 'cart_total', 'status', 'cart_time', 'abandoned_at' );
		$orderby = in_array( $args['orderby'], $columns, true ) ? $args['orderby'] : 'cart_time';
		$order   = 'ASC' === $args['order'] ? 'ASC' : 'DESC';

		return $wpdb->prepare( 'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . $orderby . ' ' . $order, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * One page of messages with the customer of each cart.
	 *
	 * @param array $args See filter_args().
	 * @return array Rows.
	 */
	public static function get_messages( array $args ) {
		global $wpdb;

		$rows = $wpdb->get_results( self::messages_sql( $args ) . $wpdb->prepare( ' LIMIT %d, %d', (int) $args['offset'], (int) $args['per_page'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$data  = CartWin_Data::instance();
		$items = array();
		foreach ( (array) $rows as $row ) {
			$message = $data->hydrate_message( $row );
			if ( ! $message ) {
				continue;
			}
			$message['email']      = (string) $row->email;
			$message['first_name'] = (string) $row->first_name;
			$message['last_name']  = (string) $row->last_name;
			$items[]               = $message;
		}

		return $items;
	}

	/**
	 * Number of messages that match the filters.
	 *
	 * @param array $args See filter_args().
	 * @return int
	 */
	public static function count_messages( array $args ) {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT( * ) FROM ( ' . self::messages_sql( $args ) . ' ) t' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * The messages query without its LIMIT clause.
	 *
	 * @param array $args See filter_args().
	 * @return string
	 */
	private static function messages_sql( array $args ) {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['channel'] ) {
			array_push( $where, 'm.channel = %s' );
			array_push( $params, $args['channel'] );
		}
		// "all" is the list's default choice and means: no filter.
		if ( '' !== $args['status'] && 'all' !== $args['status'] ) {
			array_push( $where, 'm.status = %s' );
			array_push( $params, $args['status'] );
		}
		if ( '' !== $args['search'] ) {
			$like = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			array_push( $where, '( c.email LIKE %s OR c.first_name LIKE %s OR c.last_name LIKE %s OR m.title LIKE %s OR m.subject LIKE %s )' );
			array_push( $params, $like, $like, $like, $like, $like );
		}
		if ( $args['from'] && $args['to'] ) {
			array_push( $where, 'm.scheduled_at BETWEEN %s AND %s' );
			array_push( $params, $args['from'], $args['to'] );
		}

		return $wpdb->prepare(
			'SELECT m.*, c.email, c.first_name, c.last_name FROM ' . CartWin_Install::table( 'messages' ) . ' m INNER JOIN ' . CartWin_Install::table( 'carts' ) . ' c ON c.id = m.cart_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY m.scheduled_at DESC, m.id DESC',
			$params
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Cleaned-up filters and paging for the list screens.
	 *
	 * @param array $raw Raw query-string values.
	 * @return array
	 */
	public static function filter_args( array $raw, $default_period = '30' ) {
		// A parameter may arrive as a list where one value is expected: it counts as none.
		$value = function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
		};
		$range = self::range(
			isset( $raw['period'] ) ? $value( 'period' ) : $default_period,
			isset( $raw['from'] ) ? sanitize_text_field( $value( 'from' ) ) : '',
			isset( $raw['to'] ) ? sanitize_text_field( $value( 'to' ) ) : ''
		);

		return array(
			'status'   => isset( $raw['status'] ) ? sanitize_text_field( $value( 'status' ) ) : 'all',
			'channel'  => isset( $raw['channel'] ) ? sanitize_text_field( $value( 'channel' ) ) : '',
			'search'   => isset( $raw['s'] ) ? sanitize_text_field( $value( 's' ) ) : '',
			'from'     => $range[0],
			'to'       => $range[1],
			'orderby'  => isset( $raw['orderby'] ) ? sanitize_key( $value( 'orderby' ) ) : '',
			'order'    => isset( $raw['order'] ) && 'ASC' === strtoupper( $value( 'order' ) ) ? 'ASC' : 'DESC',
			'per_page' => 20,
			'offset'   => max( 0, ( isset( $raw['paged'] ) ? absint( $raw['paged'] ) : 1 ) - 1 ) * 20,
		);
	}

	/* ------------------------------------------------------------------ *
	 * Pro reports
	 * ------------------------------------------------------------------ */

	/**
	 * One page of the product report.
	 *
	 * A product is counted once per cart, however many variations of it the cart holds.
	 *
	 * @param string $from    GMT datetime.
	 * @param string $to      GMT datetime.
	 * @param string $search  Product title fragment.
	 * @param string $orderby abandoned|recovered|lost|revenue|name.
	 * @param string $order   ASC|DESC.
	 * @param int    $offset  Row offset.
	 * @param int    $limit   Rows.
	 * @return array Rows with product_id, name, abandoned, recovered, lost, revenue.
	 */
	public static function get_products( $from, $to, $search = '', $orderby = 'abandoned', $order = 'DESC', $offset = 0, $limit = 20 ) {
		global $wpdb;

		$order_by = 'name' === $orderby
			? 'p.post_title ' . ( 'ASC' === $order ? 'ASC' : 'DESC' ) . ', abandoned DESC'
			: ( in_array( $orderby, array( 'abandoned', 'recovered', 'lost', 'revenue' ), true ) ? $orderby : 'abandoned' ) . ' ' . ( 'ASC' === $order ? 'ASC' : 'DESC' ) . ', p.post_title ASC';

		$params = array( $from, $to, $from, $to, CartWin_Data::STATUS_LOST, $from, $to, $from, $to );
		$where  = self::product_title_filter( $search, $params );

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT x.product_id, MAX( p.post_title ) AS name,
					SUM( CASE WHEN c.abandoned_at BETWEEN %s AND %s AND ' . self::ABANDONED_SQL . ' THEN 1 ELSE 0 END ) AS abandoned,
					SUM( CASE WHEN c.recovered = 1 AND c.completed_at BETWEEN %s AND %s THEN 1 ELSE 0 END ) AS recovered,
					SUM( CASE WHEN c.status = %s AND c.abandoned_at BETWEEN %s AND %s THEN 1 ELSE 0 END ) AS lost,
					SUM( CASE WHEN c.recovered = 1 AND c.completed_at BETWEEN %s AND %s THEN x.line_total ELSE 0 END ) AS revenue
				FROM ( SELECT cart_id, product_id, SUM( line_total ) AS line_total FROM ' . CartWin_Install::table( 'items' ) . ' GROUP BY cart_id, product_id ) x
				INNER JOIN ' . CartWin_Install::table( 'carts' ) . ' c ON c.id = x.cart_id
				LEFT JOIN ' . $wpdb->posts . " p ON p.ID = x.product_id
				{$where}
				GROUP BY x.product_id, p.post_title
				HAVING abandoned > 0 OR recovered > 0
				ORDER BY {$order_by}
				LIMIT %d, %d",
				array_merge( $params, array( $offset, $limit ) )
			),
			ARRAY_A
		);
	}

	/**
	 * SQL that limits the product report to titles containing the search text.
	 *
	 * @param string $search Search text.
	 * @param array  $params Placeholders' values; the LIKE argument is appended to it.
	 * @return string e.g. " WHERE p.post_title LIKE %s", or ''.
	 */
	private static function product_title_filter( $search, array &$params ) {
		global $wpdb;

		if ( '' === (string) $search ) {
			return '';
		}
		$params[] = '%' . $wpdb->esc_like( $search ) . '%';

		return ' WHERE p.post_title LIKE %s';
	}

	/**
	 * Number of products in the product report.
	 *
	 * @param string $from   GMT datetime.
	 * @param string $to     GMT datetime.
	 * @param string $search Product title fragment.
	 * @return int
	 */
	public static function count_products( $from, $to, $search = '' ) {
		global $wpdb;

		$params = array( $from, $to, $from, $to );
		$where  = self::product_title_filter( $search, $params );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT( * ) FROM (
					SELECT x.product_id,
						SUM( CASE WHEN c.abandoned_at BETWEEN %s AND %s AND ' . self::ABANDONED_SQL . ' THEN 1 ELSE 0 END ) AS abandoned,
						SUM( CASE WHEN c.recovered = 1 AND c.completed_at BETWEEN %s AND %s THEN 1 ELSE 0 END ) AS recovered
					FROM ( SELECT cart_id, product_id FROM ' . CartWin_Install::table( 'items' ) . ' GROUP BY cart_id, product_id ) x
					INNER JOIN ' . CartWin_Install::table( 'carts' ) . " c ON c.id = x.cart_id
					LEFT JOIN {$wpdb->posts} p ON p.ID = x.product_id
					{$where}
					GROUP BY x.product_id
					HAVING abandoned > 0 OR recovered > 0
				) r",
				$params
			)
		);
	}

	/**
	 * All rows of the product report, for CSV export.
	 *
	 * @param string $from GMT datetime.
	 * @param string $to   GMT datetime.
	 * @return array
	 */
	public static function export_products( $from, $to ) {
		return self::get_products( $from, $to, '', 'abandoned', 'DESC', 0, 5000 );
	}

	/**
	 * Sent, opened, clicked and unsubscribed counts per template.
	 *
	 * The template's name is shown, so a row keeps its name when one of its
	 * messages went out as the out-of-stock notice.
	 *
	 * @param string $from GMT datetime.
	 * @param string $to   GMT datetime.
	 * @return array Rows with template_id, channel, title, sent, opened, clicked, unsubscribed.
	 */
	public static function insights( $from, $to ) {
		global $wpdb;

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT m.template_id, m.channel, COALESCE( NULLIF( t.name, %s ), MAX( m.title ) ) AS title,
					COUNT( * ) AS sent,
					SUM( CASE WHEN m.opened_at != %s THEN 1 ELSE 0 END ) AS opened,
					SUM( CASE WHEN m.clicked_at != %s THEN 1 ELSE 0 END ) AS clicked,
					SUM( CASE WHEN m.unsubscribed_at != %s THEN 1 ELSE 0 END ) AS unsubscribed
				FROM ' . CartWin_Install::table( 'messages' ) . ' m
				LEFT JOIN ' . CartWin_Install::table( 'templates' ) . ' t ON t.id = m.template_id
				WHERE m.status = %s AND m.sent_at BETWEEN %s AND %s
				GROUP BY m.template_id, m.channel, t.name
				ORDER BY m.template_id ASC',
				array( '', CartWin_Data::NIL, CartWin_Data::NIL, CartWin_Data::NIL, CartWin_Data::MSG_SENT, $from, $to )
			),
			ARRAY_A
		);
	}
}
