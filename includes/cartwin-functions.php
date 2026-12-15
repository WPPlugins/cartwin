<?php
/**
 * Small helper functions shared across the plugin.
 *
 * All date-times are stored in the database as GMT in "Y-m-d H:i:s" format and
 * converted to the site timezone only for display.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Current GMT time as a MySQL datetime string.
 *
 * @return string
 */
function cartwin_now() {
	return gmdate( 'Y-m-d H:i:s' );
}

/**
 * Converts a stored GMT datetime string into a Unix timestamp.
 *
 * @param string $datetime GMT datetime.
 * @return int Timestamp, or 0 when the value is empty or invalid.
 */
function cartwin_time( $datetime ) {
	$datetime = (string) $datetime;
	if ( '' === $datetime || '0000-00-00 00:00:00' === $datetime ) {
		return 0;
	}
	$timestamp = strtotime( $datetime . ' UTC' );

	return false === $timestamp ? 0 : $timestamp;
}

/**
 * Shifts a GMT datetime string by a number of seconds.
 *
 * @param string $datetime GMT datetime.
 * @param int    $seconds  Seconds to add (negative to subtract).
 * @return string GMT datetime.
 */
function cartwin_shift( $datetime, $seconds ) {
	return gmdate( 'Y-m-d H:i:s', cartwin_time( $datetime ) + (int) $seconds );
}

/**
 * Formats a stored GMT datetime for display in the site timezone.
 *
 * The em dash for "no date" is a real character, so the result can always be escaped.
 *
 * @param string $datetime GMT datetime.
 * @param string $format   Optional PHP date format. Defaults to the site date + time format.
 * @return string
 */
function cartwin_local_date( $datetime, $format = '' ) {
	if ( ! cartwin_time( $datetime ) ) {
		return '—';
	}
	if ( '' === $format ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	}

	return mysql2date( $format, get_date_from_gmt( (string) $datetime ) );
}

/**
 * Converts a template frequency + unit into seconds.
 *
 * @param int    $frequency Quantity.
 * @param string $unit      minute|hour|day.
 * @return int
 */
function cartwin_seconds( $frequency, $unit ) {
	$multipliers = array(
		'minute' => MINUTE_IN_SECONDS,
		'hour'   => HOUR_IN_SECONDS,
		'day'    => DAY_IN_SECONDS,
		'week'   => WEEK_IN_SECONDS,
	);
	$unit       = strtolower( (string) $unit );

	return max( 0, (int) $frequency ) * ( isset( $multipliers[ $unit ] ) ? $multipliers[ $unit ] : MINUTE_IN_SECONDS );
}

/**
 * Formats an amount as plain-text money (for subjects, SMS and reports).
 *
 * @param float  $amount   Amount.
 * @param string $currency Optional currency code.
 * @return string
 */
function cartwin_price( $amount, $currency = '' ) {
	$currency = $currency ? $currency : get_woocommerce_currency();

	return html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount, array( 'currency' => $currency ) ) ), ENT_QUOTES );
}

/**
 * Formats an amount as HTML money.
 *
 * @param float  $amount   Amount.
 * @param string $currency Optional currency code.
 * @return string
 */
function cartwin_price_html( $amount, $currency = '' ) {
	$currency = $currency ? $currency : get_woocommerce_currency();

	return wc_price( (float) $amount, array( 'currency' => $currency ) );
}

/**
 * Generates a random 32 character hex token.
 *
 * @return string
 */
function cartwin_token() {
	try {
		return bin2hex( random_bytes( 16 ) );
	} catch ( Exception $e ) {
		return substr( strtolower( wp_generate_password( 32, false, false ) ), 0, 32 );
	}
}

/**
 * Normalises a phone number to E.164 format.
 *
 * @param string $phone      Raw phone number.
 * @param string $default_cc Country code to prepend for local numbers (digits only).
 * @return string Empty string when no digits were supplied.
 */
