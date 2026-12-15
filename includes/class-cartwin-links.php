<?php
/**
 * Public links: restoring a cart, unsubscribing, and the open/click tracking endpoints.
 *
 * Every handler here is reachable by anyone on the internet, so each one
 * validates its input and reveals nothing about other carts.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Links {

	const RESTORE     = 'cartwin_restore';
	const UNSUBSCRIBE = 'cartwin_unsubscribe';
	const OPEN        = 'cartwin_open';
	const CLICK       = 'cartwin_click';
	const SMS_EVENT   = 'cartwin_sms_event';

	/**
	 * Restore links sent by the CartFlows cart recovery plugin.
	 */
	const LEGACY_RESTORE = 'wcf_ac_token';

	const COOKIE   = 'cartwin_cart';
	const NO_TRACK = 'cartwin_no_track';

	/**
	 * Address fields that are saved with a cart and restored on checkout.
	 *
	 * @var array
	 */
	private static $address_fields = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );

	/**
	 * @var CartWin_Links|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Links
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
	 * Wires the handlers.
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'route' ), 1 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'checkout_value' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ *
	 * URLs and cookies
	 * ------------------------------------------------------------------ */

	/**
	 * Link that restores a cart.
	 *
	 * @param string $token Cart token.
	 * @return string
	 */
	public static function restore_url( $token ) {
		return $token ? add_query_arg( self::RESTORE, $token, home_url( '/' ) ) : home_url( '/' );
	}

	/**
	 * Link that opts a cart out.
	 *
	 * @param string $token Cart token.
	 * @return string
	 */
	public static function unsubscribe_url( $token ) {
		return $token ? add_query_arg( self::UNSUBSCRIBE, $token, home_url( '/' ) ) : home_url( '/' );
	}

	/**
	 * Invisible image that records an open.
	 *
	 * @param string $token Tracking token of the message.
	 * @return string
	 */
	public static function open_url( $token ) {
		return add_query_arg( self::OPEN, $token, home_url( '/' ) );
	}

	/**
	 * Redirect link that records a click. The target is signed so the
	 * endpoint can only redirect to links that appeared in our own email.
	 *
	 * @param string $token  Tracking token of the message.
	 * @param string $target Original link.
	 * @return string
	 */
	public static function click_url( $token, $target ) {
		return add_query_arg(
			array(
				self::CLICK => $token,
				'r'         => self::pack( $target ),
				'h'         => self::sign( $target, $token ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Signs a redirect target.
	 *
	 * @param string $target Link.
	 * @param string $token  Tracking token.
	 * @return string
	 */
	private static function sign( $target, $token ) {
		return hash_hmac( 'sha256', $target, wp_salt( 'auth' ) . $token );
	}

	/**
	 * URL-safe base64.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function pack( $text ) {
		return rtrim( strtr( base64_encode( (string) $text ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- packs the target of a tracked link into a URL parameter; it is a URL, not code.
	}

	/**
	 * Reverses pack().
	 *
	 * @param string $text Packed text.
	 * @return string Empty when the input is not valid.
	 */
	private static function unpack( $text ) {
		$text = (string) $text;
		if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $text ) ) {
			return '';
		}
		$decoded = base64_decode( strtr( $text, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $text ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reverses pack().

		return false === $decoded ? '' : $decoded;
	}

	/**
	 * Remembers which cart belongs to the current visitor.
	 *
	 * @param string $token Cart token.
	 */
	public static function set_cookie( $token ) {
		if ( headers_sent() || ! preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$token,
			array(
				'expires'  => time() + 30 * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::COOKIE ] = $token;
	}

	/**
	 * The cart token remembered for the current visitor.
	 *
	 * @return string Empty when there is none.
	 */
	public static function current_token() {
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return '';
		}
		$token = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );

		return preg_match( '/^[a-f0-9]{32}$/', $token ) ? $token : '';
	}

	/* ------------------------------------------------------------------ *
	 * Request routing
	 * ------------------------------------------------------------------ */

	/**
	 * Dispatches the plugin's public links. Runs before any output.
	 *
	 * These links travel in emails and text messages, so they are opened by people who are
	 * not logged in and carry no nonce. What authorises one of them is a secret that only its
	 * recipient holds:
	 *
	 *  - restore and unsubscribe carry the cart's token, open and click the message's: a random
	 *    32-character value made for that cart or message, which appears nowhere but in its links.
	 *  - click also names the target of the redirect, and that target is only followed when its
	 *    signature matches (an HMAC with the site's salt and the token; see sign() and track_click()).
	 *  - the restore link of the CartFlows plugin (wcf_ac_token) names a cart by a session id,
	 *    which is not a secret. Such a link is only followed when it carries its signature, an
	 *    HMAC of the link's content with the site's auth salt (see legacy_session_id()).
	 *
	 * A request parameter on its own never opens a cart.
	 */
	public function route() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- links from emails and text messages, opened by people who are not logged in: they carry no nonce. Each one is authorised by the secret token or the signature it carries (see above), and a value that matches neither is ignored.
		if ( isset( $_REQUEST[ self::RESTORE ] ) ) {
			$this->restore();
		}
		if ( isset( $_REQUEST[ self::LEGACY_RESTORE ] ) ) {
			$this->restore( true );
		}
		if ( isset( $_REQUEST[ self::UNSUBSCRIBE ] ) ) {
			$this->unsubscribe();
		}
		if ( isset( $_REQUEST[ self::OPEN ] ) ) {
			$this->track_open();
		}
		if ( isset( $_REQUEST[ self::CLICK ] ) ) {
			$this->track_click();
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_REQUEST[ self::SMS_EVENT ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a webhook of the SMS provider, verified by its own request signature in handle_inbound().
			CartWin_Channel_Sms::instance()->handle_inbound();
		}
	}

	/**
	 * A request parameter, cleaned.
	 *
	 * Only the handlers of the public links read through here, and none of them acts on the
	 * value itself: it is looked up as a secret token, or read as a signed link whose
	 * signature is checked before anything is done (see route()).
	 *
	 * @param string $key Parameter name.
	 * @return string
	 */
	private static function param( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a value of a public link (no nonce by nature); it is only matched against a secret token or verified as a signature, see above.
		if ( ! isset( $_REQUEST[ $key ] ) || ! is_string( $_REQUEST[ $key ] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
	}

	/**
	 * Whether WooCommerce can carry a cart in this request.
	 *
	 * @return bool
	 */
	private static function cart_ready() {
		return function_exists( 'WC' ) && WC()->cart && WC()->session;
	}

	/* ------------------------------------------------------------------ *
	 * Restore cart
	 * ------------------------------------------------------------------ */

	/**
	 * Restores a cart and sends the visitor to the checkout.
	 *
	 * @param bool $legacy Whether the link is an old CartFlows link.
	 */
	private function restore( $legacy = false ) {
		nocache_headers();

		$data = CartWin_Data::instance();
		// Without the tables there is no cart to restore: the link ends in the same place as one that matches nothing.
		$cart = ! CartWin_Install::ready()
			? false
			: ( $legacy
				? $data->get_cart_by_legacy_id( $this->legacy_session_id( self::param( self::LEGACY_RESTORE ) ) )
				: $data->get_cart_by_token( self::param( self::RESTORE ) ) );

		$checkout = wc_get_checkout_url();

		if ( ! $cart || empty( $cart['items'] ) || ! self::cart_ready() ) {
			CartWin_Logger::debug( 'links', 'Restore link did not match a usable cart', array( 'legacy' => '' !== (string) self::param( self::LEGACY_RESTORE ) ? 'yes' : 'no' ) );
			wc_add_notice( __( 'We could not restore a saved cart from this link, but your cart is ready for new items.', 'cartwin' ), 'notice' );
			wp_safe_redirect( $checkout );
			exit;
		}

		$added       = 0;
		$unavailable = 0;

		foreach ( $cart['items'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['product_id'] ) ) {
				$unavailable++;
				continue;
			}
			$product_id   = (int) $item['product_id'];
			$variation_id = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;
			$quantity     = max( 1, isset( $item['quantity'] ) ? (int) $item['quantity'] : 1 );
			$product      = wc_get_product( $variation_id ? $variation_id : $product_id );

			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				$unavailable++;
				continue;
			}

			try {
				$existing = $this->find_cart_item( $product_id, $variation_id );
				if ( $existing ) {
					$present = isset( WC()->cart->cart_contents[ $existing ]['quantity'] ) ? (int) WC()->cart->cart_contents[ $existing ]['quantity'] : 0;
					WC()->cart->set_quantity( $existing, max( $quantity, $present ) );
				} else {
					WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, self::clean_variation( $item ) );
				}
				$added++;
			} catch ( Exception $e ) {
				$unavailable++;
			}
		}

		$this->apply_coupon( (string) $cart['coupon_code'] );

		if ( $added ) {
			// The customer is back: stop the reminders, but keep the "reminded"
			// flag so a later order still counts as recovered.
			if ( in_array( $cart['status'], array( CartWin_Data::STATUS_NORMAL, CartWin_Data::STATUS_ABANDONED ), true ) ) {
				$data->restart_cart( $cart['id'] );
			}
			CartWin_Logger::info(
				'links',
				sprintf( 'Cart restored from link: %1$d item(s) added, %2$d unavailable', $added, $unavailable ),
				array( 'cart' => (int) $cart['id'], 'legacy' => '' !== (string) $cart['legacy_id'] ? 'yes' : 'no' )
			);
			$this->prefill( $cart );
			wc_add_notice( __( 'Your saved cart has been restored.', 'cartwin' ), 'success' );
		}
		if ( $unavailable && ! $added ) {
			wc_add_notice( __( 'Sorry, the items from your saved cart are no longer available.', 'cartwin' ), 'error' );
		}

		WC()->cart->calculate_totals();
		self::set_cookie( $cart['token'] );

		$target = apply_filters( 'cartwin_restore_redirect', $checkout, $cart, $added );
		wp_safe_redirect( $target ? $target : $checkout );
		exit;
	}

	/**
	 * Keeps only real variation attributes.
	 *
	 * @param array $item Stored cart item.
	 * @return array
	 */
	private static function clean_variation( array $item ) {
		$variation = array();
		if ( isset( $item['variation'] ) && is_array( $item['variation'] ) ) {
			foreach ( $item['variation'] as $key => $value ) {
				if ( is_string( $key ) && preg_match( '/^attribute_[a-z0-9_-]+$/i', $key ) && is_scalar( $value ) ) {
					$variation[ $key ] = sanitize_title( (string) $value );
				}
			}
		}

		return $variation;
	}

	/**
	 * The visitor's current cart item for a product, if any.
	 *
	 * @param int $product_id   Product id.
	 * @param int $variation_id Variation id.
	 * @return string Cart item key, or ''.
	 */
	private function find_cart_item( $product_id, $variation_id ) {
		foreach ( (array) WC()->cart->get_cart() as $key => $item ) {
			if ( (int) $item['product_id'] === $product_id && (int) $item['variation_id'] === $variation_id ) {
				return (string) $key;
			}
		}

		return '';
	}

	/**
	 * Applies the cart's coupon when it is still usable.
	 *
	 * @param string $code Coupon code.
	 */
	private function apply_coupon( $code ) {
		if ( '' === $code ) {
			return;
		}

		try {
			$coupon = new WC_Coupon( $code );
			if ( $coupon->get_id() && $coupon->is_valid() ) {
				WC()->cart->apply_coupon( $code );
			}
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- an expired or used coupon is left alone; the shopper still lands in the restored cart.
			// Expired or already used: carry on without it.
		}
	}

	/**
	 * Fills in the checkout form with the details saved with the cart.
	 *
	 * @param array $cart Cart.
	 */
	private function prefill( array $cart ) {
		$same_customer = ! is_user_logged_in() || empty( $cart['user_id'] ) || get_current_user_id() === (int) $cart['user_id'];
		if ( ! $same_customer || ! WC()->customer ) {
			return;
		}

		$billing  = isset( $cart['fields']['billing'] ) && is_array( $cart['fields']['billing'] ) ? $cart['fields']['billing'] : array();
		$shipping = isset( $cart['fields']['shipping'] ) && is_array( $cart['fields']['shipping'] ) ? $cart['fields']['shipping'] : array();
		$props    = array();

		foreach ( self::$address_fields as $field ) {
			if ( ! empty( $billing[ $field ] ) && is_scalar( $billing[ $field ] ) ) {
				$props[ 'billing_' . $field ] = sanitize_text_field( (string) $billing[ $field ] );
			}
			if ( ! empty( $shipping[ $field ] ) && is_scalar( $shipping[ $field ] ) ) {
				$props[ 'shipping_' . $field ] = sanitize_text_field( (string) $shipping[ $field ] );
			}
		}

		$email = sanitize_email( (string) $cart['email'] );
		$phone = self::clean_phone( (string) $cart['phone'] );
		$first = sanitize_text_field( (string) $cart['first_name'] );
		$last  = sanitize_text_field( (string) $cart['last_name'] );

		if ( is_email( $email ) ) {
			$props['billing_email'] = $email;
		}
		if ( '' !== $phone ) {
			$props['billing_phone'] = $phone;
		}
		if ( '' !== $first ) {
			$props['billing_first_name'] = $first;
			if ( empty( $props['shipping_first_name'] ) ) {
				$props['shipping_first_name'] = $first;
			}
		}
		if ( '' !== $last ) {
			$props['billing_last_name'] = $last;
			if ( empty( $props['shipping_last_name'] ) ) {
				$props['shipping_last_name'] = $last;
			}
		}

		WC()->customer->set_props( $props );

		if ( ! is_user_logged_in() ) {
			$guest = array( 'billing_email' => is_email( $email ) ? $email : '' );
			foreach ( $props as $key => $value ) {
				$guest[ $key ] = $value;
			}
			WC()->session->set( 'cartwin_prefill', $guest );
		}

		WC()->customer->save();
	}

	/**
	 * Keeps digits, a leading plus and common separators only.
	 *
	 * @param string $phone Raw phone number.
	 * @return string
	 */
	private static function clean_phone( $phone ) {
		$phone = preg_replace( '/[^0-9+().\-\s]/', '', (string) $phone );

		return '' === $phone || '' === preg_replace( '/\D/', '', $phone ) ? '' : substr( trim( $phone ), 0, 32 );
	}

	/**
	 * Fills the classic checkout form for guests from the restored cart.
	 *
	 * @param mixed $value Current value.
	 * @param string $input Field id.
	 * @return mixed
	 */
	public function checkout_value( $value, $input ) {
		if ( null !== $value || is_admin() || is_user_logged_in() || ! WC()->session || ! WC()->session->has_session() ) {
			return $value;
		}

		$prefill = WC()->session->get( 'cartwin_prefill' );

		return ( is_array( $prefill ) && isset( $prefill[ $input ] ) && is_scalar( $prefill[ $input ] ) ) ? $prefill[ $input ] : $value;
	}

	/**
	 * Extracts the session id from a restore link of the CartFlows plugin.
	 *
	 * The link carries a base64 query string that ends in a signature after a last "|": an
	 * HMAC of the query string with the site's auth salt, the format CartFlows sends.
	 *
	 * A link without that signature is not followed. A session id names a cart, it is not a
	 * secret: it is on record in the store, in the old plugin's tables, and in every place the
	 * old plugin passed it on. Following it on its own would restore any customer's cart to
	 * whoever holds the id, and fill in the checkout with what that customer typed there.
	 *
	 * @param string $token Raw token.
	 * @return string Session id, or '' when the signature is missing or does not match, or the id is malformed.
	 */
	private function legacy_session_id( $token ) {
		// A "+" that lost its URL encoding arrives as a space; restore it before decoding.
		$decoded = base64_decode( str_replace( ' ', '+', rawurldecode( $token ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a restore link of the old plugin carries a base64 query string.
		if ( false === $decoded || '' === $decoded ) {
			return '';
		}

		$pipe = strrpos( $decoded, '|' );
		if ( false === $pipe ) {
			return ''; // Not signed.
		}
		$payload   = substr( $decoded, 0, $pipe );
		$signature = substr( $decoded, $pipe + 1 );
		if ( ! hash_equals( hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) ), $signature ) ) {
			return '';
		}
		parse_str( $payload, $data );

		$id = isset( $data['wcf_session_id'] ) && is_string( $data['wcf_session_id'] ) ? $data['wcf_session_id'] : '';

		return preg_match( '/^[A-Za-z0-9_]{8,64}$/', $id ) ? $id : '';
	}

	/* ------------------------------------------------------------------ *
	 * Unsubscribe
	 * ------------------------------------------------------------------ */

	/**
	 * Opts a cart out. Accepts normal clicks and Gmail/Apple one-click POSTs.
	 */
	private function unsubscribe() {
		nocache_headers();

		$data = CartWin_Data::instance();
		$cart  = CartWin_Install::ready() ? $data->get_cart_by_token( self::param( self::UNSUBSCRIBE ) ) : null;

		if ( $cart ) {
			$data->unsubscribe_cart( $cart['id'] );
			CartWin_Logger::info( 'links', 'Customer unsubscribed', array( 'cart' => (int) $cart['id'], 'email' => (string) $cart['email'] ) );

			// Remember which email the customer opted out of: the one named in the link, or else the last one sent.
			$via     = $data->get_message_by_token( self::param( 'm' ) );
			$message = $via && (int) $via['cart_id'] === (int) $cart['id'] ? $via : $data->get_latest_sent_message( $cart['id'] );
			if ( $message && '' === $message['unsubscribed_at'] ) {
				$data->update_message( $message['id'], array( 'unsubscribed_at' => cartwin_now() ) );
			}
		}

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'OK';
			exit;
		}

		$this->message_page(
			$cart ? __( 'You are unsubscribed', 'cartwin' ) : __( 'No subscription found', 'cartwin' ),
			$cart
				? __( 'You will not receive any more reminders about your cart. Your account and orders are not affected.', 'cartwin' )
				: __( 'This unsubscribe link is not valid, so there is nothing to change. You are not receiving reminders from us.', 'cartwin' ),
			$cart ? 'success' : 'info'
		);
	}

	/**
	 * Renders a small standalone confirmation page.
	 *
	 * It does not use the theme, so no theme code runs on an unsubscribe link.
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @param string $type    success|info|error.
	 */
	private function message_page( $title, $message, $type = 'info' ) {
		$color = 'error' === $type ? '#b32d2e' : ( 'success' === $type ? '#2e7d32' : '#2271b1' );

		status_header( 'error' === $type ? 403 : 200 );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core returns escaped attributes.
		echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"/>';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1"/>';
		echo '<meta name="robots" content="noindex,nofollow"/>';
		echo '<title>' . esc_html( $title ) . ' &ndash; ' . esc_html( get_bloginfo( 'name' ) ) . '</title>';
		echo '<style>body{margin:0;padding:8vh 24px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#2c3338;background:#f6f7f7;}'
			. '.card{max-width:480px;margin:0 auto;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:32px;text-align:center;box-shadow:0 1px 1px rgba(0,0,0,.04);}'
			. '.mark{width:48px;height:48px;line-height:48px;border-radius:50%;color:#fff;font-size:24px;margin:0 auto 16px;background:' . esc_attr( $color ) . ';}'
			. 'h1{font-size:22px;margin:0 0 12px;}p{font-size:15px;line-height:1.6;color:#50575e;margin:0 0 20px;}'
			. 'a.button{display:inline-block;padding:8px 16px;background:#2271b1;border:1px solid #2271b1;border-radius:3px;color:#fff;text-decoration:none;font-size:14px;}</style></head><body>';
		echo '<div class="card"><div class="mark">' . ( 'success' === $type ? '&#10003;' : ( 'error' === $type ? '!' : 'i' ) ) . '</div>';
		echo '<h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $message ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the shop', 'cartwin' ) . '</a></p></div>';
		echo '</body></html>';
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Tracking
	 * ------------------------------------------------------------------ */

	/**
	 * Records an open and answers with a transparent 1x1 image.
	 */
	private function track_open() {
		// The pixel goes out whatever the database says; only the count needs the tables.
		$message = CartWin_Install::ready() ? CartWin_Data::instance()->get_message_by_token( self::param( self::OPEN ) ) : null;
		if ( $message && CartWin_Data::MSG_SENT === $message['status'] ) {
			CartWin_Logger::debug( 'links', 'Email opened', array( 'message' => (int) $message['id'], 'cart' => (int) $message['cart_id'] ) );
			$data = array( 'open_count' => $message['open_count'] + 1 );
			if ( '' === $message['opened_at'] ) {
				$data['opened_at'] = cartwin_now();
			}
			CartWin_Data::instance()->update_message( $message['id'], $data );
		}

		nocache_headers();
		header( 'Content-Type: image/gif' );
		header( 'X-Robots-Tag: noindex' );
		// A one-pixel transparent GIF, as a hex constant (the standard tracking pixel).
		echo hex2bin( '47494638396101000100800000000000ffffff21f90401000000002c000000000100010000020144003b' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * The best link to offer when a tracking link cannot be verified: the cart itself.
	 *
	 * Only the token is used, so the redirect never points at a URL taken from the
	 * request, and a shopper who clicks an old or rewritten link still lands on their cart.
	 *
	 * @param string $token Message tracking token.
	 * @return string Empty when the token is unknown or the cart is empty.
	 */
	private function recovery_url( $token ) {
		$data    = CartWin_Data::instance();
		$message = $data->get_message_by_token( $token );
		if ( ! $message ) {
			return '';
		}

		$cart = $data->get_cart( (int) $message['cart_id'] );
		if ( ! $cart || empty( $cart['items'] ) || empty( $cart['token'] ) ) {
			return '';
		}

		return self::restore_url( (string) $cart['token'] );
	}

	/**
	 * Records a click and redirects to the link the customer clicked.
	 */
	private function track_click() {
		$token  = self::param( self::CLICK );
		$target = self::unpack( self::param( 'r' ) );
		$scheme = strtolower( (string) wp_parse_url( $target, PHP_URL_SCHEME ) );

		if ( ! $target || ! in_array( $scheme, array( 'http', 'https' ), true ) || ! hash_equals( self::sign( $target, $token ), self::param( 'h' ) ) ) {
			CartWin_Logger::warning( 'links', 'A tracked link was refused: the signature does not match the link', array( 'scheme' => $scheme, 'target_length' => strlen( $target ) ) );

			// The link may have been signed by an older release, or rewritten on its way by a
			// mail scanner. The token still says which cart it belongs to, so the shopper is
			// sent to that cart instead of a dead end: the sale is not lost over a click.
			$recovery = $this->recovery_url( $token );
			if ( '' !== $recovery ) {
				nocache_headers();
				wp_safe_redirect( $recovery, 302 );
				exit;
			}

			$this->message_page( __( 'This link is not valid', 'cartwin' ), __( 'Please open your email again and use the link inside it.', 'cartwin' ), 'error' );
		}

		// The shopper reaches the link whatever the database says; only the count needs the tables.
		$message = CartWin_Install::ready() ? CartWin_Data::instance()->get_message_by_token( $token ) : null;
		if ( $message && CartWin_Data::MSG_SENT === $message['status'] ) {
			CartWin_Logger::debug( 'links', 'Email clicked', array( 'message' => (int) $message['id'], 'cart' => (int) $message['cart_id'] ) );
			$data = array( 'click_count' => $message['click_count'] + 1 );
			if ( '' === $message['clicked_at'] ) {
				$data['clicked_at'] = cartwin_now();
			}
			CartWin_Data::instance()->update_message( $message['id'], $data );
		}

		nocache_headers();
		wp_redirect( $target, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the target carries this cart's signature, checked above; a tracked link may also lead off-site.
		exit;
	}
}
