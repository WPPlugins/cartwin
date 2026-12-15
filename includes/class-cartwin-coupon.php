<?php
/**
 * Coupons: one unique, time-limited code per cart, or a fixed custom code.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Coupon {

	/**
	 * Marks the coupons this plugin created, so only those are ever cleaned up.
	 */
	const META_KEY = '_cartwin_generated';

	/**
	 * The coupon code a cart's messages should mention.
	 *
	 * @param array $cart     Cart.
	 * @param array $override Coupon settings from a rule, which replace the global ones.
	 * @return string Empty when the store does not send coupons.
	 */
	public static function code_for_cart( array $cart, array $override = array() ) {
		$mode = CartWin_Settings::get( 'coupon_mode' );
		if ( $override ) {
			$mode = 'auto';
		}
		if ( 'none' === $mode ) {
			return '';
		}
		if ( 'custom' === $mode ) {
			$code = (string) CartWin_Settings::get( 'coupon_custom_code' );

			return self::exists( $code ) ? $code : '';
		}

		$code = (string) $cart['coupon_code'];
		if ( $code && self::usable( $code ) ) {
			return $code;
		}

		$code = self::create( $cart, $override );
		if ( $code && ! empty( $cart['id'] ) ) {
			CartWin_Data::instance()->update_cart( $cart['id'], array( 'coupon_code' => $code ) );
		}

		return $code;
	}

	/**
	 * Whether a coupon with this code exists.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function exists( $code ) {
		return '' !== $code && 0 < (int) wc_get_coupon_id_by_code( $code );
	}

	/**
	 * Whether a coupon exists and has not expired.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function usable( $code ) {
		try {
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_id() ) {
				return false;
			}
			$expires = $coupon->get_date_expires();

			return ! $expires || $expires->getTimestamp() > time();
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * When a coupon expires, as a GMT datetime.
	 *
	 * @param string $code Code.
	 * @return string Empty when the coupon never expires or does not exist.
	 */
	public static function expiry( $code ) {
		try {
			$coupon  = new WC_Coupon( $code );
			$expires = $coupon->get_id() ? $coupon->get_date_expires() : null;

			return $expires ? gmdate( 'Y-m-d H:i:s', $expires->getTimestamp() ) : '';
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Normalised coupon settings: the global ones, with the keys a rule overrides replaced.
	 *
	 * @param array $override Rule overrides.
	 * @return array
	 */
	public static function settings( array $override = array() ) {
		$setting = array(
			'type'          => 'coupon_type',
			'amount'        => 'coupon_amount',
			'expiry'        => 'coupon_expiry',
			'unit'          => 'coupon_expiry_unit',
			'individual'    => 'coupon_individual',
			'free_shipping' => 'coupon_free_shipping',
			'usage_limit'   => 'coupon_usage_limit',
			'prefix'        => 'coupon_prefix',
			'min'           => 'coupon_min_amount',
			'max'           => 'coupon_max_amount',
			'exclude_sale'  => 'coupon_exclude_sale',
			'products_only' => 'coupon_products_only',
		);

		$s = array();
		foreach ( $setting as $key => $name ) {
			$s[ $key ] = array_key_exists( $key, $override ) ? $override[ $key ] : CartWin_Settings::get( $name );
		}

		if ( ! in_array( $s['type'], array( 'percent', 'fixed_cart' ), true ) ) {
			$s['type'] = 'percent';
		}
		if ( ! in_array( $s['unit'], array( 'hour', 'day', 'week' ), true ) ) {
			$s['unit'] = 'day';
		}

		$s['amount']      = max( 0, round( (float) $s['amount'], 4 ) );
		$s['expiry']      = max( 0, (int) $s['expiry'] );
		$s['usage_limit'] = max( 1, (int) $s['usage_limit'] );
		$s['min']         = max( 0, (float) $s['min'] );
		$s['max']         = max( 0, (float) $s['max'] );
		if ( 'percent' === $s['type'] ) {
			$s['amount'] = min( 100, $s['amount'] );
		}

		foreach ( array( 'individual', 'free_shipping', 'exclude_sale', 'products_only' ) as $flag ) {
			$s[ $flag ] = ! empty( $s[ $flag ] );
		}

		return $s;
	}

	/**
	 * Creates a unique coupon for a cart.
	 *
	 * @param array $cart     Cart.
	 * @param array $override Rule overrides.
	 * @return string The new code, or '' when no coupon was needed or possible.
	 */
	public static function create( array $cart, array $override = array() ) {
		$s = self::settings( $override );
		if ( ( $s['amount'] <= 0 && ! $s['free_shipping'] ) || ! class_exists( 'WC_Coupon' ) ) {
			return '';
		}

		$code = self::unique_code( $s['prefix'] );
		if ( '' === $code ) {
			return '';
		}

		$product_ids = array();
		foreach ( (array) $cart['items'] as $item ) {
			if ( ! empty( $item['product_id'] ) ) {
				$product_ids[] = (int) $item['product_id'];
			}
		}
		$product_ids = array_values( array_unique( $product_ids ) );

		try {
			$coupon = new WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( $s['type'] );
			$coupon->set_amount( $s['amount'] );
			$coupon->set_individual_use( $s['individual'] );
			$coupon->set_free_shipping( $s['free_shipping'] );
			$coupon->set_usage_limit( $s['usage_limit'] );
			$coupon->set_usage_limit_per_user( 1 );
			$coupon->set_exclude_sale_items( $s['exclude_sale'] );
			$coupon->set_description( sprintf( __( 'Created by CartWin for cart #%d.', 'cartwin' ), (int) $cart['id'] ) ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- translators: placeholders are replaced with the values shown on the screen.

			if ( $s['expiry'] ) {
				$coupon->set_date_expires( time() + cartwin_seconds( $s['expiry'], $s['unit'] ) );
			}
			if ( $s['min'] > 0 ) {
				$coupon->set_minimum_amount( $s['min'] );
			}
			if ( $s['max'] > 0 ) {
				$coupon->set_maximum_amount( $s['max'] );
			}
			if ( $s['products_only'] && $product_ids ) {
				$coupon->set_product_ids( $product_ids );
			}

			$coupon->update_meta_data( self::META_KEY, (int) $cart['id'] );
			$coupon->save();
			if ( $coupon->get_id() ) {
				CartWin_Logger::debug( 'coupon', 'Coupon created: ' . $code, array( 'cart' => (int) $cart['id'], 'type' => $s['type'], 'amount' => $s['amount'] ) );
			}

			return $coupon->get_id() ? $code : '';
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * A code that is not in use yet.
	 *
	 * @param string $prefix Code prefix.
	 * @return string Empty when no free code was found.
	 */
	private static function unique_code( $prefix ) {
		$prefix = strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $prefix ), 0, 20 ) );

		for ( $attempt = 0; $attempt < 8; $attempt++ ) {
			$suffix = str_replace( array( '0', 'O', '1', 'I' ), '', strtoupper( wp_generate_password( 10, false, false ) ) );
			$code   = $prefix . $suffix;
			if ( strlen( $suffix ) >= 6 && ! self::exists( $code ) ) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * The coupons this plugin created.
	 *
	 * @param bool $expired_only Only coupons that are past their expiry date.
	 * @return array WC_Coupon objects.
	 */
	public static function generated( $expired_only = false ) {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one batch of 500; purge_all() fetches the next batch on every turn of its loop.
				'orderby'        => 'date',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_KEY,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$coupons = array();
		foreach ( (array) $ids as $id ) {
			try {
				$coupon = new WC_Coupon( $id );
			} catch ( Exception $e ) {
				continue;
			}
			if ( ! $coupon->get_id() ) {
				continue;
			}
			$expires = $coupon->get_date_expires();
			if ( $expired_only && ( ! $expires || $expires->getTimestamp() > time() ) ) {
				continue;
			}
			$coupons[] = $coupon;
		}

		return $coupons;
	}

	/**
	 * Deletes the plugin's coupons that have expired.
	 *
	 * @return int Number of coupons.
	 */
	public static function purge_expired() {
		$deleted = 0;
		foreach ( self::generated( true ) as $coupon ) {
			if ( self::remove( $coupon ) ) {
				$deleted++;
			}
		}

		return $deleted;
	}

	/**
	 * Deletes every coupon this plugin created.
	 *
	 * @return int Number of coupons.
	 */
	public static function purge_all() {
		$deleted = 0;
		for ( $batch = 0; $batch < 40; $batch++ ) {
			$coupons = self::generated( false );
			if ( ! $coupons ) {
				break;
			}
			foreach ( $coupons as $coupon ) {
				if ( self::remove( $coupon ) ) {
					$deleted++;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Deletes one coupon.
	 *
	 * @param WC_Coupon $coupon Coupon.
	 * @return bool
	 */
	private static function remove( $coupon ) {
		$result = wp_delete_post( (int) $coupon->get_id(), true );

		return ! empty( $result );
	}
}
