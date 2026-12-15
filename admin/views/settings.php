<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Settings: the sections on the left, the settings of one section on the right.
 *
 * Expects: $tabs (array of sections), $tab (string), $icons (array), $fields (string), $open (callable), $close (callable).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

$open();
?>
<div class="cartwin-settings">
	<nav class="cartwin-settings-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'cartwin' ); ?>">
		<?php foreach ( $tabs as $slug => $title ) : ?>
			<a href="<?php echo esc_url( CartWin_Admin::url( 'settings', array( CartWin_Admin::SECTION => $slug ) ) ); ?>" class="cartwin-settings-link<?php echo $slug === $tab ? ' is-active' : ''; ?>"<?php echo $slug === $tab ? ' aria-current="page"' : ''; ?>>
				<span class="dashicons <?php echo esc_attr( isset( $icons[ $slug ] ) ? $icons[ $slug ] : 'dashicons-admin-generic' ); ?>" aria-hidden="true"></span>
				<span><?php echo esc_html( $title ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>

	<form method="post" action="<?php echo esc_url( CartWin_Admin::url( 'settings', array( CartWin_Admin::SECTION => $tab ) ) ); ?>" class="cartwin-settings-form" id="cartwin-settings-form">
		<?php wp_nonce_field( CartWin_Admin::NONCE_ACTION ); ?>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::ACTION ); ?>" value="settings_save"/>
		<input type="hidden" name="page" value="<?php echo esc_attr( CartWin_Admin::PAGE ); ?>"/>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::TAB ); ?>" value="settings"/>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::SECTION ); ?>" value="<?php echo esc_attr( $tab ); ?>"/>
		<div class="cartwin-card">
			<div class="cartwin-card-head">
				<h2 class="cartwin-card-title"><?php echo esc_html( $tabs[ $tab ] ); ?></h2>
			</div>
			<div class="cartwin-card-body cartwin-rows">
				<?php
				// Built with escaped values in CartWin_Admin_Settings.
				echo $fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
			<div class="cartwin-card-foot">
				<?php submit_button( __( 'Save Changes', 'cartwin' ), 'primary', 'submit', false ); ?>
			</div>
		</div>
	</form>
</div>
<?php
$close();