function cartwin_normalize_phone( $phone, $default_cc = '1' ) {
	$phone  = trim( (string) $phone );
	$digits = preg_replace( '/\D+/', '', $phone );
	if ( '' === $digits ) {
		return '';
	}
	if ( 0 === strpos( $phone, '+' ) ) {
		return '+' . $digits;
	}
	if ( 0 === strpos( $digits, '00' ) ) {
		return '+' . substr( $digits, 2 );
	}
	// A national number written with the trunk prefix ("07911 123456") carries no country
	// code: the zero is dropped before one is added.
	if ( 0 === strpos( $digits, '0' ) ) {
		$digits = ltrim( $digits, '0' );
		if ( '' === $digits ) {
			return '';
		}
	}
	$cc     = preg_replace( '/\D+/', '', (string) $default_cc );
	$length = strlen( $cc );
	if ( $length && 0 === strpos( $digits, $cc ) && strlen( $digits ) > 10 ) {
		return '+' . $digits;
	}

	return '+' . $cc . $digits;
}

/**
 * Takes secrets out of a provider's error text before it is written to a log or a note.
 *
 * Meta's API echoes a malformed token inside its error message; Twilio's SID and any
 * bearer token are cut out for the same reason.
 *
 * @param string $text Provider message.
 * @return string
 */
function cartwin_redact_secrets( $text ) {
	$text = (string) $text;
	$text = preg_replace( '/EAA[A-Za-z0-9_\-\.]{10,}/', '[redacted]', $text );
	$text = preg_replace( '/AC[a-f0-9]{32}/', '[redacted]', $text );
	$text = preg_replace( '/Bearer\s+\S+/i', 'Bearer [redacted]', $text );

	return (string) $text;
}

/**
 * Cleans a phone number without guessing a country code.
 *
 * What the shopper typed is kept, with spaces and punctuation removed and a leading
 * "+" kept when there was one. Used when no text channel is switched on: the store
 * still wants the number for a call, and a guessed country code would be wrong for
 * most of its customers.
 *
 * @param string $phone Raw phone number.
 * @return string Empty string when no digits were supplied.
 */
function cartwin_clean_phone( $phone ) {
	$phone  = trim( (string) $phone );
	$digits = preg_replace( '/\D+/', '', $phone );
	if ( '' === $digits ) {
		return '';
	}
	if ( 0 === strpos( $phone, '+' ) ) {
		return '+' . $digits;
	}
	// "00" is the international dialling prefix in most countries.
	if ( 0 === strpos( $digits, '00' ) ) {
		return '+' . substr( $digits, 2 );
	}

	return $digits;
}

/**
 * Returns the same array with duplicates and empty values removed.
 *
 * @param array $values Values.
 * @return array
 */
function cartwin_array_unique( array $values ) {
	$values = array_filter( array_map( 'trim', array_map( 'strval', $values ) ), 'strlen' );

	return array_values( array_unique( $values ) );
}

/**
 * Cleans a product or category title for display.
 *
 * WordPress stores a title such as "Display & Sign" with an HTML entity in it.
 * This returns plain text, so callers can escape it once for the output they need.
 *
 * @param mixed $name Raw title.
 * @return string
 */
function cartwin_clean_name( $name ) {
	return html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Returns the store's order statuses as slug => label.
 *
 * @return array
 */
function cartwin_order_statuses() {
	$statuses = array();
	foreach ( wc_get_order_statuses() as $key => $label ) {
		$statuses[ str_replace( 'wc-', '', $key ) ] = $label;
	}

	return $statuses;
}

/**
 * Version string for a script or stylesheet: the time the file was last changed. A browser
 * or a content network then never keeps an older copy after the file changed on the server.
 *
 * @param string $file File inside the plugin, e.g. "assets/js/checkout.js".
 * @return string
 */
function cartwin_asset_version( $file ) {
	$changed = @filemtime( CARTWIN_PATH . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file is no reason to stop the page.

	return $changed ? (string) $changed : CARTWIN_VERSION;
}
