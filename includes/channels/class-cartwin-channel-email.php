<?php
/**
 * Email follow-ups.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Channel_Email extends CartWin_Channel {

	const ID = 'email';

	/**
	 * @var CartWin_Channel_Email|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Channel_Email
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
	}

	public function get_id() {
		return self::ID;
	}

	public function get_label() {
		return __( 'Email', 'cartwin' );
	}

	public function is_enabled() {
		return true;
	}

	public function can_reach( array $cart ) {
		return is_email( (string) $cart['email'] );
	}

	/**
	 * The settings of this template only: coupon, layout, admin copy and the product table.
	 *
	 * @param array $input Raw POST data.
	 * @return array Template meta.
	 */
	public function sanitize_meta( array $input ) {
		$text = function ( $key, $allowed, $fallback = '' ) use ( $input ) {
			$value = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : '';

			return in_array( $value, $allowed, true ) ? $value : $fallback;
		};
		$flag = function ( $key ) use ( $input ) {
			return empty( $input[ $key ] ) ? 0 : 1;
		};
		$copy = $text( 'admin_copy', array( 'none', 'bcc', 'cc' ) );

		$columns = array();
		$posted  = isset( $input['table_columns'] ) ? $input['table_columns'] : '';
		if ( is_array( $posted ) ) {
			$columns = array_values( array_intersect( array( 'image', 'name', 'quantity', 'price', 'subtotal' ), array_map( 'trim', array_map( 'strtolower', array_map( 'strval', $posted ) ) ) ) );
		} elseif ( is_string( $posted ) && '' !== trim( $posted ) ) {
			$columns = array_values( array_intersect( array( 'image', 'name', 'quantity', 'price', 'subtotal' ), array_map( 'trim', explode( ',', strtolower( $posted ) ) ) ) );
		}

		return array(
			// Coupon settings of this template; empty values mean "as the store settings say".
			'coupon_override'      => $flag( 'coupon_override' ),
			'coupon_type'          => $text( 'coupon_type', array( 'percent', 'fixed_cart' ), 'percent' ),
			'coupon_amount'        => isset( $input['coupon_amount'] ) && is_scalar( $input['coupon_amount'] ) ? max( 0, round( (float) $input['coupon_amount'], 4 ) ) : 10,
			'coupon_expiry'        => isset( $input['coupon_expiry'] ) && is_scalar( $input['coupon_expiry'] ) ? max( 0, (int) $input['coupon_expiry'] ) : 0,
			'coupon_expiry_unit'   => $text( 'coupon_expiry_unit', array( 'hour', 'day', 'week' ), 'day' ),
			'coupon_free_shipping' => $flag( 'coupon_free_shipping' ),
			'coupon_individual'    => $flag( 'coupon_individual' ),

			// Layout: '' follows the store setting.
			'email_style'          => $text( 'email_style', array( 'cartwin', 'woo', 'plain' ) ),

			// A copy to the store owner, for this template only.
			'admin_copy'           => $copy,
			'admin_copy_address'   => isset( $input['admin_copy_address'] ) && is_string( $input['admin_copy_address'] ) && is_email( sanitize_email( $input['admin_copy_address'] ) ) ? sanitize_email( $input['admin_copy_address'] ) : '',

			// The product table: which columns, how large the pictures, with or without tax.
			'table_columns'        => implode( ',', $columns ),
			'table_image_size'     => $text( 'table_image_size', array( 'thumbnail', 'medium', 'large' ) ),
			'table_tax'            => $text( 'table_tax', array( 'incl', 'excl' ) ),
		);
	}

	/**
	 * A one-line plain-text subject.
	 *
	 * The merge tags return HTML-escaped text. It is decoded first and stripped
	 * of tags second, in that order: stripping first would let the decoding put
	 * tags back. Control characters go last, so nobody can smuggle extra mail
	 * headers in through a merge tag.
	 *
	 * @param string $text    Subject template.
	 * @param array  $cart    Cart.
	 * @param array  $context Render context.
	 * @return string
	 */
	public function render_title( $text, array $cart, array $context ) {
		$title = html_entity_decode( CartWin_Merge_Tags::render( $text, $cart, $context ), ENT_QUOTES, 'UTF-8' );
		$title = wp_strip_all_tags( $title );
		$title = trim( preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $title ) );

		return substr( $title, 0, 249 );
	}

	/**
	 * {@inheritdoc}
	 */
	public function send( array $cart, array $template, array $message, array $context ) {
		/**
		 * Filters whether one follow-up email is sent.
		 *
		 * Returning false is useful on staging sites.
		 *
		 * @param bool  $send     Whether to send.
		 * @param array $cart     Cart.
		 * @param array $template Template.
		 * @param array $message  Message.
		 */
		if ( ! apply_filters( 'cartwin_send_email', true, $cart, $template, $message ) ) {
			return new WP_Error( 'blocked', __( 'Sending is switched off by a filter.', 'cartwin' ) );
		}

		$subject = $this->render_title( (string) $template['subject'], $cart, $context );
		$html    = $this->build( $cart, $template, $message, $context );
		$sent    = wp_mail( (string) $cart['email'], $subject, $html, $this->headers( $cart, $message, $template ) );
		if ( true !== $sent ) {
			$error = $this->mail_error( $sent );
			CartWin_Logger::error( 'send', 'wp_mail refused the reminder: ' . $error->get_error_message(), array( 'cart' => (int) $cart['id'], 'to' => (string) $cart['email'], 'subject' => $subject ) );

			return $error;
		}

		return true;
	}

	/**
	 * Turns what wp_mail returned into true or a WP_Error that names the reason.
	 *
	 * WordPress hands back a WP_Error when the mailer throws (a refused SMTP connection,
	 * for example). An object like that is truthy, so it must never be read as "sent".
	 *
	 * @param bool|WP_Error $sent What wp_mail returned.
	 * @return true|WP_Error
	 */
	private function mail_error( $sent ) {
		if ( is_wp_error( $sent ) ) {
			return new WP_Error( 'mail_failed', $sent->get_error_message() );
		}

		return new WP_Error( 'mail_failed', __( 'The mail system did not accept the message.', 'cartwin' ) );
	}

	/**
	 * Builds the complete HTML email.
	 *
	 * @param array $cart     Cart.
	 * @param array $template Template.
	 * @param array $message  Message.
	 * @param array $context  Render context.
	 * @return string
	 */
	public function build( array $cart, array $template, array $message, array $context ) {
		$meta   = isset( $template['meta'] ) && is_array( $template['meta'] ) ? $template['meta'] : array();
		$body   = $this->render_body(
			(string) $template['body'],
			$cart,
			array_merge(
				$context,
				array(
					'table' => array(
						'columns'    => isset( $meta['table_columns'] ) ? (string) $meta['table_columns'] : '',
						'image_size' => isset( $meta['table_image_size'] ) ? (string) $meta['table_image_size'] : '',
						'tax'        => isset( $meta['table_tax'] ) ? (string) $meta['table_tax'] : '',
					),
				)
			)
		);
		$token  = isset( $message['track_token'] ) ? (string) $message['track_token'] : '';
		$track  = '' !== $token; // Previews and test emails pass no token.

		if ( $track && CartWin_Settings::get( 'click_tracking' ) ) {
			$body = $this->track_links( $body, $token );
		}

		// The template can choose its own layout; without a choice, the store setting decides.
		$style = isset( $meta['email_style'] ) && '' !== $meta['email_style'] ? $meta['email_style'] : ( CartWin_Settings::get( 'use_woo_style' ) ? 'woo' : 'cartwin' );
		if ( 'woo' === $style ) {
			$html = $this->wrap( $body, $this->heading( $template, $cart, $context ) );
		} elseif ( 'plain' === $style ) {
			$html = '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"/></head>'
				. '<body style="margin:0;padding:0;background:#f6f6f6;"><div style="max-width:600px;margin:0 auto;padding:24px;background:#ffffff;color:#3d3d3d;font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;">'
				. $body . '</div></body></html>';
		} else {
			$html = $this->layout_cartwin( $body, $cart );
		}

		if ( $track && ! empty( $cart['token'] ) ) {
			// Lets the unsubscribe endpoint record which email the customer opted out of. Runs on
			// the finished mail, so the layout's own unsubscribe link carries the marker too.
			$html = str_replace( CartWin_Links::unsubscribe_url( (string) $cart['token'] ), CartWin_Links::unsubscribe_url( (string) $cart['token'] ) . '&amp;m=' . $token, $html );
		}

		if ( $track && CartWin_Settings::get( 'open_tracking' ) ) {
			$pixel = '<img src="' . esc_url( CartWin_Links::open_url( $token ) ) . '" width="1" height="1" alt="" style="display:none;border:0;width:1px;height:1px;" />';
			if ( false !== stripos( $html, '</body>' ) ) {
				$html = preg_replace( '/<\/body>/i', $pixel . '</body>', $html, 1 );
			} else {
				$html .= $pixel;
			}
		}

		return $html;
	}

	/**
	 * Wraps a store notice (weekly summary, recovery alert) in the store's email style.
	 *
	 * @param string $body    Plain HTML body.
	 * @param string $heading Optional heading above the body.
	 * @return string
	 */
	public function wrap_for_notice( $body, $heading = '' ) {
		if ( ! CartWin_Settings::get( 'use_woo_style' ) ) {
			return $this->layout_cartwin( $body, null, false );
		}

		return $this->wrap( $body, '' !== $heading ? $heading : get_bloginfo( 'name' ) );
	}

	/**
	 * The CartWin layout: a centered white card on a light page, the store's name on top, and a
	 * footer with the reason for the mail and a prominent unsubscribe link.
	 *
	 * @param string    $body        Rendered body.
	 * @param array|null $cart       Cart, or null for notices that are not about one cart.
	 * @param bool      $unsubscribe Whether the footer carries the unsubscribe link.
	 * @return string
	 */
	private function layout_cartwin( $body, $cart = null, $unsubscribe = true ) {
		$site  = wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
		$url   = esc_url( (string) home_url( '/' ) );
		$stop  = '';
		$label = esc_html__( 'Unsubscribe from these reminders', 'cartwin' );
		if ( $unsubscribe && $cart && ! empty( $cart['token'] ) ) {
			$stop = '<a href="' . esc_url( CartWin_Links::unsubscribe_url( (string) $cart['token'] ) ) . '" style="color:#f06434;text-decoration:underline;font-weight:bold;">' . $label . '</a>';
		} elseif ( $unsubscribe && $cart ) {
			$stop = '<a href="' . esc_url( home_url( '/' ) ) . '" style="color:#f06434;text-decoration:underline;font-weight:bold;">' . $label . '</a>';
		}

		$footer  = '<div style="padding:18px 40px 26px;text-align:center;font-size:12px;line-height:1.7;color:#8a8f98;">';
		$footer .= esc_html( $site ) . ' &middot; ' . $url . '<br>';
		$footer .= sprintf(
			/* translators: %s: store name. */
			esc_html__( 'You received this email because you started a checkout at %s.', 'cartwin' ),
			esc_html( $site )
		);
		if ( $stop ) {
			$footer .= '<br>' . $stop;
		}
		$footer .= '</div>';

		return '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width,initial-scale=1"/></head>'
			. '<body style="margin:0;padding:0;background:#f4f5f7;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;"><tr><td align="center" style="padding:28px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:10px;font-family:Helvetica,Arial,sans-serif;">'
			. '<tr><td style="padding:34px 40px 0;text-align:center;"><span style="font-size:30px;font-weight:bold;color:#f06434;letter-spacing:0.8px;">' . esc_html( $site ) . '</span></td></tr>'
			. '<tr><td style="padding:22px 40px 6px;font-size:16px;line-height:1.6;color:#333333;">' . $body . '</td></tr>'
			. '<tr><td>' . $footer . '</td></tr>'
			. '</table>'
			. '</td></tr></table>'
			. '</body></html>';
	}

	/**
	 * Wraps a body in the store's WooCommerce email header and footer.
	 *
	 * The header and footer actions get our own email object, the same way
	 * WooCommerce's own emails call them, so email designer plugins find what
	 * they expect.
	 *
	 * @param string $body    Rendered body.
	 * @param string $heading Heading above the body.
	 * @return string
	 */
	private function wrap( $body, $heading ) {
		WC()->mailer();
		$email = CartWin_WC_Email::instance();

		ob_start();
		do_action( 'woocommerce_email_header', $heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook: the follow-up is wrapped the way WooCommerce wraps its mails.
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template is authored by a store manager.
		do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook, see above.
		$html = (string) ob_get_clean();

		return (string) $email->style_inline( $html );
	}

	/**
	 * The heading shown above the email body.
	 *
	 * @param array $template Template.
	 * @param array $cart     Cart.
	 * @param array $context  Render context.
	 * @return string
	 */
	private function heading( array $template, array $cart, array $context ) {
		$heading = isset( $template['meta']['heading'] ) ? (string) $template['meta']['heading'] : '';
		if ( '' === trim( $heading ) ) {
			$heading = (string) $template['subject'];
		}

		return $this->render_title( $heading, $cart, $context );
	}

	/**
	 * Points the links in an email at the click-tracking endpoint.
	 *
	 * The unsubscribe link is left alone so unsubscribing never depends on tracking.
	 *
	 * @param string $html  Email body.
	 * @param string $token Tracking token.
	 * @return string
	 */
	private function track_links( $html, $token ) {
		return preg_replace_callback(
			'/<a\b[^>]*\bhref=(["\'])(.*?)\1/is',
			function ( $matches ) use ( $token ) {
				$url   = html_entity_decode( $matches[2], ENT_QUOTES, 'UTF-8' );
				$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
				if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || false !== strpos( $url, CartWin_Links::UNSUBSCRIBE . '=' ) ) {
					return $matches[0];
				}

				return str_replace( $matches[2], esc_url( CartWin_Links::click_url( $token, $url ) ), $matches[0] );
			},
			$html
		);
	}

	/**
	 * Mail headers.
	 *
	 * @param array $cart     Cart.
	 * @param array $message  Message.
	 * @param array $template Template, whose own admin-copy setting wins.
	 * @return array
	 */
	private function headers( array $cart, array $message, array $template = array() ) {
		$meta = isset( $template['meta'] ) && is_array( $template['meta'] ) ? $template['meta'] : array();
		$from_name = $this->clean_name( (string) CartWin_Settings::get( 'from_name' ) );
		$from      = CartWin_Settings::get( 'from_email' );
		$reply_to  = CartWin_Settings::get( 'reply_to' );

		$headers   = array( 'Content-Type: text/html; charset=UTF-8' );

		// A "From" address is only set when the store owner entered one. Left empty, the
		// mail system decides (WordPress, or an SMTP plugin with its own sender).
		if ( is_email( $from ) ) {
			$headers[] = 'From: "' . $from_name . '" <' . $from . '>';
		}

		// Always set, also when it equals "From": mail systems and SMTP plugins often rewrite
		// the sender, and a customer's reply must still reach the address chosen here.
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: <' . $reply_to . '>';
		}

		$copy = isset( $meta['admin_copy'] ) && '' !== $meta['admin_copy'] ? $meta['admin_copy'] : CartWin_Settings::get( 'admin_copy' );
		$copy_address = isset( $meta['admin_copy_address'] ) && '' !== $meta['admin_copy_address'] ? $meta['admin_copy_address'] : CartWin_Settings::get( 'admin_copy_address' );
		if ( in_array( $copy, array( 'bcc', 'cc' ), true ) && is_email( $copy_address ) ) {
			$headers[] = ( 'bcc' === $copy ? 'Bcc' : 'Cc' ) . ': <' . $copy_address . '>';
		}

		if ( ! empty( $message['track_token'] ) && ! empty( $cart['token'] ) ) {
			$headers[] = 'List-Unsubscribe: <' . CartWin_Links::unsubscribe_url( $cart['token'] ) . '>';
			$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}

		return apply_filters( 'cartwin_email_headers', $headers, $cart, $message );
	}

	/**
	 * A name that is safe inside a mail header.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private function clean_name( $name ) {
		$name = str_replace( array( '"', '\\', '<', '>', "\r", "\n" ), '', sanitize_text_field( $name ) );

		return '' !== $name ? $name : get_bloginfo( 'name' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function validate_template( array $template ) {
		$problems = array();
		if ( '' === trim( (string) $template['subject'] ) ) {
			$problems[] = __( 'Give the email a subject.', 'cartwin' );
		}
		if ( '' === trim( wp_strip_all_tags( (string) $template['body'] ) ) ) {
			$problems[] = __( 'Give the email a body.', 'cartwin' );
		}

		return $problems;
	}

	/**
	 * Sends a template with sample data, for the editor's "Send test" button.
	 *
	 * @param array  $template Template.
	 * @param string $to       Recipient.
	 * @return true|WP_Error
	 */
	public function send_test( array $template, $to ) {
		$to = sanitize_email( $to );
		if ( ! is_email( $to ) ) {
			return new WP_Error( 'no_recipient', __( 'Enter an email address to send the test to.', 'cartwin' ) );
		}

		$cart    = CartWin_Merge_Tags::sample_cart();
		$context = $this->test_context();

		if ( ! apply_filters( 'cartwin_send_email', true, $cart, $template, array() ) ) {
			return new WP_Error( 'blocked', __( 'Sending is switched off by a filter.', 'cartwin' ) );
		}

		$sent = wp_mail( $to, $this->render_title( $template['subject'], $cart, $context ), $this->build( $cart, $template, array(), $context ), $this->headers( $cart, array(), $template ) );

		return true === $sent ? true : $this->mail_error( $sent );
	}

	/**
	 * The template rendered with sample data, for the editor preview.
	 *
	 * @param array $template Template.
	 * @return string HTML email.
	 */
	public function preview( array $template ) {
		return $this->build( CartWin_Merge_Tags::sample_cart(), $template, array(), $this->test_context() );
	}

	/**
	 * Sample coupon details for previews and test emails.
	 *
	 * @return array
	 */
	private function test_context() {
		$mode = CartWin_Settings::get( 'coupon_mode' );

		return array(
			'coupon_code'   => 'none' === $mode ? '' : ( 'custom' === $mode ? (string) CartWin_Settings::get( 'coupon_custom_code' ) : 'SAMPLE-CODE' ),
			'coupon_expiry' => 'none' === $mode ? '' : cartwin_shift( cartwin_now(), 7 * DAY_IN_SECONDS ),
		);
	}

	/**
	 * Sends the out-of-stock notice instead of the scheduled email.
	 *
	 * @param array $cart    Cart.
	 * @param array $message The scheduled message that found the cart out of stock.
	 * @return true|WP_Error
	 */
	public function send_out_of_stock( array $cart, array $message ) {
		$template = array(
			'subject' => (string) CartWin_Settings::get( 'oos_subject' ),
			'body'    => (string) CartWin_Settings::get( 'oos_body' ),
			'meta'    => array( 'heading' => __( 'An update about your cart', 'cartwin' ) ),
		);
		$context  = array();

		if ( self::wants_coupon( $template ) ) {
			$code                 = CartWin_Coupon::code_for_cart( $cart );
			$context['coupon_code'] = $code;
			$context['coupon_expiry'] = $code ? CartWin_Coupon::expiry( $code ) : '';
		}

		if ( ! apply_filters( 'cartwin_send_email', true, $cart, $template, $message ) ) {
			return new WP_Error( 'blocked', __( 'Sending is switched off by a filter.', 'cartwin' ) );
		}

		$sent = wp_mail(
			(string) $cart['email'],
			$this->render_title( $template['subject'], $cart, $context ),
			$this->build( $cart, $template, $message, $context ),
			$this->headers( $cart, $message, $template )
		);

		return true === $sent ? true : $this->mail_error( $sent );
	}

	/**
	 * Tells the store owner that a cart was recovered.
	 *
	 * @param array    $cart  Cart.
	 * @param WC_Order $order Order that recovered it.
	 * @return bool
	 */
	public function notify_recovered( array $cart, $order ) {
		$to = CartWin_Settings::get( 'notify_address' );
		if ( ! is_email( $to ) ) {
			return false;
		}

		$name   = trim( $cart['first_name'] . ' ' . $cart['last_name'] );
		$number = $order ? $order->get_order_number() : $cart['recovered_order_id'];
		$total  = cartwin_price( $cart['recovered_total'], $order ? $order->get_currency() : $cart['currency'] );

		$rows = '';
		foreach ( $cart['items'] as $item ) {
			$rows .= '<li>' . esc_html( cartwin_clean_name( isset( $item['name'] ) ? $item['name'] : '' ) ) . ( isset( $item['quantity'] ) ? ' &times; ' . (int) $item['quantity'] : '' ) . '</li>';
		}

		$subject = sprintf( /* translators: %s: order number */ __( 'Abandoned cart recovered – order %s', 'cartwin' ), $number );
		$body    = '<p>' . sprintf(
			/* translators: 1: customer name, 2: amount */
			esc_html__( 'Good news: %1$s came back and placed a %2$s order.', 'cartwin' ),
			'' !== $name ? esc_html( $name ) : esc_html( (string) $cart['email'] ),
			esc_html( $total )
		) . '</p>'
			. ( $rows ? '<ul>' . $rows . '</ul>' : '' )
			. ( $order ? '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'View the order', 'cartwin' ) . '</a></p>' : '' );

		return wp_mail( $to, $subject, $this->wrap_for_notice( $body ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
