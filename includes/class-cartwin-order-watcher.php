<?php
/**
 * Watches orders: when a customer who had an open cart places an order, the
 * cart is closed and, if the customer had been reminded about it, counted as
 * recovered.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Order_Watcher {

	/**
	 * @var CartWin_Order_Watcher|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Order_Watcher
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
	 * Wires the order hooks. Classic checkout, block checkout and orders
	 * created by hand all end up in handle().
	 */
	public function register() {
		add_action( 'woocommerce_new_order', array( $this, 'new_order' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'order_id' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'order' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'status_changed' ), 10, 4 );
	}

	/**
	 * Order created.
	 *
	 * @param int      $order_id Order id.
	 * @param WC_Order $order    Order.
	 */
	public function new_order( $order_id, $order = null ) {
		$this->handle( $order ? $order : $order_id );
	}

	/**
	 * Classic checkout finished.
	 *
	 * @param int $order_id Order id.
	 */
	public function order_id( $order_id ) {
		$this->handle( $order_id );
	}

	/**
	 * Block checkout finished.
	 *
	 * @param WC_Order $order Order.
	 */
	public function order( $order ) {
		$this->handle( $order );
	}

	/**
	 * Order status changed (for example pending payment to processing).
	 *
	 * @param int      $order_id Order id.
	 * @param string   $from     Previous status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public function status_changed( $order_id, $from, $to, $order ) {
		$this->handle( $order );
	}

	/**
	 * Closes the customer's open carts for an order that counts as a purchase.
	 *
	 * Orders that do not count as a purchase yet (pending payment, failed,
	 * drafts created by the block checkout) leave the carts open, so a shopper
	 * who dropped off at the payment step still gets their reminders.
	 *
	 * @param WC_Order|int|null $order Order or order id.
	 */
	public function handle( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return;
		}
		if ( ! in_array( $order->get_status(), (array) CartWin_Settings::get( 'exclude_order_statuses' ), true ) ) {
			return;
		}
		if ( ! CartWin_Install::ready() ) {
			return;
		}

		$token   = CartWin_Links::current_token();
		$open    = CartWin_Data::instance()->get_open_carts_for_customer( $order->get_user_id(), $order->get_billing_email(), $token );
		$found   = CartWin_Data::instance()->complete_for_order( $order, $token );
		// complete_for_order() only reports the carts that count as recovered; the others are closed silently.
		$matched = array();
		foreach ( array_merge( $open, $found ) as $cart ) {
			$matched[ (int) $cart['id'] ] = $cart;
		}
		$this->backfill_from_order( $matched, $order );
		$recovered = array();
		foreach ( $found as $cart ) {
			if ( ! empty( $cart['recovered'] ) ) {
				$recovered[] = $cart;
			}
		}

		$about_order = array( 'order' => $order->get_id(), 'status' => $order->get_status(), 'total' => (float) $order->get_total() );
		foreach ( $recovered as $cart ) {
			CartWin_Logger::info(
				'order',
				sprintf( 'Cart #%1$d was recovered by order #%2$s', (int) $cart['id'], (string) $order->get_order_number() ),
				$about_order + array( 'cart' => (int) $cart['id'], 'email' => (string) $cart['email'], 'messages' => count( CartWin_Data::instance()->get_cart_messages( (int) $cart['id'] ) ) )
			);
		}
		$recovered_ids = wp_list_pluck( $recovered, 'id' );
		foreach ( (array) $open as $cart ) {
			if ( ! in_array( $cart['id'], $recovered_ids, true ) ) {
				CartWin_Logger::info(
					'order',
					sprintf( 'Cart #%1$d was closed by order #%2$s. The customer had not been reminded, so it does not count as recovered.', (int) $cart['id'], (string) $order->get_order_number() ),
					$about_order + array( 'cart' => (int) $cart['id'], 'email' => (string) $cart['email'] )
				);
			}
		}
		if ( ! $open ) {
			CartWin_Logger::debug( 'order', sprintf( 'Order #%1$s matched no open cart', (string) $order->get_order_number() ), $about_order + array( 'email' => (string) $order->get_billing_email() ) );
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'cartwin_prefill', array() );
		}

		foreach ( $recovered as $cart ) {
			if ( CartWin_Settings::get( 'notify_recovered' ) ) {
				CartWin_Channel_Email::instance()->notify_recovered( $cart, $order );
			}
			CartWin_Webhooks::fire( 'recovered', CartWin_Webhooks::payload( $cart, 'recovered' ) );
		}
	}

	/**
	 * Fills the contact fields a shopper never typed while the cart was open with what the order
	 * knows: the checkout captures a field the moment it is typed, but the phone and the rest of
	 * the address are often completed only on the way to paying, after the last capture ran.
	 * Nothing the shopper typed is ever overwritten — only empty fields are filled.
	 *
	 * @param array   $carts Carts matched to the order, keyed by id.
	 * @param WC_Order $order The order.
	 */
	private function backfill_from_order( array $carts, $order ) {
		$data = CartWin_Data::instance();

		foreach ( $carts as $cart ) {
			$changes = array();

			if ( '' === (string) ( $cart['phone'] ?? '' ) && '' !== trim( (string) $order->get_billing_phone() ) ) {
				// A number typed without a country code gets the store's, like every other number the plugin stores.
				$changes['phone'] = cartwin_normalize_phone( $order->get_billing_phone(), (string) CartWin_Settings::get( 'sms_default_cc' ) );
			}
			if ( '' === trim( (string) ( $cart['first_name'] ?? '' ) ) && '' !== trim( (string) $order->get_billing_first_name() ) ) {
				$changes['first_name'] = substr( sanitize_text_field( (string) $order->get_billing_first_name() ), 0, 100 );
			}
			if ( '' === trim( (string) ( $cart['last_name'] ?? '' ) ) && '' !== trim( (string) $order->get_billing_last_name() ) ) {
				$changes['last_name'] = substr( sanitize_text_field( (string) $order->get_billing_last_name() ), 0, 100 );
			}

			$fields = json_decode( (string) ( $cart['other_fields'] ?? '' ), true );
			if ( ! is_array( $fields ) ) {
				$fields = array();
			}
			foreach ( array( 'billing', 'shipping' ) as $group ) {
				$have   = isset( $fields[ $group ] ) && is_array( $fields[ $group ] ) ? $fields[ $group ] : array();
				$address = $order->get_address( $group );
				foreach ( $address as $key => $value ) {
					if ( ! is_scalar( $value ) || in_array( $key, array( 'email', 'phone' ), true ) ) {
						continue;
					}
					if ( '' === trim( (string) ( $have[ $key ] ?? '' ) ) && '' !== trim( (string) $value ) ) {
						$have[ $key ] = substr( sanitize_text_field( (string) $value ), 0, 200 );
					}
				}
				if ( '' === trim( (string) ( $have['phone'] ?? '' ) ) && '' !== trim( (string) $order->get_billing_phone() ) ) {
					$have['phone'] = (string) $order->get_billing_phone();
				}
				$fields[ $group ] = $have;
			}
			$changes['other_fields'] = wp_json_encode( $fields );

			$data->update_cart( (int) $cart['id'], $changes );
			if ( isset( $changes['phone'] ) ) {
				CartWin_Logger::debug(
					'order',
					'Contact details were completed from the order',
					array( 'cart' => (int) $cart['id'], 'order' => $order->get_id(), 'phone' => $changes['phone'] )
				);
			}
		}
	}
}
