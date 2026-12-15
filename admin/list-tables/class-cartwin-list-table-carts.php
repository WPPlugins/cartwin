<?php
/**
 * List table: abandoned carts.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class CartWin_List_Table_Carts extends CartWin_List_Table {

	/**
	 * Message counts of the carts on the current page: cart id => array( sent, pending, failed ).
	 *
	 * @var array
	 */
	private $counts = array();

	/**
	 * The filters in effect, as the visitor chose them (period, from, to, status, s).
	 *
	 * @var array
	 */
	private $view = array();

	public function __construct() {
		parent::__construct(
			array(
				'plural'   => 'cartwin-carts',
				'singular' => 'cartwin-cart',
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_columns() {
		return array(
			'cb'        => '<input type="checkbox" />',
			'customer'  => __( 'Customer', 'cartwin' ),
			'email'     => __( 'Email', 'cartwin' ),
			'phone'     => __( 'Phone', 'cartwin' ),
			'items'     => __( 'Product Name', 'cartwin' ),
			'total'     => __( 'Value', 'cartwin' ),
			'status'    => __( 'Status', 'cartwin' ),
			'followups' => __( 'Follow-ups', 'cartwin' ),
			'captured'  => __( 'Captured', 'cartwin' ),
			'actions'   => __( 'Actions', 'cartwin' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_sortable_columns() {
		return array(
			'total'    => array( 'cart_total', false ),
			'status'   => array( 'status', false ),
			'captured' => array( 'cart_time', true ),
		);
	}

	/**
	 * Loads one page of carts.
	 *
	 * @param array $filters Prepared filters, from CartWin_Admin::filters().
	 * @param array $view    The same filters as the visitor chose them (period, from, to, status, s).
	 */
	public function prepare_items( array $filters = array(), array $view = array() ) {
		$per_page = 20;
		$this->view = $view;

		$filters['per_page']    = $per_page;
		$total                  = CartWin_Reports::count_carts( $filters );

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->items           = CartWin_Reports::get_carts( $filters );
		$this->counts          = CartWin_Reports::message_counts( wp_list_pluck( $this->items, 'id' ) );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_bulk_actions() {
		return array(
			'export' => __( 'Export to CSV', 'cartwin' ),
			'lost'   => __( 'Mark as lost', 'cartwin' ),
			'delete' => __( 'Delete', 'cartwin' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	protected function column_cb( $cart ) {
		return sprintf( '<input type="checkbox" name="cart_ids[]" value="%d" />', (int) $cart['id'] );
	}

	/**
	 * Renders a column.
	 *
	 * @param array  $cart   Cart.
	 * @param string $column Column name.
	 * @return string
	 */
	protected function column_default( $cart, $column ) {
		switch ( $column ) {
			case 'customer':
				$name = trim( trim( (string) ( $cart['first_name'] ?? '' ) ) . ' ' . trim( (string) ( $cart['last_name'] ?? '' ) ) );
				if ( '' === $name ) {
					return '<span class="cartwin-muted">' . esc_html__( 'Guest', 'cartwin' ) . '</span>';
				}
				$view = CartWin_Admin::url( 'carts', array( CartWin_Admin::VIEW => 'cart', 'id' => (int) $cart['id'] ) );

				return '<strong><a href="' . esc_url( $view ) . '">' . esc_html( $name ) . '</a></strong>';
			case 'email':
				$email = (string) ( $cart['email'] ?? '' );
				if ( '' === $email ) {
					return '<span class="cartwin-muted">&ndash;</span>';
				}

				return '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
			case 'phone':
				$phone = (string) ( $cart['phone'] ?? '' );
				if ( '' === $phone ) {
					return '<span class="cartwin-muted">&ndash;</span>';
				}

				return '<a href="tel:' . esc_attr( $phone ) . '">' . esc_html( $phone ) . '</a>';
			case 'actions':
				$view    = CartWin_Admin::url( 'carts', array( CartWin_Admin::VIEW => 'cart', 'id' => (int) $cart['id'] ) );
				$buttons = '<a class="button button-small" href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'cartwin' ) . '</a>';
				if ( ! $cart['unsubscribed'] ) {
					$buttons .= ' <a class="button button-small cartwin-confirm" href="' . esc_url( CartWin_Admin::action_url( 'cart_unsubscribe', array( 'id' => (int) $cart['id'] ) ) ) . '">' . esc_html__( 'Unsubscribe', 'cartwin' ) . '</a>';
				}
				$buttons .= ' <a class="button button-small cartwin-confirm" href="' . esc_url( CartWin_Admin::action_url( 'cart_delete', array( 'id' => (int) $cart['id'] ) ) ) . '">' . esc_html__( 'Delete', 'cartwin' ) . '</a>';

				return $buttons;
			case 'items':
				return $this->items_summary( $cart );
			case 'total':
				return esc_html( cartwin_price( $cart['cart_total'], $cart['currency'] ) );
			case 'status':
				$out = $this->cart_status( $cart['status'], $cart['recovered'] );
				if ( $cart['unsubscribed'] ) {
					$out .= '<br/><span class="cartwin-muted">' . esc_html__( 'Unsubscribed', 'cartwin' ) . '</span>';
				}
				return $out;
			case 'followups':
				$count = isset( $this->counts[ $cart['id'] ] ) ? $this->counts[ $cart['id'] ] : array( 'sent' => 0, 'pending' => 0, 'failed' => 0 );
				$bits  = array( sprintf( '%d ' . _n( 'sent', 'sent', $count['sent'], 'cartwin' ), (int) $count['sent'] ) );
				if ( $count['pending'] ) {
					$bits[] = sprintf( '%d ' . _n( 'queued', 'queued', $count['pending'], 'cartwin' ), (int) $count['pending'] );
				}
				$out = esc_html( implode( ', ', $bits ) );
				if ( $count['failed'] ) {
					$out .= '<br/><span class="cartwin-failed">' . esc_html( sprintf( '%d ' . _n( 'failed', 'failed', $count['failed'], 'cartwin' ), (int) $count['failed'] ) ) . '</span>';
				}
				return $out;
			case 'captured':
				return esc_html( cartwin_local_date( $cart['cart_time'] ) );
		}

		return '';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function handle_row_actions( $cart, $column, $primary ) {
		if ( $primary !== $column ) {
			return '';
		}

		// The everyday actions (view, unsubscribe, delete) sit in their own column; the hover
		// menu keeps only the operational ones.
		$actions = array();
		if ( CartWin_Data::STATUS_ABANDONED === $cart['status'] && ! $cart['unsubscribed'] ) {
			$actions['send'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( CartWin_Admin::action_url( 'cart_send', array( 'id' => (int) $cart['id'] ) ) ),
				esc_html__( 'Send now', 'cartwin' )
			);
		}
		if ( in_array( $cart['status'], array( CartWin_Data::STATUS_NORMAL, CartWin_Data::STATUS_ABANDONED ), true ) ) {
			$actions['lost'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( CartWin_Admin::action_url( 'cart_lost', array( 'id' => (int) $cart['id'] ) ) ),
				esc_html__( 'Mark as lost', 'cartwin' )
			);
		}

		return $this->row_actions( $actions );
	}

	/**
	 * {@inheritdoc}
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		$this->filters(
			$this->view,
			array( 'status' ),
			array( 'page' => CartWin_Admin::PAGE, CartWin_Admin::TAB => 'carts' )
		);

		$args = array(
			'type'   => 'carts',
			'period' => isset( $this->view['period'] ) ? $this->view['period'] : '30',
			'status' => isset( $this->view['status'] ) ? $this->view['status'] : 'all',
			's'      => isset( $this->view['s'] ) ? $this->view['s'] : '',
			'from'   => isset( $this->view['from'] ) ? $this->view['from'] : '',
			'to'     => isset( $this->view['to'] ) ? $this->view['to'] : '',
		);
		printf(
			'<a href="%s" class="button">%s</a>',
			esc_url( CartWin_Admin::action_url( 'export', $args, 'carts' ) ),
			esc_html__( 'Export to CSV', 'cartwin' )
		);
	}
}
