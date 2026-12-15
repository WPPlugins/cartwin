<?php
/**
 * Outgoing webhooks for automation tools (Zapier, Make, n8n, OttoKit, ...).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Webhooks {

	const EVENTS = array( 'abandoned', 'sent', 'recovered' );

	/**
	 * Fires one event at the URL configured for it.
	 *
	 * @param string $event   abandoned, sent or recovered.
	 * @param array  $payload Data to post.
	 * @return true|WP_Error True when the endpoint answered (or no URL is set), or an error.
	 */
	public static function fire( $event, array $payload ) {
		if ( ! in_array( $event, self::EVENTS, true ) ) {
			return new WP_Error( 'event', 'Unknown event.' );
		}
		$url = (string) CartWin_Settings::get( 'webhook_' . $event . '_url' );
		if ( '' === $url ) {
			return true;
		}

		$body   = wp_json_encode( $payload );
		$secret = (string) CartWin_Settings::get( 'webhook_secret' );
		CartWin_Logger::debug( 'webhook', 'Firing the ' . $event . ' webhook', array( 'url' => $url ) );
		$result = wp_remote_post(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'    => 'application/json',
					'X-CartWin-Event'     => $event,
					'X-CartWin-Delivery'  => wp_generate_uuid4(),
					'X-CartWin-Signature' => 'sha256=' . hash_hmac( 'sha256', (string) $body, '' !== $secret ? $secret : wp_salt( 'auth' ) ),
				),
				'body'        => $body,
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $result ) ) {
			CartWin_Logger::error( 'webhook', 'Webhook delivery failed: ' . $result->get_error_message(), array( 'event' => $event, 'url' => $url ) );

			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $result );
		if ( $code < 200 || $code >= 300 ) {
			CartWin_Logger::error( 'webhook', 'Webhook delivery failed: the endpoint answered HTTP ' . $code, array( 'event' => $event, 'url' => $url ) );

			return new WP_Error( 'webhook_http', 'The webhook endpoint answered HTTP ' . $code . '.' );
		}

		return true;
	}

	/**
	 * The data sent with an event.
	 *
	 * The secret cart token is not included; a checkout link is.
	 *
	 * @param array      $cart     Cart.
	 * @param string     $event    Event name.
	 * @param array|null $message  The message that was sent (for the "sent" event).
	 * @return array
	 */
	public static function payload( array $cart, $event, $message = null ) {
		$items = array();
		foreach ( (array) $cart['items'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$items[] = array(
				'product_id'   => isset( $item['product_id'] ) ? (int) $item['product_id'] : 0,
				'variation_id' => isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0,
				'name'         => isset( $item['name'] ) ? cartwin_clean_name( $item['name'] ) : '',
				'quantity'     => isset( $item['quantity'] ) ? (int) $item['quantity'] : 1,
			);
		}

		return array(
			'event'         => $event,
			'time'          => cartwin_now(),
			'site'          => home_url( '/' ),
			'cart'          => array(
				'id'                 => (int) $cart['id'],
				'status'             => (string) $cart['status'],
				'email'              => (string) $cart['email'],
				'phone'              => (string) $cart['phone'],
				'first_name'         => (string) $cart['first_name'],
				'last_name'          => (string) $cart['last_name'],
				'user_id'            => (int) $cart['user_id'],
				'total'              => round( (float) $cart['cart_total'], 2 ),
				'currency'           => (string) $cart['currency'],
				'items'              => $items,
				'captured_at'        => (string) $cart['cart_time'],
				'abandoned_at'       => (string) $cart['abandoned_at'],
				'recovered'          => (bool) $cart['recovered'],
				'recovered_order_id' => (int) $cart['recovered_order_id'],
				'recovered_total'    => round( (float) $cart['recovered_total'], 2 ),
				'checkout_url'       => CartWin_Links::restore_url( $cart['token'] ),
			),
			'message'       => $message ? array(
				'id'            => (int) $message['id'],
				'channel'       => (string) $message['channel'],
				'template_id'   => (int) $message['template_id'],
				'title'         => (string) $message['title'],
				'coupon_code'   => (string) $message['coupon_code'],
			) : null,
		);
	}
}
