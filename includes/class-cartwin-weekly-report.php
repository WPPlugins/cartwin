<?php
/**
 * The weekly summary email for the store owner.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Weekly_Report {

	private function __construct() {
	}

	/**
	 * Sends the summary for the last seven days.
	 *
	 * @return bool
	 */
	public static function send() {
		$to = CartWin_Settings::get( 'weekly_address' );
		if ( ! is_email( $to ) ) {
			return false;
		}

		$range    = CartWin_Reports::range( 7 );
		$totals   = CartWin_Reports::totals( $range[0], $range[1] );
		$products = CartWin_Reports::get_products( $range[0], $range[1], '', 'recovered', 'DESC', 0, 5 );
		$currency = get_woocommerce_currency();

		$cell = 'padding:10px 12px;border-bottom:1px solid #ececec;font-size:15px;';
		$rows = '';

		$lines = array(
			__( 'Abandoned carts', 'cartwin' ) => (string) $totals['abandoned'],
			__( 'Recovered carts', 'cartwin' ) => (string) $totals['recovered'],
			__( 'Recovery rate', 'cartwin' ) => $totals['recovery_rate'] . '%',
			__( 'Recovered revenue', 'cartwin' ) => cartwin_price( $totals['revenue'], $currency ),
			__( 'Emails sent', 'cartwin' ) => (string) $totals['email'],
			__( 'Email open rate', 'cartwin' ) => $totals['open_rate'] . '%',
			__( 'Email click rate', 'cartwin' ) => $totals['click_rate'] . '%',
			__( 'Unsubscribes', 'cartwin' ) => (string) $totals['unsubscribed'],
		);
		foreach ( $lines as $label => $value ) {
			$rows .= '<tr><td style="' . $cell . '">' . esc_html( $label ) . '</td><td align="right" style="' . $cell . '"><strong>' . esc_html( $value ) . '</strong></td></tr>';
		}

		$top = '';
		foreach ( (array) $products as $product ) {
			$top .= '<li>' . esc_html( cartwin_clean_name( $product['name'] ) ) . ' &ndash; ' . (int) $product['recovered'] . ' ' . esc_html( _n( 'cart recovered', 'carts recovered', (int) $product['recovered'], 'cartwin' ) ) . '</li>';
		}

		$body = '<h2 style="margin:0 0 16px;font-size:20px;">' . esc_html( __( 'Your cart recovery week', 'cartwin' ) ) . '</h2>'
			. '<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;width:100%;margin:0 0 24px;"><tbody>' . $rows . '</tbody></table>';
		if ( $top ) {
			$body .= '<h3 style="margin:0 0 8px;font-size:16px;">' . esc_html( __( 'Most recovered products', 'cartwin' ) ) . '</h3><ul style="margin:0 0 24px;padding-left:20px;">' . $top . '</ul>';
		}
		$body .= '<p style="font-size:13px;color:#7f8c8d;">' . esc_html__( 'Sent by CartWin once a week. You can switch it off under CartWin → Settings → Weekly summary.', 'cartwin' ) . '</p>';

		$from = CartWin_Settings::get( 'from_email' );
		$sent = wp_mail(
			$to,
			sprintf(
				/* translators: 1: number of recovered carts, 2: recovered revenue */
				__( 'Cart recovery this week: %1$d carts recovered (%2$s)', 'cartwin' ),
				(int) $totals['recovered'],
				cartwin_price( $totals['revenue'], $currency )
			),
			CartWin_Channel_Email::instance()->wrap_for_notice( $body ),
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		/**
		 * Fires after the weekly summary was built.
		 *
		 * @param bool  $sent Whether the mail was handed to the mail system.
		 * @param array $totals Numbers of the week.
		 */
		do_action( 'cartwin_weekly_report_sent', $sent, $totals );

		return (bool) $sent;
	}
}
