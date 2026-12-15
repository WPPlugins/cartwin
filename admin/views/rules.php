<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Rules list.
 *
 * Expects: $table (CartWin_List_Table_Rules).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Rules', 'cartwin' ); ?></h2>
		<div class="cartwin-actions">
			<a href="<?php echo esc_url( CartWin_Admin::url( 'rules', array( CartWin_Admin::EDIT => 'new' ) ) ); ?>" class="button button-primary"><?php echo esc_html__( 'Add Rule', 'cartwin' ); ?></a>
		</div>
	</div>
	<p class="cartwin-card-subtitle cartwin-card-intro"><?php esc_html_e( 'Rules decide what a cart receives: leave some carts alone, skip or select certain templates, or send a different coupon. They run from top to bottom; a lower number under "Priority" runs first.', 'cartwin' ); ?></p>
	<?php $table->display(); ?>
</div>
