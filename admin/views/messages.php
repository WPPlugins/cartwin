<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Message log list.
 *
 * Expects: $table (CartWin_List_Table_Messages).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Message Log', 'cartwin' ); ?></h2>
		<p class="cartwin-card-subtitle"><?php esc_html_e( 'Every follow-up that was queued or sent, with its status and tracking numbers.', 'cartwin' ); ?></p>
	</div>
	<form method="post" action="<?php echo esc_url( CartWin_Admin::url( 'messages' ) ); ?>" class="cartwin-list-form">
		<?php wp_nonce_field( CartWin_Admin::NONCE_ACTION ); ?>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::ACTION ); ?>" value="carts_bulk"/>
		<input type="hidden" name="page" value="<?php echo esc_attr( CartWin_Admin::PAGE ); ?>"/>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::TAB ); ?>" value="messages"/>
		<?php $table->display(); ?>
	</form>
</div>
