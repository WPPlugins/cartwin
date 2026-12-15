<?php
/**
 * Captures carts while the shopper fills in the checkout page.
 *
 * Three sources feed the same capture():
 *  - the checkout script (guests and logged-in shoppers, as they type),
 *  - page loads of the cart and checkout pages (logged-in shoppers),
 *  - "add to cart" requests (logged-in shoppers, flushed at shutdown).
 *
 * Only fields from a fixed whitelist are ever stored.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Capture {

	const ACTION    = 'cartwin_capture';
	const NONCE     = 'cartwin_capture';
	const SCRIPT    = 'cartwin-checkout';
	const STYLE     = 'cartwin-checkout';
	const MAX_BODY  = 8192;
	const RATELIMIT = 90;

	/**
	 * Address keys accepted from the browser.
	 *
	 * @var array
	 */
	private static $address_keys = array( 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );

	/**
	 * @var CartWin_Capture|null
	 */
	private static $instance = null;

	/**
	 * @var bool Whether a logged-in capture is waiting for shutdown.
	 */
	private $queued = false;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Capture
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
	 * Wires the capture sources.
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'woocommerce_blocks_enqueue_checkout_block_scripts_after', array( $this, 'enqueue' ) );
		add_action( 'wc_ajax_' . self::ACTION, array( $this, 'handle' ) );

		add_action( 'wp', array( $this, 'capture_on_page' ) );
		add_action( 'woocommerce_add_to_cart', array( $this, 'queue_for_shutdown' ), 10, 0 );
		add_action( 'shutdown', array( $this, 'flush_queue' ), 9 );

		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'consent_fields' ) );

		// The nonce of the capture script stays valid for a day or two, like the ones of the
		// checkout itself: a shopper may keep the page open overnight.
		add_filter( 'nonce_life', array( __CLASS__, 'nonce_life' ), 10, 2 );

		// The order was placed: whatever the shopper typed is in POST now. This is the safety
		// net behind the checkout script — a field typed in the second before "place order"
		// cannot be missed.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'capture_from_order_post' ), 10 );
	}

	/* ------------------------------------------------------------------ *
	 * Checkout page
	 * ------------------------------------------------------------------ */

	/**
	 * Loads the capture script on the checkout page.
	 */
	public function enqueue() {
		if ( ! $this->active() || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		wp_register_script( self::SCRIPT, CARTWIN_URL . 'assets/js/checkout.js', array(), cartwin_asset_version( 'assets/js/checkout.js' ), true );
		wp_register_style( self::STYLE, CARTWIN_URL . 'assets/css/checkout.css', array(), cartwin_asset_version( 'assets/css/checkout.css' ) );

		$config = array(
			'ajaxUrl'   => WC_AJAX::get_endpoint( self::ACTION ),
			'nonce'     => wp_create_nonce( self::NONCE ),
			'gdpr'      => (bool) CartWin_Settings::get( 'gdpr_enabled' ),
			'phoneGdpr' => (bool) CartWin_Settings::get( 'gdpr_phone_enabled' ),
			'noThanks'  => __( 'No, thanks', 'cartwin' ),
			'gdprText'  => (string) CartWin_Settings::get( 'gdpr_message' ),
			'phoneText' => (string) CartWin_Settings::get( 'gdpr_phone_message' ),
		);

		wp_add_inline_script( self::SCRIPT, 'window.cartwinParams = ' . wp_json_encode( $config ) . ';', 'before' );
		wp_enqueue_script( self::SCRIPT );
		wp_enqueue_style( self::STYLE );
	}

	/**
	 * Whether tracking is switched on, and the plugin can store what it tracks.
	 *
	 * @return bool
	 */
	private function active() {
		return CartWin_Settings::get( 'enabled' ) && CartWin_Settings::get( 'capture_enabled' ) && CartWin_Install::ready();
	}

	/**
	 * How long a capture nonce stays valid: the tick WordPress measures nonces in becomes a
	 * day instead of half a day, so a nonce is good for a day or two.
	 *
	 * Only for the nonce of the capture script; every other nonce keeps WordPress' default.
	 *
	 * @param int    $life   Lifetime in seconds.
	 * @param string $action The nonce's action.
	 * @return int
	 */
	public static function nonce_life( $life, $action ) {
		return self::NONCE === $action ? 2 * DAY_IN_SECONDS : $life;
	}

	/**
	 * Adds the consent checkboxes to the classic checkout.
	 */
	public function consent_fields() {
		if ( ! $this->active() || is_user_logged_in() ) {
			return;
		}
		$rows = array();

		if ( CartWin_Settings::get( 'gdpr_enabled' ) ) {
			$rows[] = array( 'cartwin_consent', (string) CartWin_Settings::get( 'gdpr_message' ) );
		}
		if ( CartWin_Settings::get( 'gdpr_phone_enabled' ) ) {
			// Asked whenever a number may be stored — the text channels being off does not
			// change that the number is kept for the store.
			$rows[] = array( 'cartwin_phone_consent', (string) CartWin_Settings::get( 'gdpr_phone_message' ) );
		}
		if ( ! $rows ) {
			return;
		}
		?>
		<div class="cartwin-consent">
			<?php foreach ( $rows as $row ) : ?>
				<p class="form-row" id="<?php echo esc_attr( $row[0] ); ?>_row">
					<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
						<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="<?php echo esc_attr( $row[0] ); ?>" id="<?php echo esc_attr( $row[0] ); ?>" />
						<span><?php echo esc_html( $row[1] ); ?></span>
					</label>
					<a href="#" class="cartwin-no-thanks"><?php echo esc_html( __( 'No, thanks', 'cartwin' ) ); ?></a>
				</p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Capture endpoint
	 * ------------------------------------------------------------------ */

	/**
	 * Answers the checkout script.
	 */
	public function handle() {
		$result = $this->from_request();
		$error  = is_wp_error( $result ) ? $result->get_error_code() : null;
		if ( $error ) {
			CartWin_Logger::debug( 'capture', 'Capture request refused: ' . $error );
		}

		wp_send_json(
			$error
				? array( 'ok' => false, 'code' => $error )
				: array( 'ok' => true, 'data' => array( 'tracked' => true ) ),
			'denied' === $error ? 403 : 200
		);
	}

	/**
	 * Reads and validates the request body of the capture endpoint.
	 *
	 * The endpoint is open to shoppers who are not logged in, so it rests on three proofs
	 * that a request comes from this site's own checkout page and nobody else: a nonce
	 * that the page hands to the script (checked here), the origin of the request, and —
	 * for everything that touches an existing cart — the visitor's own cart token.
	 *
	 * @return array|WP_Error Cart, or an error with a short machine readable code.
	 */
	private function from_request() {
		if ( ! $this->active() ) {
			return new WP_Error( 'disabled', 'Tracking is disabled.' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked right here, with the nonce the checkout page printed for the script.
		$nonce = isset( $_POST['cartwin_nonce'] ) && is_string( $_POST['cartwin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['cartwin_nonce'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return new WP_Error( 'denied', 'The request does not carry the nonce of the checkout page.' );
		}
		if ( ! self::allowed_origin() ) {
			return new WP_Error( 'denied', 'Request came from another site.' );
		}
		if ( ! self::within_rate_limit() ) {
			return new WP_Error( 'denied', 'Too many requests.' );
		}
		if ( ! empty( $_COOKIE[ CartWin_Links::NO_TRACK ] ) ) {
			return new WP_Error( 'no_track', 'Visitor opted out.' );
		}

		$raw = isset( $_POST['cartwin_fields'] ) && is_string( $_POST['cartwin_fields'] ) ? wp_unslash( $_POST['cartwin_fields'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above; this is JSON, decoded and sanitized field by field below.
		if ( '' === $raw || strlen( $raw ) > self::MAX_BODY ) {
			return new WP_Error( 'bad_request', 'Missing or oversized body.' );
		}

		$fields = json_decode( $raw, true );
		if ( ! is_array( $fields ) ) {
			return new WP_Error( 'bad_request', 'Malformed body.' );
		}

		// Clean as early as possible: plain values are stripped of markup, arrays are kept
		// for the field-specific cleaners further down. Nothing here is trusted yet.
		$clean = array();
		foreach ( $fields as $key => $value ) {
			$safe_key = sanitize_key( (string) $key );
			if ( '' === $safe_key ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$nested = array();
				foreach ( $value as $nkey => $nvalue ) {
					$nested[ sanitize_key( (string) $nkey ) ] = is_scalar( $nvalue ) ? sanitize_text_field( (string) $nvalue ) : '';
				}
				$clean[ $safe_key ] = $nested;
			} elseif ( is_scalar( $value ) ) {
				$clean[ $safe_key ] = sanitize_text_field( (string) $value );
			}
		}

		return $this->capture( $clean, 'checkout page script' );
	}

	/**
	 * The order was just placed: read every billing and shipping field the shopper typed out of
	 * POST and update their cart with it. Whatever the checkout script may have missed — a field
	 * typed in the last second, an autofill the listeners did not see — is in POST now.
	 *
	 * Runs inside WooCommerce's own "order processed" hook, which WooCommerce only fires after
	 * it verified the checkout nonce of this submission (class-wc-checkout.php, process_checkout()).
	 */
	public function capture_from_order_post() {
		if ( ! $this->active() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the nonce of this checkout POST before firing the hook this runs in (see above).
		$text  = function ( $key ) {
			return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
		};
		$input = array(
			'email'         => isset( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['billing_email'] ) ) : '',
			'phone'         => $text( 'billing_phone' ) !== '' ? $text( 'billing_phone' ) : $text( 'shipping_phone' ),
			'first_name'    => $text( 'billing_first_name' ) !== '' ? $text( 'billing_first_name' ) : $text( 'shipping_first_name' ),
			'last_name'     => $text( 'billing_last_name' ) !== '' ? $text( 'billing_last_name' ) : $text( 'shipping_last_name' ),
			'consent'       => ! empty( $_POST['cartwin_consent'] ),
			'phone_consent' => ! empty( $_POST['cartwin_phone_consent'] ),
			'billing'       => array(),
			'shipping'      => array(),
		);
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( array( 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $key ) {
				$value = $text( $group . '_' . $key );
				if ( '' !== $value ) {
					$input[ $group ][ $key ] = $value;
				}
			}
		}

		$this->capture( $input, 'checkout: the order was placed' );
	}

	/**
	 * Whether the request, when it names an origin, names this site.
	 *
	 * @return bool
	 */
	private static function allowed_origin() {
		if ( empty( $_SERVER['HTTP_ORIGIN'] ) ) {
			return true;
		}
		$origin = strtolower( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ), PHP_URL_HOST ) );

		return '' !== $origin && strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $origin;
	}

	/**
	 * Caps how often one visitor may call the endpoint.
	 *
	 * @return bool False when over the limit.
	 */
	private static function within_rate_limit() {
		$ip = empty( $_SERVER['REMOTE_ADDR'] ) ? '' : (string) rest_is_ip_address( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
		if ( '' === $ip ) {
			return true;
		}

		$key   = 'cartwin_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::RATELIMIT ) {
			return false;
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );

		return true;
	}

	/* ------------------------------------------------------------------ *
	 * Capture
	 * ------------------------------------------------------------------ */

	/**
	 * Saves what the current visitor has in their cart.
	 *
	 * @param array  $input  Optional contact details from the browser: email, phone, first_name, last_name, consent, phone_consent, billing[], shipping[].
	 * @param string $origin What triggered the capture; only for the activity log.
	 * @return array|WP_Error Cart, or an error.
	 */
	public function capture( array $input = array(), $origin = 'checkout page script' ) {
		if ( ! self::cart_ready() ) {
			return new WP_Error( 'no_cart', 'WooCommerce has no cart in this request.' );
		}

		$user_id = get_current_user_id();
		if ( $user_id && $this->is_ignored_user( $user_id ) ) {
			CartWin_Logger::debug( 'capture', 'Cart not captured: the user role is not tracked', array( 'origin' => (string) $origin, 'user' => (int) $user_id ) );
			return new WP_Error( 'ignored_role', 'User role is not tracked.' );
		}

		if ( WC()->cart->is_empty() ) {
			// The shopper removed everything: forget their open cart.
			CartWin_Data::instance()->delete_open_carts( CartWin_Links::current_token(), $user_id );
			CartWin_Logger::info( 'capture', 'Cart emptied: the stored cart was deleted', array( 'origin' => (string) $origin, 'user' => (int) $user_id ) );

			return new WP_Error( 'empty_cart', 'The cart is empty.' );
		}

		$email = $this->clean_email( isset( $input['email'] ) ? $input['email'] : '' );
		if ( '' === $email && $user_id ) {
			$current  = wp_get_current_user();
			$email    = $current->exists() ? strtolower( (string) $current->user_email ) : '';
		}
		$phone_raw = isset( $input['phone'] ) && is_scalar( $input['phone'] ) ? (string) $input['phone'] : '';
		// The number is always kept when the shopper types one: the store may want to call,
		// whatever the text channels are set to. Only while SMS or WhatsApp is on does it
		// have to be a full international number for automated sending.
		if ( '' === trim( $phone_raw ) ) {
			$phone = '';
		} elseif ( $this->phone_wanted() ) {
			$phone = cartwin_normalize_phone( $phone_raw, (string) CartWin_Settings::get( 'sms_default_cc' ) );
		} else {
			$phone = cartwin_clean_phone( $phone_raw );
		}
		$given = ! empty( $input['consent'] ) || ! empty( $input['phone_consent'] );

		// Guests are only stored after they ticked the consent box, when the store asks for it.
		if ( ! $user_id && CartWin_Settings::get( 'gdpr_enabled' ) && empty( $input['consent'] ) ) {
			$email = '';
		}
		if ( ! $user_id && CartWin_Settings::get( 'gdpr_phone_enabled' ) && empty( $input['phone_consent'] ) ) {
			$phone = '';
		}
		if ( ! $user_id && '' === $email && '' === $phone ) {
			CartWin_Logger::debug( 'capture', 'Cart not captured: nothing to contact the visitor by' );
			return new WP_Error( 'no_contact', 'Nothing to contact the visitor by.' );
		}

		$snapshot = $this->snapshot();
		if ( ! $snapshot ) {
			return new WP_Error( 'no_items', 'The cart has no capturable items.' );
		}

		$cart = CartWin_Data::instance()->save_capture(
			array(
				'token'      => CartWin_Links::current_token(),
				'user_id'    => $user_id,
				'email'      => $email,
				'phone'      => $phone,
				'first_name' => $this->clean_text( $input, 'first_name', 100 ),
				'last_name'  => $this->clean_text( $input, 'last_name', 100 ),
				'items'      => $snapshot['items'],
				'fields'     => array(
					'billing'  => $this->clean_address( $input, 'billing' ),
					'shipping' => $this->clean_address( $input, 'shipping' ),
				),
				'cart_total' => $snapshot['total'],
				'currency'   => get_woocommerce_currency(),
				'language'   => get_locale(),
				'consent'    => $given,
			)
		);

		if ( ! $cart ) {
			CartWin_Logger::error( 'capture', 'The cart could not be saved' );
			return new WP_Error( 'save_failed', 'The cart could not be saved.' );
		}

		if ( CartWin_Links::current_token() !== $cart['token'] ) {
			CartWin_Links::set_cookie( $cart['token'] );
		}

		$contents = array();
		foreach ( (array) $cart['items'] as $item ) {
			if ( is_array( $item ) && isset( $item['product_id'] ) ) {
				$contents[] = (int) $item['product_id'] . ( ! empty( $item['variation_id'] ) ? '-' . (int) $item['variation_id'] : '' ) . ' x ' . ( isset( $item['quantity'] ) ? (int) $item['quantity'] : 1 );
			}
		}

		CartWin_Logger::info(
			'capture',
			! empty( $cart['is_new'] ) ? 'Cart captured' : 'Cart updated by the same shopper',
			array(
				'cart'       => (int) $cart['id'],
				'origin'     => (string) $origin,
				'user'       => (int) $user_id,
				'email'      => (string) $cart['email'],
				'phone'      => (string) $cart['phone'],
				'name'       => trim( (string) $cart['first_name'] . ' ' . (string) $cart['last_name'] ),
				'total'      => (float) $cart['cart_total'],
				'items'      => $contents,
				'consent'    => (int) $cart['consent'],
				'status'     => (string) $cart['status'],
			)
		);

		/**
		 * Fires after a cart was captured or refreshed.
		 *
		 * @param int   $cart_id Cart id.
		 * @param array $cart    Cart.
		 */
		do_action( 'cartwin_cart_captured', $cart['id'], $cart );

		return $cart;
	}

	/**
	 * Whether phone numbers are needed at the moment (SMS or WhatsApp switched on).
	 *
	 * @return bool
	 */
	public function phone_wanted() {
		return CartWin_Settings::get( 'sms_enabled' ) || CartWin_Settings::get( 'wa_enabled' );
	}

	/**
	 * Whether WooCommerce can carry a cart in this request.
	 *
	 * @return bool
	 */
	public static function cart_ready() {
		return function_exists( 'WC' ) && WC()->cart && WC()->session;
	}

	/**
	 * Whether the user belongs to a role the store does not want to track.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	private function is_ignored_user( $user_id ) {
		$user  = get_userdata( $user_id );
		$roles = (array) CartWin_Settings::get( 'ignored_roles' );

		return (bool) ( $user && $roles && array_intersect( (array) $user->roles, $roles ) );
	}

	/**
	 * A valid, lower-cased email address or ''.
	 *
	 * @param mixed $email Raw value.
	 * @return string
	 */
	private function clean_email( $email ) {
		$email = strtolower( sanitize_email( is_scalar( $email ) ? (string) $email : '' ) );

		return is_email( $email ) ? $email : '';
	}

	/**
	 * A short plain-text value or ''.
	 *
	 * @param array  $input  Source.
	 * @param string $key    Key.
	 * @param int    $length Maximum length.
	 * @return string
	 */
	private function clean_text( array $input, $key, $length ) {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? substr( sanitize_text_field( (string) $input[ $key ] ), 0, $length ) : '';
	}

	/**
	 * Keeps only known address keys with plain text values.
	 *
	 * @param array  $input Source.
	 * @param string $group billing|shipping.
	 * @return array
	 */
	private function clean_address( array $input, $group ) {
		$clean = array();
		if ( empty( $input[ $group ] ) || ! is_array( $input[ $group ] ) ) {
			return $clean;
		}

		foreach ( self::$address_keys as $key ) {
			if ( isset( $input[ $group ][ $key ] ) && is_scalar( $input[ $group ][ $key ] ) ) {
				$clean[ $key ] = substr( sanitize_text_field( (string) $input[ $group ][ $key ] ), 0, 200 );
			}
		}

		return $clean;
	}

	/**
	 * Takes a plain-data picture of the current WooCommerce cart.
	 *
	 * @return array|null Array with "items" and "total", or null when there is nothing to save.
	 */
	private function snapshot() {
		try {
			WC()->cart->calculate_totals();
		} catch ( Exception $e ) {
			return null;
		}

		$items = array();
		$total = 0;

		foreach ( (array) WC()->cart->get_cart() as $cart_key => $cart_item ) {
			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			if ( ! $product instanceof WC_Product || empty( $cart_item['product_id'] ) ) {
				continue;
			}
			// Items that only exist because of a bundle or composite product are restored with their parent.
			if ( isset( $cart_item['bundled_by'] ) || isset( $cart_item['composite_parent'] ) ) {
				continue;
			}

			$image_id = (int) $product->get_image_id();
			$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';

			$items[] = array(
				'key'          => (string) $cart_key,
				'product_id'   => (int) $cart_item['product_id'],
				'variation_id' => isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0,
				'variation'    => self::clean_variation( $cart_item ),
				'quantity'     => isset( $cart_item['quantity'] ) ? max( 1, (int) $cart_item['quantity'] ) : 1,
				'line_total'   => isset( $cart_item['line_total'] ) ? round( (float) $cart_item['line_total'], 4 ) : 0,
				'line_tax'     => isset( $cart_item['line_tax'] ) ? round( (float) $cart_item['line_tax'], 4 ) : 0,
				'name'         => cartwin_clean_name( $product->get_name() ),
				'sku'          => $product->get_sku(),
				'price'        => (float) $product->get_price(),
				'image'        => $image ? (string) $image : '',
				'url'          => (string) $product->get_permalink(),
			);

			$total += ( isset( $cart_item['line_total'] ) ? (float) $cart_item['line_total'] : 0 ) + ( isset( $cart_item['line_tax'] ) ? (float) $cart_item['line_tax'] : 0 );
		}

		return $items ? array(
			'items' => $items,
			'total' => round( $total, 4 ),
		) : null;
	}

	/**
	 * The variation attributes of a cart item, in the format add_to_cart() expects.
	 *
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	private static function clean_variation( array $cart_item ) {
		$variation = array();
		if ( empty( $cart_item['variation'] ) || ! is_array( $cart_item['variation'] ) ) {
			return $variation;
		}

		foreach ( $cart_item['variation'] as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/^attribute_[a-z0-9_-]+$/i', $key ) && is_scalar( $value ) ) {
				$variation[ $key ] = sanitize_title( (string) $value );
			}
		}

		return $variation;
	}

	/* ------------------------------------------------------------------ *
	 * Logged-in shoppers
	 * ------------------------------------------------------------------ */

	/**
	 * Captures the cart of logged-in shoppers who open the cart or checkout page.
	 */
	public function capture_on_page() {
		if ( is_admin() || ! is_user_logged_in() || ! $this->active() || ! self::cart_ready() ) {
			return;
		}
		if ( ! ( function_exists( 'is_cart' ) && is_cart() ) && ! ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			return;
		}

		$this->capture( array(), 'logged-in shopper opened the cart or checkout page' );
	}

	/**
	 * Remembers that a logged-in shopper just added something to their cart.
	 */
	public function queue_for_shutdown() {
		if ( is_user_logged_in() && $this->active() ) {
			$this->queued = true;
		}
	}

	/**
	 * Captures once after an "add to cart" request, when the cart is final.
	 */
	public function flush_queue() {
		if ( $this->queued ) {
			$this->queued = false;
			$this->capture( array(), 'logged-in shopper added a product to the cart' );
		}
	}
}
