<?php
/**
 * WordPress privacy tools: export and erase the personal data kept in carts.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the privacy tools look into the plugin's own tables while the store owner watches, and nothing is read twice.

final class CartWin_Privacy {

	/**
	 * @var CartWin_Privacy|null
	 */
	private static $instance = null;

	/**
	 * Rows handled per call.
	 */
	const PAGE_SIZE = 200;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Privacy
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
	 * Registers the exporter and the eraser.
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'eraser' ) );
	}

	/**
	 * Declares the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function exporter( $exporters ) {
		if ( ! CartWin_Install::ready() ) {
			return $exporters;
		}

		$exporters['cartwin'] = array(
			'exporter_friendly_name' => __( 'CartWin carts', 'cartwin' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Declares the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function eraser( $erasers ) {
		if ( ! CartWin_Install::ready() ) {
			return $erasers;
		}

		$erasers['cartwin'] = array(
			'eraser_friendly_name' => __( 'CartWin carts', 'cartwin' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * The carts of one email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page, starting at 1.
	 * @return array Carts.
	 */
	private function carts_for( $email, $page ) {
		global $wpdb;

		// An address that is not one sanitises to an empty string, and carts that were captured
		// by phone only have an empty one: they must never match a mistyped request.
		$email = strtolower( sanitize_email( (string) $email ) );
		if ( '' === $email ) {
			return array();
		}

		$rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from the plugin's fixed map; all values are prepared.
			$wpdb->prepare(
				'SELECT * FROM ' . CartWin_Install::table( 'carts' ) . ' WHERE email = %s ORDER BY id ASC LIMIT %d, %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's fixed map; all values are prepared.
				array( $email, ( max( 1, (int) $page ) - 1 ) * self::PAGE_SIZE, self::PAGE_SIZE )
			)
		);

		return array_values( array_filter( array_map( array( CartWin_Data::instance(), 'hydrate' ), (array) $rows ) ) );
	}

	/**
	 * Exports the personal data of one email address.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page, starting at 1.
	 * @return array
	 */
	public function export( $email_address, $page = 1 ) {
		$carts = $this->carts_for( $email_address, $page );
		$items = array();

		foreach ( $carts as $cart ) {
			$names = array();
			foreach ( $cart['items'] as $item ) {
				$names[] = cartwin_clean_name( isset( $item['name'] ) ? $item['name'] : '#' . ( isset( $item['product_id'] ) ? $item['product_id'] : 0 ) ) . ' x ' . ( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
			}

			$data = array(
				array( 'name' => __( 'Cart ID', 'cartwin' ), 'value' => (string) $cart['id'] ),
				array( 'name' => __( 'Email', 'cartwin' ), 'value' => $cart['email'] ),
				array( 'name' => __( 'Phone', 'cartwin' ), 'value' => $cart['phone'] ),
				array( 'name' => __( 'Name', 'cartwin' ), 'value' => trim( $cart['first_name'] . ' ' . $cart['last_name'] ) ),
				array( 'name' => __( 'Items', 'cartwin' ), 'value' => implode( ', ', $names ) ),
				array( 'name' => __( 'Cart value', 'cartwin' ), 'value' => cartwin_price( $cart['cart_total'], $cart['currency'] ) ),
				array( 'name' => __( 'Status', 'cartwin' ), 'value' => $cart['status'] ),
			);
			foreach ( array( 'billing' => __( 'Billing address', 'cartwin' ), 'shipping' => __( 'Shipping address', 'cartwin' ) ) as $group => $label ) {
				$lines = array_filter( array_map( 'trim', array_map( 'strval', (array) ( isset( $cart['fields'][ $group ] ) ? $cart['fields'][ $group ] : array() ) ) ) );
				if ( $lines ) {
					$data[] = array( 'name' => $label, 'value' => implode( ', ', $lines ) );
				}
			}

			$items[] = array(
				'group_id'    => 'cartwin-carts',
				'group_label' => __( 'Abandoned carts', 'cartwin' ),
				'item_id'     => 'cartwin-cart-' . $cart['id'],
				'data'        => $data,
			);
		}

		return array(
			'data' => $items,
			'done' => count( $carts ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Removes the personal data from the carts of one email address.
	 *
	 * What was bought and when is kept, because the reports need it; who the
	 * customer was is removed.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page, starting at 1.
	 * @return array
	 */
	public function erase( $email_address, $page = 1 ) {
		$carts    = $this->carts_for( $email_address, $page );
		$removed  = 0;
		$data     = CartWin_Data::instance();

		foreach ( $carts as $cart ) {
			$data->update_cart(
				$cart['id'],
				array(
					'email'        => '',
					'phone'        => '',
					'first_name'   => '',
					'last_name'    => '',
					'other_fields' => '{}',
				)
			);
			$removed++;
		}

		// The activity log holds the address and the number too; they go with the rest of the customer's data.
		CartWin_Logger::forget( wp_list_pluck( $carts, 'id' ), array( strtolower( sanitize_email( (string) $email_address ) ) ), array_filter( wp_list_pluck( $carts, 'phone' ) ) );

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $carts ) < self::PAGE_SIZE,
		);
	}
}
