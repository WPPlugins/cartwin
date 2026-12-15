<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Product report list.
 *
 * Expects: $table (CartWin_List_Table_Products).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Product Reports', 'cartwin' ); ?></h2>
		<p class="cartwin-card-subtitle"><?php esc_html_e( 'Which products are abandoned most, and which bring customers back.', 'cartwin' ); ?></p>
	</div>
	<form method="post" action="<?php echo esc_url( CartWin_Admin::url( 'products' ) ); ?>" class="cartwin-list-form">
		<?php wp_nonce_field( CartWin_Admin::NONCE_ACTION ); ?>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::ACTION ); ?>" value="carts_bulk"/>
		<input type="hidden" name="page" value="<?php echo esc_attr( CartWin_Admin::PAGE ); ?>"/>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::TAB ); ?>" value="products"/>
		<?php $table->display(); ?>
	</form>
</div>
