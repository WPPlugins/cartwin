<?php
/**
 * Shared pieces of the plugin's list tables.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

abstract class CartWin_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 *
	 * @param array $args See WP_List_Table::__construct().
	 */
	public function __construct( array $args = array() ) {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		parent::__construct(
			wp_parse_args(
				$args,
				array(
					'plural'   => 'cartwin-items',
					'singular' => 'cartwin-item',
					'ajax'     => false,
				)
			)
		);
	}

	/**
	 * Required by WP_List_Table; the plugin defines its columns in subclasses.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array();
	}

	/**
	 * Required by WP_List_Table.
	 */
	public function no_items() {
		esc_html_e( 'Nothing found.', 'cartwin' );
	}

	/**
	 * A coloured status label.
	 *
	 * @param string $status    Cart status.
	 * @param int    $recovered Whether the cart was recovered.
	 * @return string
	 */
	protected function cart_status( $status, $recovered = 0 ) {
		return self::status_badge( $status, $recovered );
	}

	/**
	 * The coloured status label of a cart, for every screen that shows one.
	 *
	 * @param string $status    Cart status.
	 * @param int    $recovered Whether the cart was recovered.
	 * @return string
	 */
	public static function status_badge( $status, $recovered = 0 ) {
		if ( CartWin_Data::STATUS_COMPLETED === $status && $recovered ) {
			return '<span class="cartwin-badge cartwin-recovered">' . esc_html__( 'Recovered', 'cartwin' ) . '</span>';
		}
		$labels = array(
			CartWin_Data::STATUS_NORMAL    => __( 'Active', 'cartwin' ),
			CartWin_Data::STATUS_ABANDONED => __( 'Abandoned', 'cartwin' ),
			CartWin_Data::STATUS_COMPLETED => __( 'Completed', 'cartwin' ),
			CartWin_Data::STATUS_LOST      => __( 'Lost', 'cartwin' ),
		);

		return '<span class="cartwin-badge cartwin-' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>';
	}

	/**
	 * Name over email address.
	 *
	 * @param array $row Row with first_name, last_name and email.
	 * @return string
	 */
	protected function customer( array $row ) {
		$name  = trim( ( isset( $row['first_name'] ) ? $row['first_name'] : '' ) . ' ' . ( isset( $row['last_name'] ) ? $row['last_name'] : '' ) );
		$email = isset( $row['email'] ) ? (string) $row['email'] : '';
		$phone = isset( $row['phone'] ) ? (string) $row['phone'] : '';
		$out   = '';

		if ( '' !== $name ) {
			$out .= '<strong>' . esc_html( $name ) . '</strong><br/>';
		}
		if ( '' !== $email ) {
			$out .= '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		}
		if ( '' !== $phone ) {
			$out .= ( '' !== $email ? '<br/>' : '' ) . esc_html( $phone );
		}

		return '' !== $out ? $out : '<span style="color:#7f8c8d;">' . esc_html__( 'Guest, no contact details', 'cartwin' ) . '</span>';
	}

	/**
	 * The first few item names of a cart.
	 *
	 * @param array $cart   Cart.
	 * @param int   $limit  How many names to show before "+ n more".
	 * @return string
	 */
	protected function items_summary( array $cart, $limit = 3 ) {
		$items = isset( $cart['items'] ) && is_array( $cart['items'] ) ? $cart['items'] : array();
		if ( ! $items ) {
			return '&mdash;';
		}

		$names = array();
		$more  = 0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['product_id'] ) ) {
				continue;
			}
			if ( count( $names ) < $limit ) {
				$quantity = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
				$names[]  = esc_html( self::item_name( $item ) ) . ( $quantity > 1 ? ' &times;' . $quantity : '' );
			} else {
				$more++;
			}
		}

		return implode( ', ', $names ) . ( $more ? ' <span class="cartwin-more">+' . (int) $more . '</span>' : '' );
	}

	/**
	 * The name of an item: what was captured with it, or else the product's title.
	 *
	 * Carts that were imported carry only the product number.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	public static function item_name( array $item ) {
		$product_id = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
		$name       = isset( $item['name'] ) ? (string) $item['name'] : '';
		if ( '' === trim( $name ) && $product_id ) {
			$title = get_the_title( $product_id );
			/* translators: placeholders are replaced with the values shown on the screen. */
			$name  = $title ? $title : sprintf( __( 'Product #%d', 'cartwin' ), $product_id );
		}

		return cartwin_clean_name( '' !== $name ? $name : '#' . $product_id );
	}

	/**
	 * Percentage with one decimal, or an em dash when there is nothing to divide by.
	 *
	 * @param int $part Part.
	 * @param int $whole Whole.
	 * @return string
	 */
	protected function percent( $part, $whole ) {
		return $whole ? number_format_i18n( 100 * ( (int) $part / (int) $whole ), 1 ) . '%' : '&mdash;';
	}

	/**
	 * The period selector and search box above a list.
	 *
	 * @param array $current Current filter values: period, from, to, status, channel, msg, s, placeholder.
	 * @param array $show    Which extra selects to show: status, channel, msg.
	 * @param array $hidden  Hidden inputs to carry along, e.g. array( 'page' => 'cartwin', 'tab' => 'carts' ).
	 */
	protected function filters( array $current, array $show, array $hidden ) {
		$statuses = array(
			'abandoned' => __( 'Abandoned', 'cartwin' ),
			'normal'    => __( 'Active', 'cartwin' ),
			'recovered' => __( 'Recovered', 'cartwin' ),
			'completed' => __( 'Completed', 'cartwin' ),
			'lost'      => __( 'Lost', 'cartwin' ),
		);
		// Only the channels the store uses are offered; SMS and WhatsApp stay out of sight until they are switched on.
		$channels = CartWin_Admin::channels();
		$message_statuses = array(
			CartWin_Data::MSG_PENDING   => __( 'Queued', 'cartwin' ),
			CartWin_Data::MSG_SENT      => __( 'Sent', 'cartwin' ),
			CartWin_Data::MSG_FAILED    => __( 'Failed', 'cartwin' ),
			CartWin_Data::MSG_SKIPPED   => __( 'Skipped', 'cartwin' ),
			CartWin_Data::MSG_CANCELLED => __( 'Cancelled', 'cartwin' ),
		);

		$pick = function ( $key, $fallback = '' ) use ( $current ) {
			return isset( $current[ $key ] ) ? (string) $current[ $key ] : $fallback;
		};

		$id     = 'cartwin_filter_' . sanitize_key( (string) ( isset( $hidden[ CartWin_Admin::TAB ] ) ? $hidden[ CartWin_Admin::TAB ] : 'list' ) );
		$period = $pick( 'period', '30' );
		$from   = $pick( 'from' );
		$to     = $pick( 'to' );
		?>
		<div class="alignleft actions cartwin-filters">
			<?php include __DIR__ . '/../views/partials/period.php'; ?>
			<?php if ( in_array( 'status', $show, true ) ) : ?>
				<label for="cartwin_filter_status" class="screen-reader-text"><?php esc_html_e( 'Status', 'cartwin' ); ?></label>
				<select name="status" id="cartwin_filter_status">
					<option value="all"><?php esc_html_e( 'All cart statuses', 'cartwin' ); ?></option>
					<?php foreach ( $statuses as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $pick( 'status' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<?php if ( in_array( 'channel', $show, true ) && count( $channels ) > 1 ) : ?>
				<label for="cartwin_filter_channel" class="screen-reader-text"><?php esc_html_e( 'Channel', 'cartwin' ); ?></label>
				<select name="channel" id="cartwin_filter_channel">
					<option value=""><?php esc_html_e( 'All channels', 'cartwin' ); ?></option>
					<?php foreach ( $channels as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $pick( 'channel' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<?php if ( in_array( 'msg', $show, true ) ) : ?>
				<label for="cartwin_filter_msg" class="screen-reader-text"><?php esc_html_e( 'Message status', 'cartwin' ); ?></label>
				<select name="msg" id="cartwin_filter_msg">
					<option value=""><?php esc_html_e( 'All message statuses', 'cartwin' ); ?></option>
					<?php foreach ( $message_statuses as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $pick( 'msg' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<input type="search" name="s" value="<?php echo esc_attr( $pick( 's' ) ); ?>" placeholder="<?php echo esc_attr( $pick( 'placeholder', __( 'Search customers', 'cartwin' ) ) ); ?>" aria-label="<?php esc_attr_e( 'Search', 'cartwin' ); ?>"/>
			<?php submit_button( __( 'Filter', 'cartwin' ), '', 'filter_action', false, array( 'id' => 'cartwin-filter-submit' ) ); ?>
		</div>
		<?php
	}

	/**
	 * Nothing below the table.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		unset( $which );
	}
}
