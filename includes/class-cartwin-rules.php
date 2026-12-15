<?php
/**
 * Rule engine.
 *
 * Decides which templates apply to a cart, whether a cart is excluded from
 * follow-ups entirely, and whether a cart gets its own coupon settings.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Rules {

	const ACTION_NONE        = 'no_followups';
	const ACTION_SKIP        = 'skip_templates';
	const ACTION_USE         = 'use_templates';
	const ACTION_COUPON      = 'attach_coupon';

	/**
	 * @var array Category cache for the current request: product id => term ids.
	 */
	private static $category_cache = array();

	/**
	 * Actions a rule can take, with their admin labels.
	 *
	 * @return array
	 */
	public static function actions() {
		return array(
			self::ACTION_NONE   => __( 'Send no follow-ups for this cart', 'cartwin' ),
			self::ACTION_SKIP   => __( 'Skip the selected templates', 'cartwin' ),
			self::ACTION_USE    => __( 'Send only the selected templates', 'cartwin' ),
			self::ACTION_COUPON => __( 'Send a coupon with these settings', 'cartwin' ),
		);
	}

	/**
	 * Condition types offered by the rule editor.
	 *
	 * @return array
	 */
	public static function condition_types() {
		return array(
			'products_in'     => __( 'Cart contains product(s)', 'cartwin' ),
			'products_not_in' => __( 'Cart does not contain any of the product(s)', 'cartwin' ),
			'categories_in'   => __( 'Cart contains product(s) from category', 'cartwin' ),
			'subtotal'        => __( 'Cart value', 'cartwin' ),
			'item_count'      => __( 'Number of items in the cart', 'cartwin' ),
			'customer_type'   => __( 'Customer is', 'cartwin' ),
			'email_domain'    => __( 'Email address ends with', 'cartwin' ),
		);
	}

	/**
	 * Comparison operators for numeric conditions.
	 *
	 * @return array
	 */
	public static function operators() {
		return array(
			'gt' => __( 'is more than', 'cartwin' ),
			'ge' => __( 'is at least', 'cartwin' ),
			'eq' => __( 'is exactly', 'cartwin' ),
			'le' => __( 'is at most', 'cartwin' ),
			'lt' => __( 'is less than', 'cartwin' ),
		);
	}

	/**
	 * Builds the facts about a cart that conditions are checked against.
	 *
	 * @param array $cart Cart.
	 * @return array
	 */
	public static function context( array $cart ) {
		$product_ids  = array();
		$item_count   = 0;
		foreach ( $cart['items'] as $item ) {
			if ( empty( $item['product_id'] ) ) {
				continue;
			}
			$product_ids[] = (int) $item['product_id'];
			if ( ! empty( $item['variation_id'] ) ) {
				$product_ids[] = (int) $item['variation_id'];
			}
			$item_count   += isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
		}

		return array(
			'product_ids'   => array_values( array_unique( $product_ids ) ),
			'category_ids'  => self::categories_of( $product_ids ),
			'subtotal'      => (float) $cart['cart_total'],
			'item_count'    => $item_count,
			'customer_type' => ! empty( $cart['user_id'] ) ? 'registered' : 'guest',
			'email'         => strtolower( (string) $cart['email'] ),
		);
	}

	/**
	 * All category ids of the given products (variations count as their parent).
	 *
	 * @param array $product_ids Product ids.
	 * @return array
	 */
	private static function categories_of( array $product_ids ) {
		$ids = array();
		foreach ( array_unique( array_map( 'intval', $product_ids ) ) as $product_id ) {
			if ( isset( self::$category_cache[ $product_id ] ) ) {
				$ids = array_merge( $ids, self::$category_cache[ $product_id ] );
				continue;
			}
			$product = wc_get_product( $product_id );
			$terms   = $product ? (array) wc_get_product_term_ids( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product_id, 'product_cat' ) : array();

			self::$category_cache[ $product_id ] = array_map( 'intval', $terms );
			$ids                                 = array_merge( $ids, self::$category_cache[ $product_id ] );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Compares a number.
	 *
	 * @param float  $actual   Actual value.
	 * @param string $operator Operator.
	 * @param float  $expected Expected value.
	 * @return bool
	 */
	private static function compare( $actual, $operator, $expected ) {
		switch ( $operator ) {
			case 'gt':
				return $actual > $expected;
			case 'ge':
				return $actual >= $expected - 0.005;
			case 'lt':
				return $actual < $expected;
			case 'le':
				return $actual <= $expected + 0.005;
			case 'eq':
				return abs( $actual - $expected ) < 0.005;
		}

		return false;
	}

	/**
	 * Whether a condition carries a usable value.
	 *
	 * @param array $condition Condition.
	 * @return bool
	 */
	public static function has_value( array $condition ) {
		$value = isset( $condition['value'] ) ? $condition['value'] : '';

		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( '' !== trim( (string) $item ) ) {
					return true;
				}
			}

			return false;
		}

		return '' !== trim( (string) $value );
	}

	/**
	 * Evaluates a single condition.
	 *
	 * @param array $condition Type, operator and value.
	 * @param array $context   Facts about the cart.
	 * @return bool
	 */
	public static function condition_matches( array $condition, array $context ) {
		$type    = isset( $condition['type'] ) ? $condition['type'] : '';
		$op      = isset( $condition['op'] ) ? $condition['op'] : '';
		$value   = isset( $condition['value'] ) ? $condition['value'] : '';
		$list    = is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'intval', $value ) ) ) ) : array();
		$present = array();

		switch ( $type ) {
			case 'products_in':
			case 'products_not_in':
			case 'categories_in':
				$pool     = 'categories_in' === $type ? $context['category_ids'] : $context['product_ids'];
				$present  = array_intersect( $list, $pool );
				$expected = $list ? count( $list ) : 0;
				if ( 'products_not_in' === $type ) {
					return $list && ! $present;
				}

				return $list && ( 'all' === $op ? count( $present ) === $expected : (bool) $present );
			case 'subtotal':
				return self::compare( (float) $context['subtotal'], $op, (float) $value );
			case 'item_count':
				return self::compare( (float) $context['item_count'], $op, (float) $value );
			case 'customer_type':
				return in_array( $value, array( 'guest', 'registered' ), true ) && $value === $context['customer_type'];
			case 'email_domain':
				$domain = strtolower( ltrim( trim( (string) $value ), '@' ) );
				$parts  = explode( '@', (string) $context['email'] );

				return '' !== $domain && 2 === count( $parts ) && $domain === $parts[1];
		}

		return false;
	}

	/**
	 * Evaluates every condition of a rule.
	 *
	 * Conditions without a value are ignored; a rule with no usable
	 * condition never matches.
	 *
	 * @param array $rule    Rule.
	 * @param array $context Facts about the cart.
	 * @return bool
	 */
	public static function rule_matches( array $rule, array $context ) {
		$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
		$results    = array();

		foreach ( $conditions as $condition ) {
			if ( ! is_array( $condition ) || ! self::has_value( $condition ) ) {
				continue;
			}
			$results[] = self::condition_matches( $condition, $context );
		}

		if ( ! $results ) {
			return false;
		}

		return 'any' === $rule['match_type'] ? in_array( true, $results, true ) : ! in_array( false, $results, true );
	}

	/**
	 * Applies all active rules to a cart.
	 *
	 * @param array $cart Cart.
	 * @return array {
	 *     @type bool       $excluded  No follow-ups at all.
	 *     @type array|null $templates Only these template ids (null = the default set).
	 *     @type array      $skip      Template ids to leave out.
	 *     @type array|null $coupon    Coupon settings that override the global ones.
	 *     @type array      $rule_ids  Rules that matched.
	 * }
	 */
	public static function evaluate( array $cart ) {
		$context  = self::context( $cart );
		$decision = array(
			'excluded' => false,
			'templates' => null,
			'skip'      => array(),
			'coupon'    => null,
			'rule_ids'  => array(),
		);

		foreach ( CartWin_Data::instance()->get_rules( true ) as $rule ) {
			if ( ! self::rule_matches( $rule, $context ) ) {
				continue;
			}
			$decision['rule_ids'][] = (int) $rule['id'];

			$value = is_array( $rule['action_value'] ) ? $rule['action_value'] : array();
			$ids   = array_values( array_unique( array_filter( array_map( 'intval', isset( $value['template_ids'] ) ? (array) $value['template_ids'] : array() ) ) ) );

			switch ( $rule['action'] ) {
				case self::ACTION_NONE:
					$decision['excluded'] = true;
					break 2;
				case self::ACTION_SKIP:
					$decision['skip'] = array_values( array_unique( array_merge( $decision['skip'], $ids ) ) );
					break;
				case self::ACTION_USE:
					if ( $ids ) {
						$decision['templates'] = null === $decision['templates'] ? $ids : array_values( array_intersect( $decision['templates'], $ids ) );
					}
					break;
				case self::ACTION_COUPON:
					$decision['coupon'] = $value;
					break;
			}
		}

		return $decision;
	}

	/**
	 * Returns a human readable summary of a rule, for the rules list table.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function describe( array $rule ) {
		$types     = self::condition_types();
		$operators = self::operators();
		$parts     = array();

		foreach ( (array) $rule['conditions'] as $condition ) {
			if ( ! is_array( $condition ) || empty( $condition['type'] ) || ! isset( $types[ $condition['type'] ] ) ) {
				continue;
			}
			$summary = $types[ $condition['type'] ];
			$value   = isset( $condition['value'] ) ? $condition['value'] : '';

			if ( in_array( $condition['type'], array( 'subtotal', 'item_count' ), true ) ) {
				$operator = isset( $condition['op'], $operators[ $condition['op'] ] ) ? $operators[ $condition['op'] ] : '';
				$summary .= ' ' . $operator . ' ' . ( 'subtotal' === $condition['type'] ? cartwin_price( $value ) : (string) (int) $value );
			} elseif ( is_array( $value ) ) {
				$names = array();
				foreach ( $value as $id ) {
					$label = 'categories_in' === $condition['type'] ? get_term_field( 'name', (int) $id, 'product_cat' ) : cartwin_clean_name( get_the_title( (int) $id ) );
					if ( is_string( $label ) && '' !== $label ) {
						$names[] = $label;
					}
				}
				if ( $names ) {
					$summary .= ': ' . implode( ', ', $names );
				}
			} else {
				if ( 'customer_type' === $condition['type'] ) {
					$summary .= ' ' . ( 'guest' === $value ? __( 'a guest', 'cartwin' ) : __( 'a registered customer', 'cartwin' ) );
				} else {
					$summary .= ' ' . $value;
				}
			}
			$parts[] = $summary;
		}

		$glue    = 'any' === $rule['match_type'] ? ' ' . __( 'or', 'cartwin' ) . ' ' : ' ' . __( 'and', 'cartwin' ) . ' ';
		$actions = self::actions();
		$action  = isset( $actions[ $rule['action'] ] ) ? $actions[ $rule['action'] ] : $rule['action'];

		return ( $parts ? implode( $glue, $parts ) . ' → ' : '' ) . $action;
	}
}
