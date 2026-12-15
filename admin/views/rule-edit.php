<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Rule editor.
 *
 * Expects: $rule (array), $templates (array), $categories (array), $types, $operators, $actions.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

$is_new     = empty( $rule['id'] );
$stored     = is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
$conditions = $stored ? $stored : array( array() );
$action     = in_array( $rule['action'], array_keys( $actions ), true ) ? $rule['action'] : CartWin_Rules::ACTION_SKIP;
$effect     = is_array( $rule['action_value'] ) ? $rule['action_value'] : array();
$chosen     = array_map( 'intval', isset( $effect['template_ids'] ) && is_array( $effect['template_ids'] ) ? $effect['template_ids'] : array() );
$coupon     = wp_parse_args(
	array_map( 'strval', array_intersect_key( $effect, array_flip( array( 'type', 'amount', 'expiry', 'unit', 'prefix' ) ) ) ),
	array( 'type' => 'percent', 'amount' => '10', 'expiry' => '7', 'unit' => 'day', 'prefix' => '' )
);
$channel_labels = CartWin_Admin::channels() + array( 'sms' => __( 'SMS', 'cartwin' ), 'whatsapp' => __( 'WhatsApp', 'cartwin' ) );

/**
 * One condition row. $index is a number for stored rows, or "CartWinIDX" for the blank row kept as a JS template.
 *
 * @param string|int $index     Row index used in the field names.
 * @param array      $condition Condition.
 */
