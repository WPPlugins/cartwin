<?php
/**
 * Settings storage and sanitisation.
 *
 * Every value passes through sanitize_values() before it touches the database,
 * no matter whether it comes from the settings form or from code.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Settings {

	const KEY = 'cartwin_settings';

	/**
	 * In-memory cache of the merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * In-memory cache of the locale the plugin's screens speak.
	 *
	 * @var string|null
	 */
	private static $ui_resolved = null;

	private function __construct() {
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$admin_email = get_option( 'admin_email' );

		return array(
			// General.
			'enabled'                => 1,
			'capture_enabled'        => 1,
			// Written in the admin: '', en_US, es_ES, fr_FR, de_DE, pt_BR, ja or it_IT.
			'ui_language'            => '',
			// Nothing reaches a customer until the store owner has looked at the templates and switched sending on.
			'sending_enabled'        => 0,
			'sending_since'          => 0,
			'cart_lost_minutes'      => 15,
			'cart_lost_days'         => 30,
			'emails_per_run'         => 20,
			'cron_minutes'           => 15,
			'ignored_roles'          => array( 'administrator', 'shop_manager' ),
			'delete_data'            => 0,

			// Activity log.
			'log_enabled'            => 1,
			'log_level'              => 'debug',
			'log_retain_days'        => 14,

			// Emails.
			'from_name'              => get_bloginfo( 'name' ),
			'from_email'             => $admin_email,
			'reply_to'               => $admin_email,
			'use_woo_style'          => 0,
			'admin_copy'             => 'none',
			'admin_copy_address'     => $admin_email,
			// The store owner hears about every recovered cart, like the previous plugin did.
			'notify_recovered'       => 1,
			'notify_address'         => $admin_email,
			'open_tracking'          => 1,
			'click_tracking'         => 1,

			// Out-of-stock notice.
			'oos_enabled'            => 0,
			'oos_subject'            => 'An update on the items in your cart at {{site.title}}',
			'oos_body'               => self::default_oos_body(),

			// Orders.
			'exclude_order_statuses' => array( 'processing', 'completed', 'on-hold' ),

			// Consent.
			'gdpr_enabled'           => 0,
			'gdpr_message'           => 'Keep me updated about the items in my cart.',
			'gdpr_phone_enabled'     => 0,
			'gdpr_phone_message'     => 'You may text me about the items in my cart.',

			// Coupons. Coupons are opt-in: they cost the store money.
			'coupon_mode'            => 'none',
			'coupon_custom_code'     => '',
			'coupon_type'            => 'percent',
			'coupon_amount'          => 10,
			'coupon_expiry'          => 7,
			'coupon_expiry_unit'     => 'day',
			'coupon_individual'      => 0,
			'coupon_free_shipping'   => 0,
			'coupon_usage_limit'     => 1,
			'coupon_prefix'          => 'cartwin-',
			'coupon_auto_delete'     => 1,
			'coupon_min_amount'      => 0,
			'coupon_max_amount'      => 0,
			'coupon_exclude_sale'    => 0,
			'coupon_products_only'   => 0,

			// SMS.
			'sms_enabled'            => 0,
			'sms_provider'           => 'twilio',
			'sms_account_sid'        => '',
			'sms_auth_token'         => '',
			'sms_from'               => '',
			'sms_http_url'           => '',
			'sms_http_body'          => '',
			'sms_default_cc'         => self::suggested_country_code(),
			'sms_optout_text'        => 'Reply STOP to opt out',

			// WhatsApp.
			'wa_enabled'             => 0,
			'wa_version'             => 'v22.0',
			'wa_phone_number_id'     => '',
			'wa_token'               => '',
			'wa_from'                => '',

			// Webhooks.
			'webhook_abandoned_url'  => '',
			'webhook_recovered_url'  => '',
			'webhook_sent_url'       => '',
			'webhook_secret'         => '',

			// Weekly summary.
			'weekly_enabled'         => 0,
			'weekly_day'             => 1,
			'weekly_address'         => $admin_email,

			// AI client access (WordPress Abilities API).
			'abilities_enabled'      => 1,
		);
	}

	/**
	 * A country code that fits the site's language, for numbers typed without one.
	 *
	 * Only a guess; the store owner can change it under Settings → SMS. English stays on 1.
	 *
	 * @return string
	 */
	private static function suggested_country_code() {
		$map = array(
			'de_DE' => '49',
			'fr_FR' => '33',
			'es_ES' => '34',
			'it_IT' => '39',
			'pt_BR' => '55',
			'ja'    => '81',
			'nl_NL' => '31',
		);

		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';
		if ( isset( $map[ $locale ] ) ) {
			return $map[ $locale ];
		}

		$short = substr( $locale, 0, 2 );

		return isset( $map[ $short ] ) ? $map[ $short ] : '1';
	}

	/**
	 * Default out-of-stock email body.
	 *
	 * @return string
	 */
	private static function default_oos_body() {
		return '<p>Hi {{customer.firstname}},</p>'
			. '<p>Thank you for your interest in {{site.title}}. We noticed you had your eye on a few items, and we wanted to let you know that at least one of them is currently out of stock:</p>'
			. '{{cart.product.table}}'
			. '<p>We expect it back soon. <a href="{{cart.checkout_url}}">Check availability</a> or simply reply to this email and we will be happy to help you find an alternative.</p>'
			. '<p>{{site.title}}</p>'
			. '<p style="font-size:12px;color:#7f8c8d;">You received this email because you started a checkout at {{site.title}}. <a href="{{cart.unsubscribe}}">Stop these reminders</a></p>';
	}

	/**
	 * All settings (saved values merged over defaults).
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved  = get_option( self::KEY, array() );
			$saved  = is_array( $saved ) ? $saved : array();
			$merged = array_merge( self::defaults(), array_intersect_key( $saved, self::defaults() ) );

			// The values were cleaned when they were stored. Reading only puts them back into their
			// types and ranges: whether HTML stays as it was must not depend on who is looking.
			// The engine runs without a user, and its mail would differ from what the store owner saved.
			self::$cache = array_replace( $merged, self::sanitize_values( $merged, false ) );
		}

		return self::$cache;
	}

	/**
	 * Returns one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed Null when the key is unknown.
	 */
	public static function get( $key ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Stores one settings tab from its submitted form.
	 *
	 * Only the settings that belong to the tab change; every other setting
	 * keeps its stored value. Checkboxes are absent from the POST when
	 * unticked, so a missing boolean in the tab means "off".
	 *
	 * Turning sending back on moves the "since" marker to now, so carts that
	 * were abandoned while sending was paused are never emailed later.
	 *
	 * @param array $raw  Raw form values.
	 * @param array $keys Setting keys that the tab's form contains.
	 * @return bool
	 */
	public static function save_form( array $raw, array $keys ) {
		$previous = self::all();
		$clean    = self::sanitize_values( array_intersect_key( $raw, array_flip( $keys ) ) );
		$schema   = self::schema();
		$settings = $previous;

		foreach ( array_intersect( $keys, array_keys( $schema ) ) as $key ) {
			if ( array_key_exists( $key, $clean ) ) {
				$settings[ $key ] = $clean[ $key ];
			} elseif ( 'bool' === $schema[ $key ] ) {
				$settings[ $key ] = 0;        // an unchecked toggle sends no value at all
			} elseif ( 'strings' === $schema[ $key ] ) {
				$settings[ $key ] = array();  // a checkbox list with nothing ticked sends no value at all, and means: none
			} else {
				$settings[ $key ] = $previous[ $key ];
			}
		}

		if ( $settings['sending_enabled'] && empty( $previous['sending_enabled'] ) ) {
			$settings['sending_since'] = time();

			// Carts that are abandoned right now get their due follow-ups too; the engine
			// looks at them again, and runs within the minute instead of the next slot.
			if ( class_exists( 'CartWin_Data' ) ) {
				CartWin_Data::instance()->unplan_abandoned_carts();
			}
			if ( ! wp_next_scheduled( 'cartwin_engine_soon' ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'cartwin_engine_soon' );
			}
		} else {
			$settings['sending_since'] = (int) $previous['sending_since'];
		}

		// One write: a second one with the same value would report "nothing saved" and the change
		// would be missing from the activity log.
		self::$cache       = $settings;
		self::$ui_resolved = null;
		$saved             = update_option( self::KEY, $settings, false );
		self::note_changes( $previous, $saved ? $settings : array(), 'settings form' );

		return $saved;
	}

	/**
	 * Updates one or more settings. Only the given keys change.
	 *
	 * @param array $changes Key => value.
	 * @return bool
	 */
	public static function update( array $changes ) {
		$current = self::all();
		$clean   = self::sanitize_values( $changes );

		if ( isset( $clean['sending_enabled'] ) && $clean['sending_enabled'] && empty( $current['sending_enabled'] ) ) {
			$clean['sending_since'] = time();
		}

		self::$cache       = array_replace( $current, $clean );
		self::$ui_resolved = null;
		$saved             = update_option( self::KEY, self::$cache, false );
		self::note_changes( $current, $saved ? self::$cache : array(), 'direct update' );

		return $saved;
	}

	/**
	 * Puts a settings change in the activity log. Secrets never reach the log:
	 * a changed password or token is noted as changed, not written out.
	 *
	 * @param array  $before Settings before.
	 * @param array  $after  Settings after; empty when nothing was saved.
	 * @param string $origin  What changed them.
	 */
	private static function note_changes( array $before, array $after, $origin ) {
		if ( ! $after || ! class_exists( 'CartWin_Logger' ) ) {
			return;
		}

		$changes = array();
		$schema  = self::schema();
		foreach ( $after as $key => $value ) {
			if ( ! array_key_exists( $key, $before ) || $value === $before[ $key ] ) {
				continue;
			}
			$secret = (bool) preg_match( '/token|secret|password|passwd|api_key|auth_key/', (string) $key );
			$switch = isset( $schema[ $key ] ) && 'bool' === $schema[ $key ];
			$show   = function ( $given ) use ( $secret, $switch ) {
				if ( $secret ) {
					return '***';
				}
				if ( is_array( $given ) ) {
					return (string) wp_json_encode( $given );
				}

				// Switches are stored as 0 and 1 and read better as off and on.
				return $switch || is_bool( $given ) ? ( $given ? 'on' : 'off' ) : (string) $given;
			};

			$changes[ $key ] = $show( $before[ $key ] ) . ' → ' . $show( $value );
		}
		if ( $changes ) {
			CartWin_Logger::info( 'admin', 'Settings changed', array( 'where' => (string) $origin, 'changes' => $changes ) );
		}
	}

	/**
	 * Drops the in-memory cache.
	 */
	public static function reset_cache() {
		self::$cache       = null;
		self::$ui_resolved = null;
	}

	/**
	 * Setting types used by the sanitiser.
	 *
	 * @return array
	 */
	public static function schema() {
		return array(
			'enabled'                => 'bool',
			'capture_enabled'        => 'bool',
			'ui_language'            => 'choice',
			'sending_enabled'        => 'bool',
			'sending_since'          => 'int',
			'cart_lost_minutes'      => 'int',
			'cart_lost_days'         => 'int',
			'emails_per_run'         => 'int',
			'cron_minutes'           => 'choice',
			'ignored_roles'          => 'strings',
			'delete_data'            => 'bool',

			'log_enabled'            => 'bool',
			'log_level'              => 'choice',
			'log_retain_days'        => 'int',

			'from_name'              => 'text',
			'from_email'             => 'email',
			'reply_to'               => 'email',
			'use_woo_style'          => 'bool',
			'admin_copy'             => 'choice',
			'admin_copy_address'     => 'email',
			'notify_recovered'       => 'bool',
			'notify_address'         => 'email',
			'open_tracking'          => 'bool',
			'click_tracking'         => 'bool',

			'oos_enabled'            => 'bool',
			'oos_subject'            => 'text',
			'oos_body'               => 'html',

			'exclude_order_statuses' => 'strings',

			'gdpr_enabled'           => 'bool',
			'gdpr_message'           => 'text',
			'gdpr_phone_enabled'     => 'bool',
			'gdpr_phone_message'     => 'text',

			'coupon_mode'            => 'choice',
			'coupon_custom_code'     => 'coupon_code',
			'coupon_type'            => 'choice',
			'coupon_amount'          => 'float',
			'coupon_expiry'          => 'int',
			'coupon_expiry_unit'     => 'choice',
			'coupon_individual'      => 'bool',
			'coupon_free_shipping'   => 'bool',
			'coupon_usage_limit'     => 'int',
			'coupon_prefix'          => 'coupon_prefix',
			'coupon_auto_delete'     => 'bool',
			'coupon_min_amount'      => 'float',
			'coupon_max_amount'      => 'float',
			'coupon_exclude_sale'    => 'bool',
			'coupon_products_only'   => 'bool',

			'sms_enabled'            => 'bool',
			'sms_provider'           => 'choice',
			'sms_account_sid'        => 'text',
			'sms_auth_token'         => 'text',
			'sms_from'               => 'text',
			'sms_http_url'           => 'url',
			'sms_http_body'          => 'textarea',
			'sms_default_cc'         => 'text',
			'sms_optout_text'        => 'text',

			'wa_enabled'             => 'bool',
			'wa_version'             => 'text',
			'wa_phone_number_id'     => 'text',
			'wa_token'               => 'text',
			'wa_from'                => 'text',

			'webhook_abandoned_url'  => 'url',
			'webhook_recovered_url'  => 'url',
			'webhook_sent_url'       => 'url',
			'webhook_secret'         => 'text',

			'weekly_enabled'         => 'bool',
			'weekly_day'             => 'int',
			'weekly_address'         => 'email',

			'abilities_enabled'      => 'bool',
		);
	}

	/**
	 * Allowed values for "choice" settings.
	 *
	 * @return array
	 */
	public static function choices() {
		return array(
			'cron_minutes'       => array( 5, 10, 15, 30, 60 ),
			'log_level'          => array( 'info', 'debug' ),
			'admin_copy'         => array( 'none', 'bcc', 'cc' ),
			'coupon_mode'        => array( 'none', 'auto', 'custom' ),
			'coupon_type'        => array( 'percent', 'fixed_cart' ),
			'coupon_expiry_unit' => array( 'hour', 'day', 'week' ),
			'sms_provider'       => array( 'twilio', 'http' ),
			'ui_language'        => array( '', 'en_US', 'es_ES', 'fr_FR', 'de_DE', 'pt_BR', 'ja', 'it_IT' ),
		);
	}

	/**
	 * The languages the admin screen can speak, as locale => name in that language.
	 *
	 * @return array
	 */
	public static function languages() {
		return array(
			'en_US' => 'English',
			'es_ES' => 'Español',
			'fr_FR' => 'Français',
			'de_DE' => 'Deutsch',
			'pt_BR' => 'Português',
			'ja'    => '日本語',
			'it_IT' => 'Italiano',
		);
	}

	/**
	 * The locale of the plugin's own screens.
	 *
	 * The setting wins. "Automatic" follows the admin profile, then the site language,
	 * then the browser, and lands on English when none of them is supported.
	 *
	 * @return string Locale such as "es_ES".
	 */
	public static function ui_locale() {
		if ( null !== self::$ui_resolved ) {
			return self::$ui_resolved;
		}

		$chosen    = (string) self::get( 'ui_language' );
		$supported = array_keys( self::languages() );

		if ( '' !== $chosen && in_array( $chosen, $supported, true ) ) {
			self::$ui_resolved = $chosen;

			return self::$ui_resolved;
		}

		// English is the fallback, not something to detect: a site or browser that speaks
		// English only lets another detected language win when one is actually found.
		foreach ( self::detected_locales() as $locale ) {
			if ( '' !== $locale && 'en_US' !== $locale && in_array( $locale, $supported, true ) ) {
				self::$ui_resolved = $locale;

				return self::$ui_resolved;
			}
		}

		self::$ui_resolved = 'en_US';

		return self::$ui_resolved;
	}

	/**
	 * The locales worth trying, best first: the admin profile, the site, the browser.
	 *
	 * @return string[]
	 */
	private static function detected_locales() {
		$locales = array();

		if ( function_exists( 'get_user_locale' ) ) {
			$locales[] = self::map_locale( get_user_locale() );
		}
		$locales[] = self::map_locale( get_locale() );

		$accept = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';
		foreach ( explode( ',', $accept ) as $part ) {
			$tag = trim( (string) strtok( trim( (string) $part ), ';' ) );
			if ( '' !== $tag ) {
				$locales[] = self::map_locale( $tag );
			}
		}

		return $locales;
	}

	/**
	 * Brings any locale spelling ("de", "de-AT", "de_CH") onto a supported one.
	 *
	 * @param string $locale Locale.
	 * @return string Supported locale, or an empty string.
	 */
	private static function map_locale( $locale ) {
		$locale = str_replace( '-', '_', strtolower( trim( (string) $locale ) ) );
		$map    = array(
			'en'    => 'en_US',
			'en_us' => 'en_US',
			'en_gb' => 'en_US',
			'en_au' => 'en_US',
			'en_ca' => 'en_US',
			'en_nz' => 'en_US',
			'es'    => 'es_ES',
			'es_es' => 'es_ES',
			'es_mx' => 'es_ES',
			'es_ar' => 'es_ES',
			'es_co' => 'es_ES',
			'fr'    => 'fr_FR',
			'fr_fr' => 'fr_FR',
			'fr_ca' => 'fr_FR',
			'fr_be' => 'fr_FR',
			'de'    => 'de_DE',
			'de_de' => 'de_DE',
			'de_at' => 'de_DE',
			'de_ch' => 'de_DE',
			'pt'    => 'pt_BR',
			'pt_br' => 'pt_BR',
			'pt_pt' => 'pt_BR',
			'ja'    => 'ja',
			'ja_jp' => 'ja',
			'it'    => 'it_IT',
			'it_it' => 'it_IT',
			'it_ch' => 'it_IT',
		);

		if ( isset( $map[ $locale ] ) ) {
			return $map[ $locale ];
		}

		$short = explode( '_', $locale )[0];

		return isset( $map[ $short ] ) ? $map[ $short ] : '';
	}

	/**
	 * Sanitises the given keys according to the schema. Unknown keys are dropped.
	 *
	 * @param array $values Key => raw value.
	 * @param bool  $saving Whether this is a write. HTML is then cleaned to what the saving user
	 *                     may store; when reading, it is left exactly as it was stored.
	 * @return array Key => clean value.
	 */
	public static function sanitize_values( array $values, $saving = true ) {
		$schema  = self::schema();
		$choices = self::choices();
		$limits  = array(
			'cart_lost_minutes' => array( 1, 1440 ),
			'cart_lost_days'    => array( 1, 365 ),
			'emails_per_run'    => array( 1, 500 ),
			'coupon_expiry'     => array( 0, 365 ),
			'coupon_usage_limit' => array( 1, 100 ),
			'log_retain_days'    => array( 1, 365 ),
			'weekly_day'        => array( 0, 6 ),
		);
		$clean   = array();

		foreach ( $values as $key => $value ) {
			if ( ! is_string( $key ) || ! array_key_exists( $key, $schema ) ) {
				continue;
			}

			switch ( $schema[ $key ] ) {
				case 'bool':
					$clean[ $key ] = empty( $value ) ? 0 : 1;
					break;

				case 'choice':
					$value = 'cron_minutes' === $key ? (int) $value : (string) $value;
					if ( ! in_array( $value, $choices[ $key ], true ) ) {
						$value = self::defaults()[ $key ];
					}
					$clean[ $key ] = $value;
					break;

				case 'int':
					$value = (int) $value;
					if ( isset( $limits[ $key ] ) ) {
						$value = min( max( $value, $limits[ $key ][0] ), $limits[ $key ][1] );
					}
					$clean[ $key ] = 'sending_since' === $key ? max( 0, $value ) : $value;
					break;

				case 'float':
					$clean[ $key ] = max( 0, round( (float) $value, 4 ) );
					break;

				case 'text':
					$clean[ $key ] = sanitize_text_field( (string) $value );
					break;

				case 'textarea':
					$clean[ $key ] = sanitize_textarea_field( (string) $value );
					break;

				case 'email':
					$value         = sanitize_email( (string) $value );
					$clean[ $key ] = is_email( $value ) ? $value : '';
					break;

				case 'html':
					$clean[ $key ] = ! $saving || current_user_can( 'unfiltered_html' ) ? (string) $value : wp_kses_post( (string) $value );
					break;

				case 'url':
					$value         = esc_url_raw( (string) $value );
					$scheme        = strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );
					$clean[ $key ] = in_array( $scheme, array( 'http', 'https' ), true ) ? $value : '';
					break;

				case 'strings':
					$clean[ $key ] = is_array( $value ) ? cartwin_array_unique( array_map( 'sanitize_text_field', $value ) ) : array();
					break;

				case 'coupon_code':
					$clean[ $key ] = strtoupper( (string) preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $value ) );
					break;

				case 'coupon_prefix':
					$clean[ $key ] = substr( (string) preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $value ), 0, 20 );
					break;
			}
		}

		return $clean;
	}
}
