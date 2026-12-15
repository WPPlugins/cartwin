<?php
/**
 * Base class of the three follow-up channels: email, SMS and WhatsApp.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

abstract class CartWin_Channel {

	/**
	 * Channel id: email, sms or whatsapp.
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * Channel name shown in the admin.
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * Whether the store switched this channel on.
	 *
	 * @return bool
	 */
	abstract public function is_enabled();

	/**
	 * Whether the cart carries what this channel needs to reach the customer.
	 *
	 * @param array $cart Cart.
	 * @return bool
	 */
	abstract public function can_reach( array $cart );

	/**
	 * What is missing before the channel can send anything.
	 *
	 * @return array Problems, empty when the channel is ready.
	 */
	public function validate_settings() {
		return array();
	}

	/**
	 * Checks a template before it is saved.
	 *
	 * @param array $template Template as submitted.
	 * @return array Problems, empty when the template can be saved.
	 */
	public function validate_template( array $template ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the base class accepts every template; the channels that have rules of their own read $template.
		return array();
	}

	/**
	 * Picks the channel-specific fields out of the submitted editor form.
	 *
	 * @param array $input Raw POST data.
	 * @return array Template meta.
	 */
	public function sanitize_meta( array $input ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- a channel without fields of its own returns nothing; the others read $input.
		return array();
	}

	/**
	 * Sends the template with sample data to the store owner.
	 *
	 * @param array  $template Template.
	 * @param string $to       Email address or phone number.
	 * @return true|WP_Error
	 */
	abstract public function send_test( array $template, $to );

	/**
	 * Renders the title line of a template (the email subject).
	 *
	 * @param string $text    Template text.
	 * @param array  $cart    Cart.
	 * @param array  $context Render context.
	 * @return string
	 */
	abstract public function render_title( $text, array $cart, array $context );

	/**
	 * Renders the body of a template.
	 *
	 * SMS and WhatsApp get plain text, so the product table becomes a list of names.
	 *
	 * @param string $text    Template text.
	 * @param array  $cart    Cart.
	 * @param array  $context Render context.
	 * @return string
	 */
	public function render_body( $text, array $cart, array $context ) {
		return CartWin_Merge_Tags::render( $text, $cart, $context );
	}

	/**
	 * Sends one message.
	 *
	 * @param array $cart     Cart.
	 * @param array $template Template.
	 * @param array $message  Message row (contains the tracking token).
	 * @param array $context  Render context (coupon_code, coupon_expiry).
	 * @return true|string|WP_Error True, a gateway message id, or an error.
	 */
	abstract public function send( array $cart, array $template, array $message, array $context );

	/**
	 * Whether the message body asks for a coupon.
	 *
	 * @param array $template Template.
	 * @return bool
	 */
	public function wants_coupon( array $template ) {
		return (bool) preg_match( '/\{\{(#if\s+)?cart\.coupon_(code|expiry)/', (string) $template['body'] . "\n" . ( $template['subject'] ?? '' ) );
	}

	/**
	 * Returns a channel by id.
	 *
	 * @param string $id Channel id.
	 * @return CartWin_Channel|null
	 */
	final public static function get( $id ) {
		switch ( $id ) {
			case 'email':
				return CartWin_Channel_Email::instance();
			case 'sms':
				return CartWin_Channel_Sms::instance();
			case 'whatsapp':
				return CartWin_Channel_Whatsapp::instance();
		}

		return null;
	}

	/**
	 * All channels.
	 *
	 * @return array
	 */
	final public static function all() {
		return array( self::get( 'email' ), self::get( 'sms' ), self::get( 'whatsapp' ) );
	}
}
