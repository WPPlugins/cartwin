<?php
/**
 * WhatsApp follow-ups through the Meta WhatsApp Cloud API.
 *
 * A business may only start a conversation with an approved template, so a
 * template here maps to a WhatsApp template: its name, its language and the
 * values for the template's {{1}}, {{2}}, ... placeholders.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Channel_Whatsapp extends CartWin_Channel {

	const ID      = 'whatsapp';
	const API     = 'https://graph.facebook.com/';

	/**
	 * @var CartWin_Channel_Whatsapp|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Channel_Whatsapp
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
		return __( 'WhatsApp', 'cartwin' );
	}

	public function is_enabled() {
		return (bool) CartWin_Settings::get( 'wa_enabled' );
	}

	public function can_reach( array $cart ) {
		return '' !== trim( (string) $cart['phone'] );
	}

	/**
	 * WhatsApp messages have no subject line.
	 *
	 * @param string $text    Unused.
	 * @param array  $cart    Unused.
	 * @param array  $context Unused.
	 * @return string
	 */
	public function render_title( $text, array $cart, array $context ) {
		return '';
	}

	/**
	 * {@inheritdoc}
	 */
	public function validate_settings() {
		$problems = array();
		if ( ! CartWin_Settings::get( 'wa_phone_number_id' ) ) {
			$problems[] = __( 'Add the Phone number ID from your WhatsApp business settings.', 'cartwin' );
		}
		if ( ! CartWin_Settings::get( 'wa_token' ) ) {
			$problems[] = __( 'Add a permanent access token for your WhatsApp business account.', 'cartwin' );
		}

		return $problems;
	}

	/**
	 * {@inheritdoc}
	 */
	public function send( array $cart, array $template, array $message, array $context ) {
		/**
		 * Filters whether one WhatsApp message is sent.
		 *
		 * @param bool  $send     Whether to send.
		 * @param array $cart     Cart.
		 * @param array $template Template.
		 * @param array $message  Message.
		 */
		if ( ! apply_filters( 'cartwin_send_whatsapp', true, $cart, $template, $message ) ) {
			return new WP_Error( 'blocked', __( 'Sending is switched off by a filter.', 'cartwin' ) );
		}

		$problems = $this->validate_settings();
		if ( $problems ) {
			return new WP_Error( 'not_configured', implode( ' ', $problems ) );
		}

		$to = cartwin_normalize_phone( (string) $cart['phone'], (string) CartWin_Settings::get( 'sms_default_cc' ) );
		if ( '' === $to ) {
			return new WP_Error( 'no_phone', __( 'The cart has no usable phone number.', 'cartwin' ) );
		}

		$payload = $this->payload( $cart, $template, $context, $to );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		return $this->evaluate( $this->post( $payload ) );
	}

	/**
	 * Posts a message to the Cloud API.
	 *
	 * @param array $payload Request body.
	 * @return array|WP_Error Response from wp_remote_post().
	 */
	private function post( array $payload ) {
		return wp_remote_post(
			self::API . $this->version() . '/' . rawurlencode( (string) CartWin_Settings::get( 'wa_phone_number_id' ) ) . '/messages',
			array(
				'timeout'     => 20,
				'headers'     => array(
					'Authorization' => 'Bearer ' . CartWin_Settings::get( 'wa_token' ),
					'Content-Type'  => 'application/json',
				),
				'body'        => wp_json_encode( $payload ),
				'data_format' => 'body',
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function validate_template( array $template ) {
		$meta     = isset( $template['meta'] ) && is_array( $template['meta'] ) ? $template['meta'] : array();
		$problems = array();

		if ( 'text' === ( isset( $meta['wa_mode'] ) ? $meta['wa_mode'] : '' ) ) {
			if ( '' === trim( (string) $template['body'] ) ) {
				$problems[] = __( 'Give the message some text.', 'cartwin' );
			}
		} else {
			if ( empty( $meta['wa_name'] ) ) {
				$problems[] = __( 'Enter the name of your approved WhatsApp template.', 'cartwin' );
			}
			if ( empty( $meta['wa_language'] ) ) {
				$problems[] = __( 'Enter the language code of your WhatsApp template, for example en_US.', 'cartwin' );
			}
		}

		return $problems;
	}

	/**
	 * {@inheritdoc}
	 */
	public function sanitize_meta( array $input ) {
		$text = function ( $key, $fallback = '' ) use ( $input ) {
			return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_text_field( wp_unslash( $input[ $key ] ) ) : $fallback;
		};

		return array(
			'wa_mode'      => 'text' === $text( 'wa_mode' ) ? 'text' : 'template',
			// Meta only allows lower-case letters, digits and underscores in template names.
			'wa_name'      => preg_replace( '/[^a-z0-9_]/', '_', strtolower( $text( 'wa_name' ) ) ),
			'wa_language'  => preg_replace( '/[^A-Za-z_]/', '', $text( 'wa_language', 'en_US' ) ),
			'wa_params'    => isset( $input['wa_params'] ) && is_string( $input['wa_params'] ) ? sanitize_textarea_field( wp_unslash( $input['wa_params'] ) ) : '',
			'wa_url_param' => $text( 'wa_url_param' ),
		);
	}

	/**
	 * Sends a template with sample data, for the editor's "Send test" button.
	 *
	 * @param array  $template Template.
	 * @param string $to       Phone number.
	 * @return true|string|WP_Error
	 */
	public function send_test( array $template, $to ) {
		$phone = cartwin_normalize_phone( $to, (string) CartWin_Settings::get( 'sms_default_cc' ) );
		if ( '' === $phone ) {
			return new WP_Error( 'no_recipient', __( 'Enter a phone number to send the test to.', 'cartwin' ) );
		}
		if ( $this->validate_settings() ) {
			return new WP_Error( 'not_configured', implode( ' ', $this->validate_settings() ) );
		}

		$payload = $this->payload( CartWin_Merge_Tags::sample_cart(), $template, array(), $phone );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		return $this->evaluate( $this->post( $payload ) );
	}

	/**
	 * The Graph API version, e.g. "v22.0".
	 *
	 * @return string
	 */
	private function version() {
		$version = trim( (string) CartWin_Settings::get( 'wa_version' ) );

		return '' !== $version ? ltrim( $version, '/' ) : 'v22.0';
	}

	/**
	 * Builds the request body for the Cloud API.
	 *
	 * @param array $cart     Cart.
	 * @param array $template Template (uses meta: wa_mode, wa_name, wa_language, wa_params, wa_url_param).
	 * @param array $context  Render context.
	 * @param string $to      E.164 number.
	 * @return array|WP_Error
	 */
	public function payload( array $cart, array $template, array $context, $to ) {
		$meta    = isset( $template['meta'] ) && is_array( $template['meta'] ) ? $template['meta'] : array();
		$context = array_merge( $context, array( 'plain' => true ) );
		$base    = array(
			'messaging_product' => 'whatsapp',
			'recipient_type'    => 'individual',
			'to'                => $to,
		);

		if ( 'text' === ( isset( $meta['wa_mode'] ) ? $meta['wa_mode'] : '' ) ) {
			// Free-form text: Meta only delivers it inside a 24 hour support window.
			$text = trim( wp_strip_all_tags( CartWin_Merge_Tags::render( (string) $template['body'], $cart, $context ) ) );
			if ( '' === $text ) {
				return new WP_Error( 'empty', __( 'The message has no text.', 'cartwin' ) );
			}

			return array_merge(
				$base,
				array(
					'type' => 'text',
					'text' => array( 'body' => $this->clip( $text, 4096 ) ),
				)
			);
		}

		$name     = trim( (string) ( isset( $meta['wa_name'] ) ? $meta['wa_name'] : '' ) );
		$language = trim( (string) ( isset( $meta['wa_language'] ) ? $meta['wa_language'] : '' ) );
		if ( '' === $name || '' === $language ) {
			return new WP_Error( 'not_configured', __( 'The template needs an approved WhatsApp template name and language.', 'cartwin' ) );
		}

		$parameters = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) ( isset( $meta['wa_params'] ) ? $meta['wa_params'] : '' ) ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$parameters[] = array( 'type' => 'text', 'text' => $this->clip( CartWin_Merge_Tags::render( $line, $cart, $context ), 1024 ) );
			}
		}

		$components = array();
		if ( $parameters ) {
			$components[] = array( 'type' => 'body', 'parameters' => $parameters );
		}
		$url_parameter = trim( (string) ( isset( $meta['wa_url_param'] ) ? $meta['wa_url_param'] : '' ) );
		if ( '' !== $url_parameter ) {
			$components[] = array(
				'type'       => 'button',
				'sub_type'   => 'URL',
				'index'      => '0',
				'parameters' => array( array( 'type' => 'text', 'text' => $this->clip( CartWin_Merge_Tags::render( $url_parameter, $cart, $context ), 1024 ) ) ),
			);
		}

		$whatsapp_template = array(
			'name'     => $name,
			'language' => array( 'policy' => 'deterministic', 'code' => $language ),
		);
		if ( $components ) {
			$whatsapp_template['components'] = $components;
		}

		return array_merge(
			$base,
			array(
				'type'     => 'template',
				'template' => $whatsapp_template,
			)
		);
	}

	/**
	 * Cuts a parameter to the length Meta allows.
	 *
	 * @param string $text   Text.
	 * @param int    $length Maximum length in characters.
	 * @return string
	 */
	private function clip( $text, $length ) {
		// Counts characters, not bytes, so that no multi-byte character is cut in half.
		$cut = preg_match( '/^.{0,' . (int) $length . '}/su', (string) $text, $match );

		return $cut ? $match[0] : substr( (string) $text, 0, (int) $length );
	}

	/**
	 * Turns the Cloud API response into a message id or an error.
	 *
	 * @param array|WP_Error $response Response from wp_remote_post().
	 * @return true|string|WP_Error
	 */
	private function evaluate( $response ) {
		if ( is_wp_error( $response ) ) {
			CartWin_Logger::error( 'whatsapp', 'WhatsApp could not be reached: ' . $response->get_error_message(), array( 'code' => $response->get_error_code() ) );

			return new WP_Error( 'gateway', 'WhatsApp: ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$detail = isset( $body['error']['message'] ) ? sanitize_text_field( (string) $body['error']['message'] ) : 'HTTP ' . $code;
			$detail = cartwin_redact_secrets( $detail );
			CartWin_Logger::error( 'whatsapp', 'WhatsApp rejected the message: ' . $detail );

			return new WP_Error( 'gateway', 'WhatsApp rejected the message: ' . $detail );
		}

		return isset( $body['messages'][0]['id'] ) && is_scalar( $body['messages'][0]['id'] ) ? (string) $body['messages'][0]['id'] : true;
	}
}
