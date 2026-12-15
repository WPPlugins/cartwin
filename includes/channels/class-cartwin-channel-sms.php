<?php
/**
 * SMS follow-ups through Twilio or any gateway with an HTTP JSON API.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Channel_Sms extends CartWin_Channel {

	const ID          = 'sms';
	const TWILIO_API  = 'https://api.twilio.com/2010-04-01/Accounts/';
	const STOP_WORDS  = array( 'STOP', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT' );

	/**
	 * @var CartWin_Channel_Sms|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Channel_Sms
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
		return __( 'SMS', 'cartwin' );
	}

	public function is_enabled() {
		return (bool) CartWin_Settings::get( 'sms_enabled' );
	}

	public function can_reach( array $cart ) {
		return '' !== trim( (string) $cart['phone'] );
	}

	/**
	 * SMS has no subject line.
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
		if ( ! CartWin_Settings::get( 'sms_from' ) ) {
			$problems[] = __( 'Add the phone number or sender ID the messages are sent from.', 'cartwin' );
		}
		if ( 'twilio' === CartWin_Settings::get( 'sms_provider' ) ) {
			if ( ! CartWin_Settings::get( 'sms_account_sid' ) || ! CartWin_Settings::get( 'sms_auth_token' ) ) {
				$problems[] = __( 'Add your Twilio Account SID and Auth Token.', 'cartwin' );
			}
		} elseif ( ! CartWin_Settings::get( 'sms_http_url' ) || ! CartWin_Settings::get( 'sms_http_body' ) ) {
			$problems[] = __( 'Add the URL and the body template of your SMS gateway.', 'cartwin' );
		}

		return $problems;
	}

	/**
	 * {@inheritdoc}
	 */
	public function send( array $cart, array $template, array $message, array $context ) {
		/**
		 * Filters whether one SMS is sent.
		 *
		 * @param bool  $send     Whether to send.
		 * @param array $cart     Cart.
		 * @param array $template Template.
		 * @param array $message  Message.
		 */
		if ( ! apply_filters( 'cartwin_send_sms', true, $cart, $template, $message ) ) {
			return new WP_Error( 'blocked', __( 'Sending is switched off by a filter.', 'cartwin' ) );
		}

		$to   = cartwin_normalize_phone( (string) $cart['phone'], (string) CartWin_Settings::get( 'sms_default_cc' ) );
		$text = $this->final_text( $this->render_body( (string) $template['body'], $cart, array_merge( $context, array( 'plain' => true ) ) ) );

		if ( '' === $to ) {
			return new WP_Error( 'no_phone', __( 'The cart has no usable phone number.', 'cartwin' ) );
		}
		if ( '' === $text ) {
			return new WP_Error( 'empty', __( 'The message has no text.', 'cartwin' ) );
		}

		return 'twilio' === CartWin_Settings::get( 'sms_provider' )
			? $this->via_twilio( $to, $text )
			: $this->via_http( $to, $text );
	}

	/**
	 * Turns the rendered template into plain text and appends the opt-out hint.
	 *
	 * @param string $text Rendered template.
	 * @return string
	 */
	private function final_text( $text ) {
		$text = preg_replace( '#<br\s*/?>#i', "\n", (string) $text );
		$text = preg_replace( '#</(p|div|li|tr|h[1-6])>#i', "\n", (string) $text );
		$text = trim( preg_replace( '/[ \t]+/', ' ', wp_strip_all_tags( (string) $text ) ) );
		$text = preg_replace( "/\n{3,}/", "\n\n", (string) $text );

		// The hint is left out only when the text already says how to opt out: the hint itself, or
		// a wording like "Reply STOP". A template that merely uses the word ("stop by our store")
		// still gets the hint.
		$opt_out = trim( (string) CartWin_Settings::get( 'sms_optout_text' ) );
		if ( '' !== $opt_out && ! self::mentions_opt_out( $text, $opt_out ) ) {
			$text .= "\n\n" . $opt_out;
		}

		return trim( $text );
	}

	/**
	 * Whether a message text already tells the customer how to opt out of texts.
	 *
	 * @param string $text    Message text.
	 * @param string $opt_out The hint of the settings.
	 * @return bool
	 */
	private static function mentions_opt_out( $text, $opt_out ) {
		if ( false !== stripos( $text, $opt_out ) ) {
			return true;
		}

		return 1 === preg_match( '/\b(stop|opt\s*out|unsubscribe)\b.{0,40}\b(opt\s*out|unsubscribe|stop\w*|texts?|messages?|reminders?|alerts?)\b/is', $text )
			|| 1 === preg_match( '/\b(reply|text|send|answer)\b.{0,20}\b(stop|cancel|end|quit|unsubscribe|opt\s*out)\b/is', $text );
	}

	/**
	 * Whether a reply asks for no more texts.
	 *
	 * STOP, UNSUBSCRIBE and REMOVE count among the first three words ("Please stop", "STOP
	 * texting me", "Remove me"), and "opt out" wherever it stands. CANCEL, END and QUIT only
	 * when the reply is little more than that word: "cancel my order" or "end of month" are
	 * something else, and an unsubscribe counts for every future cart of the number.
	 *
	 * @param string $body Text of the reply.
	 * @return bool
	 */
	public static function is_opt_out( $body ) {
		$body = trim( (string) $body );
		if ( '' === $body ) {
			return false;
		}
		if ( 1 === preg_match( '/\bopt\s*out\b/i', $body ) ) {
			return true;
		}
		$words = preg_split( '/[^a-z0-9]+/i', $body, -1, PREG_SPLIT_NO_EMPTY );
		$words = array_map( 'strtolower', $words );
		if ( array_intersect( array_slice( $words, 0, 3 ), array( 'stop', 'unsubscribe', 'remove' ) ) ) {
			return true;
		}

		return count( $words ) <= 3 && (bool) array_intersect( $words, array( 'cancel', 'end', 'quit' ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function validate_template( array $template ) {
		$problems = array();
		if ( '' === trim( (string) $template['body'] ) ) {
			$problems[] = __( 'Give the message some text.', 'cartwin' );
		}

		return $problems;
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

		$text = $this->final_text( $this->render_body( (string) $template['body'], CartWin_Merge_Tags::sample_cart(), array( 'plain' => true ) ) );

		return 'twilio' === CartWin_Settings::get( 'sms_provider' ) ? $this->via_twilio( $phone, $text ) : $this->via_http( $phone, $text );
	}

	/**
	 * Sends through Twilio's Programmable Messaging API.
	 *
	 * @param string $to   E.164 number.
	 * @param string $text Message.
	 * @return true|string|WP_Error
	 */
	private function via_twilio( $to, $text ) {
		$sid = (string) CartWin_Settings::get( 'sms_account_sid' );

		$response = wp_remote_post(
			self::TWILIO_API . rawurlencode( $sid ) . '/Messages.json',
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $sid . ':' . CartWin_Settings::get( 'sms_auth_token' ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'body'    => array(
					'From' => (string) CartWin_Settings::get( 'sms_from' ),
					'To'   => $to,
					'Body' => $text,
				),
			)
		);

		return $this->evaluate( $response, array( 'sid' ), 'Twilio' );
	}

	/**
	 * Sends through any gateway that takes a JSON body.
	 *
	 * Placeholders are filled with JSON-escaped text, so the template stays
	 * valid JSON whatever the message contains.
	 *
	 * @param string $to   E.164 number.
	 * @param string $text Message.
	 * @return true|string|WP_Error
	 */
	private function via_http( $to, $text ) {
		$replace = array(
			'{to}'      => $to,
			'{from}'    => (string) CartWin_Settings::get( 'sms_from' ),
			'{message}' => $text,
			'{sid}'     => (string) CartWin_Settings::get( 'sms_account_sid' ),
			'{token}'   => (string) CartWin_Settings::get( 'sms_auth_token' ),
		);
		$body    = (string) CartWin_Settings::get( 'sms_http_body' );

		foreach ( $replace as $placeholder => $value ) {
			$body = str_replace( $placeholder, substr( (string) wp_json_encode( $value ), 1, -1 ), $body );
		}

		if ( null === json_decode( $body ) ) {
			return new WP_Error( 'bad_template', __( 'The SMS body template is not valid JSON once the placeholders are filled in.', 'cartwin' ) );
		}

		$response = wp_remote_post(
			(string) CartWin_Settings::get( 'sms_http_url' ),
			array(
				'timeout'     => 20,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => $body,
				'data_format' => 'body',
			)
		);

		return $this->evaluate( $response, array( 'id', 'messageId', 'message_id', 'sid', 'uuid' ), __( 'SMS gateway', 'cartwin' ) );
	}

	/**
	 * Turns a gateway response into a message id or an error.
	 *
	 * @param array|WP_Error $response Response from wp_remote_post().
	 * @param array          $id_keys  JSON keys that may hold the gateway's message id.
	 * @param string         $gateway  Gateway name for error messages.
	 * @return true|string|WP_Error
	 */
	private function evaluate( $response, array $id_keys, $gateway ) {
		if ( is_wp_error( $response ) ) {
			CartWin_Logger::error( 'sms', $gateway . ' could not be reached: ' . $response->get_error_message(), array( 'code' => $response->get_error_code() ) );

			return new WP_Error( 'gateway', $gateway . ': ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$code_ok = $code >= 200 && $code < 300;

		if ( ! $code_ok ) {
			$detail = '';
			if ( is_array( $body ) ) {
				if ( ! empty( $body['message'] ) ) {
					$detail = $body['message'];
				} elseif ( ! empty( $body['error']['message'] ) ) {
					$detail = $body['error']['message'];
				}
			}
			$detail = cartwin_redact_secrets( sanitize_text_field( ( $detail ? $detail : 'HTTP ' . $code ) ) );
			CartWin_Logger::error( 'sms', $gateway . ' rejected the message: ' . $detail );

			return new WP_Error( 'gateway', $gateway . ' rejected the message: ' . $detail );
		}

		if ( is_array( $body ) ) {
			foreach ( $id_keys as $key ) {
				if ( isset( $body[ $key ] ) && is_scalar( $body[ $key ] ) ) {
					return (string) $body[ $key ];
				}
			}
		}

		return true;
	}

	/**
	 * Receives replies from Twilio and honours STOP and similar keywords.
	 *
	 * Set this endpoint as the "A MESSAGE COMES IN" webhook of your Twilio
	 * number. Requests are only accepted with a valid Twilio signature.
	 */
	public function handle_inbound() {
		status_header( 403 );
		header( 'Content-Type: text/plain' );

		$token = (string) CartWin_Settings::get( 'sms_auth_token' );
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || 'twilio' !== CartWin_Settings::get( 'sms_provider' ) || '' === $token ) {
			CartWin_Logger::debug( 'sms', 'An SMS reply arrived at the inbound endpoint, but SMS through Twilio is not in use' );
			echo 'Forbidden';
			exit;
		}

		$signature = isset( $_SERVER['HTTP_X_TWILIO_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_TWILIO_SIGNATURE'] ) ) : '';
		$host      = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$uri       = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$query     = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['QUERY_STRING'] ) ) : '';
		$base      = ( is_ssl() ? 'https://' : 'http://' ) . $host . strtok( $uri, '?' );

		// Twilio signs the URL (with or without its query string) followed by
		// every posted value, in alphabetical order of the field names. A webhook
		// of the provider carries no nonce: this signature is the proof of origin.
		$signed = '';
		$keys   = array_map( 'strval', array_keys( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by Twilio's signature below, before anything is done.
		sort( $keys, SORT_STRING );
		foreach ( $keys as $key ) {
			$value   = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only fed into the signature check.
			$signed .= $key . ( is_scalar( $value ) ? (string) $value : '' );
		}

		$status_ok = '' !== $signature && (
			hash_equals( base64_encode( hash_hmac( 'sha1', $base . $signed, $token, true ) ), $signature ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			|| hash_equals( base64_encode( hash_hmac( 'sha1', $base . '?' . $query . $signed, $token, true ) ), $signature ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		);

		if ( ! $status_ok ) {
			CartWin_Logger::warning( 'sms', 'An SMS reply was refused: the Twilio signature does not match' );
			echo 'Forbidden';
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/xml' );

		$body = isset( $_POST['Body'] ) && is_scalar( wp_unslash( $_POST['Body'] ) ) ? (string) wp_unslash( $_POST['Body'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the signature was verified above; the text is only matched against the opt-out keywords.
		$from = isset( $_POST['From'] ) && is_scalar( $_POST['From'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['From'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the signature was verified above.

		if ( self::is_opt_out( $body ) && '' !== $from ) {
			CartWin_Data::instance()->unsubscribe_phone( cartwin_normalize_phone( $from, (string) CartWin_Settings::get( 'sms_default_cc' ) ) );
			CartWin_Logger::info( 'sms', 'An opt-out reply was received: the phone number will get no more messages', array( 'phone' => cartwin_normalize_phone( $from, (string) CartWin_Settings::get( 'sms_default_cc' ) ) ) );
		} else {
			CartWin_Logger::debug( 'sms', 'An SMS reply was received that is not an opt-out', array( 'phone' => $from ) );
		}

		echo '<?xml version="1.0" encoding="UTF-8"?><Response></Response>';
		exit;
	}
}
