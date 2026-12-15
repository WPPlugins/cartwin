<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Period selector, shared by the dashboard and the list screens.
 *
 * Expects: $period (string), $from (string), $to (string), $hidden (array name => value).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;
?>
<label for="<?php echo esc_attr( $id ); ?>" class="screen-reader-text"><?php esc_html_e( 'Period', 'cartwin' ); ?></label>
<select name="period" id="<?php echo esc_attr( $id ); ?>" class="cartwin-period">
	<?php foreach ( array( '7' => __( 'Last 7 days', 'cartwin' ), '30' => __( 'Last 30 days', 'cartwin' ), '90' => __( 'Last 90 days', 'cartwin' ), 'all' => __( 'All time', 'cartwin' ), 'custom' => __( 'Custom range', 'cartwin' ) ) as $value => $label ) : ?>
		<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $period, $value ); ?>><?php echo esc_html( $label ); ?></option>
	<?php endforeach; ?>
</select>
<span class="cartwin-custom-range<?php echo 'custom' === $period ? '' : ' hidden'; ?>">
	<label for="<?php echo esc_attr( $id ); ?>_from"><?php echo esc_html_x( 'From', 'start of a date range', 'cartwin' ); ?></label>
	<input type="date" name="from" id="<?php echo esc_attr( $id ); ?>_from" value="<?php echo esc_attr( $from ); ?>"/>
	<label for="<?php echo esc_attr( $id ); ?>_to"><?php echo esc_html_x( 'To', 'end of a date range', 'cartwin' ); ?></label>
	<input type="date" name="to" id="<?php echo esc_attr( $id ); ?>_to" value="<?php echo esc_attr( $to ); ?>"/>
</span>
<?php foreach ( $hidden as $name => $value ) : ?>
	<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>"/>
<?php endforeach; ?>
