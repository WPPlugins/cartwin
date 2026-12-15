<?php
/**
 * List table: every queued and sent follow-up.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class CartWin_List_Table_Messages extends CartWin_List_Table {

	/**
	 * The filters as the visitor chose them (period, from, to, channel, msg, s).
	 *
	 * @var array
	 */
	private $view = array();

	public function __construct() {
		parent::__construct(
			array(
				'plural'   => 'cartwin-messages',
				'singular' => 'cartwin-message',
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_columns() {
		return array(
			'customer' => __( 'Customer', 'cartwin' ),
			'channel'  => __( 'Channel', 'cartwin' ),
			'message'  => __( 'Subject', 'cartwin' ),
			'status'   => __( 'Status', 'cartwin' ),
			'when'     => __( 'Sent / due', 'cartwin' ),
			'tracking' => __( 'Tracking', 'cartwin' ),
			'note'     => __( 'Notes', 'cartwin' ),
		);
	}

	/**
	 * Loads one page of messages.
	 *
	 * @param array $filters Prepared filters, from CartWin_Admin::filters().
	 * @param array $view    The same filters as the visitor chose them.
	 */
	public function prepare_items( array $filters = array(), array $view = array() ) {
		$per_page = 20;
		$this->view = $view;

		$filters['per_page']    = $per_page;
		$total                  = CartWin_Reports::count_messages( $filters );

		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->items           = CartWin_Reports::get_messages( $filters );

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
		return array();
	}

	/**
	 * A coloured status label.
	 *
	 * @param string $status Message status.
	 * @return string
	 */
	private function status( $status ) {
		$labels = array(
			CartWin_Data::MSG_PENDING   => __( 'Queued', 'cartwin' ),
			CartWin_Data::MSG_SENDING   => __( 'Sending', 'cartwin' ),
			CartWin_Data::MSG_SENT      => __( 'Sent', 'cartwin' ),
			CartWin_Data::MSG_FAILED    => __( 'Failed', 'cartwin' ),
			CartWin_Data::MSG_SKIPPED   => __( 'Skipped', 'cartwin' ),
			CartWin_Data::MSG_CANCELLED => __( 'Cancelled', 'cartwin' ),
		);

		return '<span class="cartwin-badge cartwin-' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>';
	}

	/**
	 * Renders a column.
	 *
	 * @param array  $message Message.
	 * @param string $column  Column name.
	 * @return string
	 */
	protected function column_default( $message, $column ) {
		switch ( $column ) {
			case 'customer':
				return $this->customer( $message );
			case 'channel':
				$labels = array( 'email' => __( 'Email', 'cartwin' ), 'sms' => __( 'SMS', 'cartwin' ), 'whatsapp' => __( 'WhatsApp', 'cartwin' ) );

				return esc_html( isset( $labels[ $message['channel'] ] ) ? $labels[ $message['channel'] ] : $message['channel'] );
			case 'message':
				// The subject the customer received; the template's name under it. For a queued
				// message the subject is not rendered yet, so only the name can be shown. The same
				// goes for messages imported from another plugin, whose real subject is unknown.
				$out = '';
				if ( '' !== (string) $message['subject'] ) {
					$out .= '<strong>' . esc_html( $message['subject'] ) . '</strong>';
					if ( '' !== (string) $message['title'] && $message['title'] !== $message['subject'] ) {
						$out .= '<div class="cartwin-muted">' . esc_html( $message['title'] ) . '</div>';
					}
				} else {
					$out .= '<strong>' . esc_html( $message['title'] ) . '</strong>';
				}
				if ( $message['coupon_code'] ) {
					/* translators: placeholders are replaced with the values shown on the screen. */
					$out .= '<div class="cartwin-muted">' . sprintf( esc_html__( 'Coupon: %s', 'cartwin' ), '<code>' . esc_html( $message['coupon_code'] ) . '</code>' ) . '</div>';
				}
				return $out;
			case 'status':
				return $this->status( $message['status'] );
			case 'when':
				if ( '' !== $message['sent_at'] ) {
					return esc_html( cartwin_local_date( $message['sent_at'] ) );
				}

				return $message['scheduled_at'] ? esc_html( cartwin_local_date( $message['scheduled_at'] ) ) : '&mdash;';
			case 'tracking':
				if ( 'email' !== $message['channel'] || CartWin_Data::MSG_SENT !== $message['status'] ) {
					return '&mdash;';
				}
				$bits = array( sprintf( '%d ' . _n( 'open', 'opens', $message['open_count'], 'cartwin' ), (int) $message['open_count'] ), sprintf( '%d ' . _n( 'click', 'clicks', $message['click_count'], 'cartwin' ), (int) $message['click_count'] ) );
				$out  = esc_html( implode( ', ', $bits ) );
				if ( '' !== $message['unsubscribed_at'] ) {
					$out .= '<div class="cartwin-muted">' . esc_html__( 'Unsubscribed', 'cartwin' ) . '</div>';
				}

				return $out;
			case 'note':
				$out = esc_html( $message['note'] );
				if ( $message['gateway_id'] ) {
					$out .= '<div class="cartwin-muted">' . esc_html( substr( (string) $message['gateway_id'], 0, 24 ) ) . '</div>';
				}

				return '' !== $out ? $out : '&mdash;';
		}

		return '';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function handle_row_actions( $message, $column, $primary ) {
		if ( $primary !== $column ) {
			return '';
		}

		$actions = array(
			'cart' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( CartWin_Admin::url( 'carts', array( CartWin_Admin::VIEW => 'cart', 'id' => (int) $message['cart_id'] ) ) ),
				esc_html__( 'View cart', 'cartwin' )
			),
		);
		if ( CartWin_Data::MSG_FAILED === $message['status'] ) {
			$actions['retry'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( CartWin_Admin::action_url( 'message_retry', array( 'id' => (int) $message['id'] ) ) ),
				esc_html__( 'Queue again', 'cartwin' )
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
			array( 'channel', 'msg' ),
			array( 'page' => CartWin_Admin::PAGE, CartWin_Admin::TAB => 'messages' )
		);

		$args = array(
			'type'    => 'messages',
			'period'  => isset( $this->view['period'] ) ? $this->view['period'] : '30',
			'channel' => isset( $this->view['channel'] ) ? $this->view['channel'] : '',
			'msg'     => isset( $this->view['msg'] ) ? $this->view['msg'] : '',
			's'       => isset( $this->view['s'] ) ? $this->view['s'] : '',
			'from'    => isset( $this->view['from'] ) ? $this->view['from'] : '',
			'to'      => isset( $this->view['to'] ) ? $this->view['to'] : '',
		);
		printf(
			'<a href="%s" class="button">%s</a>',
			esc_url( CartWin_Admin::action_url( 'export', $args, 'messages' ) ),
			esc_html__( 'Export to CSV', 'cartwin' )
		);
	}
}