$render_condition = function ( $index, array $condition ) use ( $types, $operators, $categories ) {
	$type   = isset( $condition['type'] ) && isset( $types[ $condition['type'] ] ) ? $condition['type'] : 'products_in';
	$op     = isset( $condition['op'] ) && is_scalar( $condition['op'] ) ? (string) $condition['op'] : '';
	$value  = isset( $condition['value'] ) ? $condition['value'] : '';
	$list   = is_array( $value ) ? array_map( 'intval', $value ) : array();
	$text   = is_scalar( $value ) && '' !== (string) $value ? (string) $value : '';
	$kind   = 'registered' === $value ? 'registered' : 'guest';
	// Every condition type has fields of its own. The inputs of the other types are only hidden
	// by the script, never removed, so shared names would let a hidden one overwrite the visible.
	$name   = 'conditions[' . $index . ']';
	?>
	<div class="cartwin-condition">
		<select name="<?php echo esc_attr( $name ); ?>[type]" class="cartwin-cond-type">
			<?php foreach ( $types as $type_id => $label ) : ?>
				<option value="<?php echo esc_attr( $type_id ); ?>" <?php selected( $type, $type_id ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>

		<span class="cartwin-cond-op" data-for="products_in categories_in">
			<select name="<?php echo esc_attr( $name ); ?>[op_list]">
				<option value="any" <?php selected( $op, 'any' ); ?>><?php esc_html_e( 'any of', 'cartwin' ); ?></option>
				<option value="all" <?php selected( $op, 'all' ); ?>><?php esc_html_e( 'all of', 'cartwin' ); ?></option>
			</select>
		</span>
		<span class="cartwin-cond-op" data-for="subtotal item_count">
			<select name="<?php echo esc_attr( $name ); ?>[op_number]">
				<?php foreach ( $operators as $operator => $label ) : ?>
					<option value="<?php echo esc_attr( $operator ); ?>" <?php selected( $op, $operator ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</span>

		<span class="cartwin-cond-input" data-for="products_in products_not_in">
			<span class="cartwin-picked">
				<?php foreach ( $list as $product_id ) : ?>
					<?php if ( ! $product_id ) { continue; } ?>
					<span class="cartwin-chip" data-id="<?php echo esc_attr( $product_id ); ?>">
						<?php echo esc_html( cartwin_clean_name( get_the_title( $product_id ) ) . ' (#' . $product_id . ')' ); ?>
						<input type="hidden" name="<?php echo esc_attr( $name ); ?>[value_products][]" value="<?php echo esc_attr( $product_id ); ?>"/>
						<a href="#" class="cartwin-chip-remove" aria-label="<?php esc_attr_e( 'Remove', 'cartwin' ); ?>">&times;</a>
					</span>
				<?php endforeach; ?>
			</span>
			<input type="text" class="cartwin-product-search regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'Search products…', 'cartwin' ); ?>"/>
		</span>
		<span class="cartwin-cond-input" data-for="categories_in">
			<select name="<?php echo esc_attr( $name ); ?>[value_categories][]" multiple size="4">
				<?php foreach ( $categories as $term_id => $term_name ) : ?>
					<option value="<?php echo esc_attr( $term_id ); ?>" <?php selected( in_array( (int) $term_id, $list, true ) ); ?>><?php echo esc_html( $term_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</span>
		<span class="cartwin-cond-input" data-for="subtotal">
			<?php echo esc_html( wp_strip_all_tags( get_woocommerce_currency_symbol() ) ); ?>
			<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $name ); ?>[value_subtotal]" value="<?php echo esc_attr( $text ); ?>" class="small-text"/>
		</span>
		<span class="cartwin-cond-input" data-for="item_count">
			<input type="number" step="1" min="0" name="<?php echo esc_attr( $name ); ?>[value_item_count]" value="<?php echo esc_attr( $text ); ?>" class="small-text"/>
		</span>
		<span class="cartwin-cond-input" data-for="customer_type">
			<select name="<?php echo esc_attr( $name ); ?>[value_customer]">
				<option value="guest" <?php selected( $kind, 'guest' ); ?>><?php esc_html_e( 'a guest', 'cartwin' ); ?></option>
				<option value="registered" <?php selected( $kind, 'registered' ); ?>><?php esc_html_e( 'a registered customer', 'cartwin' ); ?></option>
			</select>
		</span>
		<span class="cartwin-cond-input" data-for="email_domain">
			<input type="text" name="<?php echo esc_attr( $name ); ?>[value_domain]" value="<?php echo esc_attr( 'email_domain' === $type && is_scalar( $value ) ? (string) $value : '' ); ?>" class="regular-text" placeholder="gmail.com"/>
		</span>

		<a href="#" class="button-link cartwin-cond-remove"><?php esc_html_e( 'Remove', 'cartwin' ); ?></a>
	</div>
	<?php
};
?>
<a href="<?php echo esc_url( CartWin_Admin::url( 'rules' ) ); ?>" class="cartwin-back"><?php CartWin_Admin::icon( 'back' ); ?><?php esc_html_e( 'Back to rules', 'cartwin' ); ?></a>
<div class="cartwin-page-head">
	<h1 class="cartwin-page-title"><?php echo esc_html( $is_new ? __( 'Add Rule', 'cartwin' ) : __( 'Edit Rule', 'cartwin' ) ); ?></h1>
</div>

<form method="post" action="<?php echo esc_url( CartWin_Admin::url( 'rules', array( CartWin_Admin::EDIT => $is_new ? 'new' : (int) $rule['id'] ) ) ); ?>" id="cartwin-rule-form">
	<?php wp_nonce_field( CartWin_Admin::NONCE_ACTION ); ?>
	<input type="hidden" name="page" value="<?php echo esc_attr( CartWin_Admin::PAGE ); ?>"/>
	<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::TAB ); ?>" value="rules"/>
	<input type="hidden" name="id" value="<?php echo esc_attr( (int) $rule['id'] ); ?>"/>
	<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::ACTION ); ?>" value="rule_save"/>

	<div class="cartwin-grid cartwin-grid-side">
		<div class="cartwin-stack">
			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'Rule', 'cartwin' ); ?></h2>
				</div>
				<div class="cartwin-card-body">
					<table class="form-table cartwin-form" role="presentation">
						<tr>
							<th scope="row"><label for="cartwin_rule_name"><?php esc_html_e( 'Name', 'cartwin' ); ?></label></th>
							<td><input type="text" name="name" id="cartwin_rule_name" class="regular-text" value="<?php echo esc_attr( $rule['name'] ); ?>" required="required" autocomplete="off"/></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Status', 'cartwin' ); ?></th>
							<td><label class="cartwin-switch"><input type="checkbox" name="is_active" value="1" <?php checked( (bool) $rule['is_active'] ); ?>/><span class="cartwin-switch-track"></span><span class="cartwin-switch-text"><?php esc_html_e( 'Active', 'cartwin' ); ?></span></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="cartwin_rule_priority"><?php esc_html_e( 'Priority', 'cartwin' ); ?></label></th>
							<td><input type="number" name="priority" id="cartwin_rule_priority" value="<?php echo esc_attr( (string) (int) $rule['priority'] ); ?>" min="-999" max="999" step="1" class="small-text"/>
								<p class="description"><?php esc_html_e( 'Rules with a lower number run first.', 'cartwin' ); ?></p></td>
						</tr>
					</table>
				</div>
			</div>

			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'When', 'cartwin' ); ?></h2>
					<label for="cartwin_match_type" class="cartwin-inline-label"><?php esc_html_e( 'Apply the rule when', 'cartwin' ); ?></label>
					<select name="match_type" id="cartwin_match_type">
						<option value="all" <?php selected( $rule['match_type'], 'all' ); ?>><?php esc_html_e( 'all conditions match', 'cartwin' ); ?></option>
						<option value="any" <?php selected( $rule['match_type'], 'any' ); ?>><?php esc_html_e( 'any condition matches', 'cartwin' ); ?></option>
					</select>
				</div>
				<div class="cartwin-card-body">
					<div id="cartwin-conditions" class="cartwin-conditions">
						<?php foreach ( array_values( $conditions ) as $index => $condition ) : ?>
							<?php
							if ( ! is_array( $condition ) ) {
								$condition = array();
							}
							$render_condition( $index, $condition );
							?>
						<?php endforeach; ?>
					</div>
					<p><button type="button" class="button" id="cartwin-add-condition"><?php esc_html_e( 'Add condition', 'cartwin' ); ?></button></p>
				</div>
			</div>

			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'Then', 'cartwin' ); ?></h2>
					<label for="cartwin_rule_action" class="cartwin-inline-label"><?php esc_html_e( 'What happens', 'cartwin' ); ?></label>
					<select name="rule_action" id="cartwin_rule_action">
						<?php foreach ( $actions as $action_id => $action_label ) : ?>
							<option value="<?php echo esc_attr( $action_id ); ?>" <?php selected( $action, $action_id ); ?>><?php echo esc_html( $action_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="cartwin-card-body">
					<div class="cartwin-action-panel" data-for="<?php echo esc_attr( CartWin_Rules::ACTION_SKIP . ' ' . CartWin_Rules::ACTION_USE ); ?>">
						<?php if ( ! $templates ) : ?>
							<p class="cartwin-muted"><?php esc_html_e( 'There are no templates yet.', 'cartwin' ); ?></p>
						<?php else : ?>
							<div class="cartwin-checks">
								<?php foreach ( $templates as $template ) : ?>
									<label>
										<input type="checkbox" name="rule_templates[]" value="<?php echo esc_attr( (int) $template['id'] ); ?>" <?php checked( in_array( (int) $template['id'], $chosen, true ) ); ?>/>
										<?php echo esc_html( $template['name'] ); ?>
										<span class="cartwin-muted">(<?php echo esc_html( $channel_labels[ $template['channel'] ] ); ?><?php echo $template['is_active'] ? '' : ', ' . esc_html__( 'inactive', 'cartwin' ); ?>)</span>
									</label>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>

					<div class="cartwin-action-panel" data-for="<?php echo esc_attr( CartWin_Rules::ACTION_COUPON ); ?>">
						<table class="form-table cartwin-form" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Discount', 'cartwin' ); ?></th>
								<td>
									<input type="number" name="rule_coupon[amount]" value="<?php echo esc_attr( $coupon['amount'] ); ?>" min="0" step="0.01" class="small-text"/>
									<select name="rule_coupon[type]">
										<option value="percent" <?php selected( $coupon['type'], 'percent' ); ?>><?php esc_html_e( 'percent of the cart', 'cartwin' ); ?></option>
										<option value="fixed_cart" <?php selected( $coupon['type'], 'fixed_cart' ); ?>><?php esc_html_e( 'fixed amount off the cart', 'cartwin' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Valid for', 'cartwin' ); ?></th>
								<td>
									<input type="number" name="rule_coupon[expiry]" value="<?php echo esc_attr( $coupon['expiry'] ); ?>" min="0" max="365" class="small-text"/>
									<select name="rule_coupon[unit]">
										<?php foreach ( array( 'hour' => __( 'hours', 'cartwin' ), 'day' => __( 'days', 'cartwin' ), 'week' => __( 'weeks', 'cartwin' ) ) as $unit => $unit_label ) : ?>
											<option value="<?php echo esc_attr( $unit ); ?>" <?php selected( $coupon['unit'], $unit ); ?>><?php echo esc_html( $unit_label ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Options', 'cartwin' ); ?></th>
								<td class="cartwin-checks">
									<label><input type="checkbox" name="rule_coupon[free_shipping]" value="1" <?php checked( ! empty( $effect['free_shipping'] ) ); ?>/> <?php esc_html_e( 'Also allows free shipping', 'cartwin' ); ?></label>
									<label><input type="checkbox" name="rule_coupon[individual]" value="1" <?php checked( ! empty( $effect['individual'] ) ); ?>/> <?php esc_html_e( 'Cannot be combined with other coupons', 'cartwin' ); ?></label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cartwin_coupon_prefix"><?php esc_html_e( 'Code prefix', 'cartwin' ); ?></label></th>
								<td><input type="text" name="rule_coupon[prefix]" id="cartwin_coupon_prefix" value="<?php echo esc_attr( $coupon['prefix'] ); ?>" placeholder="<?php echo esc_attr( (string) CartWin_Settings::get( 'coupon_prefix' ) ); ?>"/>
									<p class="description"><?php esc_html_e( 'Leave empty to use the prefix from the coupon settings.', 'cartwin' ); ?></p></td>
							</tr>
						</table>
						<p class="description"><?php esc_html_e( 'A coupon with these settings is created for each cart that matches, instead of the coupon from the settings.', 'cartwin' ); ?></p>
					</div>
				</div>
			</div>
		</div>

		<div class="cartwin-stack">
			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'Save', 'cartwin' ); ?></h2>
				</div>
				<div class="cartwin-card-body">
					<p class="cartwin-card-text"><?php esc_html_e( 'A saved rule applies to carts that are abandoned from now on, and to the queued follow-ups of carts that are abandoned already.', 'cartwin' ); ?></p>
					<?php submit_button( __( 'Save Rule', 'cartwin' ), 'primary', 'submit', false ); ?>
				</div>
			</div>
		</div>
	</div>

	<template id="cartwin-condition-template">
		<?php $render_condition( 'CartWinIDX', array() ); ?>
	</template>
</form>
