<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Templates list of one channel.
 *
 * Expects: $table (CartWin_List_Table_Templates), $channel (string), $channel_obj (CartWin_Channel).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

$channels = CartWin_Admin::channels();
?>
<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Templates', 'cartwin' ); ?></h2>
		<div class="cartwin-actions">
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( CartWin_Admin::url( 'templates', CartWin_Admin::templates_args( $channel ) ) ); ?>" class="cartwin-import-form">
				<?php wp_nonce_field( CartWin_Admin::NONCE_ACTION ); ?>
				<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::ACTION ); ?>" value="template_import"/>
				<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::CHANNEL ); ?>" value="<?php echo esc_attr( $channel ); ?>"/>
				<label class="screen-reader-text" for="cartwin_templates_file"><?php esc_html_e( 'Template file to import', 'cartwin' ); ?></label>
				<input type="file" name="templates_file" id="cartwin_templates_file" accept=".json,application/json"/>
				<?php submit_button( __( 'Import', 'cartwin' ), '', 'submit', false ); ?>
			</form>
			<a href="<?php echo esc_url( CartWin_Admin::action_url( 'template_export', array( CartWin_Admin::CHANNEL => $channel ), 'templates' ) ); ?>" class="button"><?php esc_html_e( 'Export', 'cartwin' ); ?></a>
			<a href="<?php echo esc_url( CartWin_Admin::url( 'templates', array( CartWin_Admin::EDIT => 'new' ) + CartWin_Admin::templates_args( $channel ) ) ); ?>" class="button button-primary"><?php CartWin_Admin::icon( 'plus' ); ?><?php esc_html_e( 'Add Template', 'cartwin' ); ?></a>
		</div>
	</div>

	<?php if ( count( $channels ) > 1 ) : ?>
		<div class="cartwin-segments" role="tablist" aria-label="<?php esc_attr_e( 'Channel', 'cartwin' ); ?>">
			<?php foreach ( $channels as $id => $name ) : ?>
				<a href="<?php echo esc_url( CartWin_Admin::url( 'templates', CartWin_Admin::templates_args( $id ) ) ); ?>" role="tab" aria-selected="<?php echo $id === $channel ? 'true' : 'false'; ?>" class="cartwin-segment<?php echo $id === $channel ? ' is-active' : ''; ?>"><?php echo esc_html( $name ); ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<p class="cartwin-card-subtitle cartwin-card-intro">
		<?php if ( 'whatsapp' === $channel ) : ?>
			<?php esc_html_e( 'WhatsApp only delivers messages that use a template approved by Meta. Create it in your WhatsApp business account first, then enter its name and language here.', 'cartwin' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'When a cart is abandoned, every active template is scheduled: the first so many minutes after the cart was abandoned, the next one later, and so on. A shopper who completes the order stops receiving further messages.', 'cartwin' ); ?>
		<?php endif; ?>
	</p>

	<?php $table->display(); ?>
</div>
