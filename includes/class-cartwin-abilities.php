<?php
/**
 * Lets AI clients read cart recovery numbers and adjust a few settings through
 * the WordPress Abilities API (WordPress 6.9+).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Abilities {

	const PREFIX   = 'cartwin/';
	const CATEGORY = 'cart-recovery';

	/**
	 * Settings an AI client may read.
	 *
	 * @var array
	 */
	private static $readable = array(
		'cart_lost_minutes' => 'integer',
		'cart_lost_days'    => 'integer',
		'emails_per_run'    => 'integer',
		'cron_minutes'      => 'integer',
		'enabled'           => 'boolean',
		'capture_enabled'   => 'boolean',
		'sending_enabled'   => 'boolean',
		'gdpr_enabled'      => 'boolean',
		'coupon_mode'       => 'string',
		'sms_enabled'       => 'boolean',
		'wa_enabled'        => 'boolean',
	);

	/**
	 * Wires the registration hooks. Abilities must be registered while these hooks run.
	 */
	public function register() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'abilities' ) );
	}

	/**
	 * Singleton.
	 *
	 * @return CartWin_Abilities
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Registers the "CartWin" category.
	 */
	public function category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		try {
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => __( 'CartWin', 'cartwin' ),
					'description' => __( 'Abandoned cart recovery for WooCommerce.', 'cartwin' ),
					'meta'        => array( 'plugin' => 'cartwin' ),
				)
			);
		} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- an older WordPress that lacks the Abilities API simply gets no abilities; there is nothing to do.
			// An older WordPress that lacks the Abilities API simply gets no abilities.
		}
	}

	/**
	 * Registers the abilities. Each one is registered on its own, so a problem
	 * with one never keeps the others from working.
	 */
	public function abilities() {
		if ( ! CartWin_Settings::get( 'abilities_enabled' ) || ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		foreach ( $this->definitions() as $name => $args ) {
			try {
				wp_register_ability( self::PREFIX . $name, $args );
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}
	}

	/**
	 * Only store managers may use these abilities.
	 *
	 * @param mixed $input Ability input.
	 * @return bool
	 */
	public function can_manage( $input = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the Abilities API hands the ability's input to its permission callback.
		return CartWin_Install::ready() && current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- the capability is WooCommerce's.
	}

	/**
	 * Schema of the "days" input.
	 *
	 * @return array
	 */
	private function days_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'days' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 366,
					'description' => __( 'How many recent days to report on, counting today. Defaults to 30.', 'cartwin' ),
				),
			),
		);
	}

	/**
	 * Input reduced to a whole number of days.
	 *
	 * @param mixed $input Ability input.
	 * @return int
	 */
	private function days( $input ) {
		return is_array( $input ) && isset( $input['days'] ) ? max( 1, min( 366, (int) $input['days'] ) ) : 30;
	}

	/**
	 * The abilities and their definitions.
	 *
	 * @return array
	 */
	private function definitions() {
		return array(
			'get-dashboard-stats' => array(
				/* translators: ability label */
				'label'            => __( 'Get cart recovery stats', 'cartwin' ),
				'description'      => __( 'Returns how many carts were abandoned and recovered, the recovered revenue and email performance for a number of recent days.', 'cartwin' ),
				'category'         => self::CATEGORY,
				'input_schema'     => $this->days_schema(),
				'output_schema'    => array(
					'type'       => 'object',
					'required'   => array( 'days', 'abandoned', 'recovered', 'recovered_revenue', 'recovery_rate', 'emails_sent', 'open_rate', 'click_rate' ),
					'properties' => array(
						'days'              => array( 'type' => 'integer' ),
						'abandoned'         => array( 'type' => 'integer' ),
						'recovered'         => array( 'type' => 'integer' ),
						'recovered_revenue' => array( 'type' => 'number' ),
						'recovery_rate'     => array( 'type' => 'number' ),
						'emails_sent'       => array( 'type' => 'integer' ),
						'open_rate'         => array( 'type' => 'number' ),
						'click_rate'        => array( 'type' => 'number' ),
					),
				),
				'permission_callback' => array( $this, 'can_manage' ),
				'execute_callback'    => function ( $input ) {
					$days   = $this->days( $input );
					$range  = CartWin_Reports::range( $days );
					$totals = CartWin_Reports::totals( $range[0], $range[1] );

					return array(
						'days'              => $days,
						'abandoned'         => $totals['abandoned'],
						'recovered'         => $totals['recovered'],
						'recovered_revenue' => round( (float) $totals['revenue'], 2 ),
						'recovery_rate'     => (float) $totals['recovery_rate'],
						'emails_sent'       => $totals['email'],
						'open_rate'         => (float) $totals['open_rate'],
						'click_rate'        => (float) $totals['click_rate'],
					);
				},
			),
			'get-product-stats'   => array(
				'label'            => __( 'Get abandoned cart stats per product', 'cartwin' ),
				'description'      => __( 'Returns which products were abandoned and recovered most in a number of recent days.', 'cartwin' ),
				'category'         => self::CATEGORY,
				'input_schema'     => $this->days_schema(),
				'output_schema'    => array(
					'type'       => 'object',
					'required'   => array( 'days', 'products' ),
					'properties' => array(
						'days'     => array( 'type' => 'integer' ),
						'products' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'product_id' => array( 'type' => 'integer' ),
									'name'       => array( 'type' => 'string' ),
									'abandoned'  => array( 'type' => 'integer' ),
									'recovered'  => array( 'type' => 'integer' ),
									'lost'       => array( 'type' => 'integer' ),
									'revenue'    => array( 'type' => 'number' ),
								),
							),
						),
					),
				),
				'permission_callback' => array( $this, 'can_manage' ),
				'execute_callback'    => function ( $input ) {
					$days = $this->days( $input );
					list( $from, $to ) = CartWin_Reports::range( $days );
					$rows = array();
					foreach ( CartWin_Reports::get_products( $from, $to, '', 'abandoned', 'DESC', 0, 25 ) as $row ) {
						$rows[] = array(
							'product_id' => (int) $row['product_id'],
							'name'       => cartwin_clean_name( $row['name'] ),
							'abandoned'  => (int) $row['abandoned'],
							'recovered'  => (int) $row['recovered'],
							'lost'       => (int) $row['lost'],
							'revenue'    => round( (float) $row['revenue'], 2 ),
						);
					}

					return array(
						'days'     => $days,
						'products' => $rows,
					);
				},
			),
			'get-settings'        => array(
				'label'            => __( 'Get cart recovery settings', 'cartwin' ),
				'description'      => __( 'Returns the main cart recovery settings. Secrets such as API keys are never included.', 'cartwin' ),
				'category'         => self::CATEGORY,
				'input_schema'     => array( 'type' => 'object', 'properties' => array() ),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array_map(
						function ( $type ) {
							return array( 'type' => $type );
						},
						self::$readable
					),
				),
				'permission_callback' => array( $this, 'can_manage' ),
				'execute_callback'    => function () {
					$out = array();
					foreach ( self::$readable as $key => $type ) {
						$value         = CartWin_Settings::get( $key );
						$out[ $key ]   = 'boolean' === $type ? (bool) $value : ( 'integer' === $type ? (int) $value : (string) $value );
					}

					return $out;
				},
			),
			'update-settings'     => array(
				'label'            => __( 'Update cart recovery settings', 'cartwin' ),
				'description'      => __( 'Changes when carts count as abandoned and lost, and whether follow-ups are sent.', 'cartwin' ),
				'category'         => self::CATEGORY,
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'cart_lost_minutes' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1440, 'description' => __( 'Minutes of inactivity before a cart counts as abandoned.', 'cartwin' ) ),
						'cart_lost_days'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 365, 'description' => __( 'Days before an abandoned cart counts as lost.', 'cartwin' ) ),
						'sending_enabled'   => array( 'type' => 'boolean', 'description' => __( 'Whether follow-up messages are sent.', 'cartwin' ) ),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'required'   => array( 'updated' ),
					'properties' => array(
						'updated' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'permission_callback' => array( $this, 'can_manage' ),
				'execute_callback'    => function ( $input ) {
					$allowed = array( 'cart_lost_minutes', 'cart_lost_days', 'sending_enabled' );
					$changes = array();
					foreach ( $allowed as $key ) {
						if ( is_array( $input ) && array_key_exists( $key, $input ) ) {
							$changes[ $key ] = $input[ $key ];
						}
					}
					if ( ! $changes ) {
						return array( 'updated' => array() );
					}
					CartWin_Settings::update( $changes );

					return array( 'updated' => array_keys( $changes ) );
				},
			),
		);
	}
}
