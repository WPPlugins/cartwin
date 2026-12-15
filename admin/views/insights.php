<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- every placeholder on this screen is described in the text around it.
/**
 * Insights: how each template performed.
 *
 * Expects: $rows (array), $totals (array), $view (array).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

$period = isset( $view['period'] ) ? $view['period'] : '30';
$from   = isset( $view['from'] ) ? $view['from'] : '';
$to     = isset( $view['to'] ) ? $view['to'] : '';
$id     = 'cartwin_insights_period';
$hidden = array( 'page' => CartWin_Admin::PAGE, CartWin_Admin::TAB => 'insights' );

$rate = function ( $part, $whole ) {
	return (int) $whole ? '<span class="cartwin-muted">' . esc_html( number_format_i18n( 100 * ( (int) $part / (int) $whole ), 1 ) ) . '%</span>' : '';
};
?>
<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Insights', 'cartwin' ); ?></h2>
		<form method="get" class="cartwin-toolbar">
			<?php include __DIR__ . '/partials/period.php'; // phpcs:ignore PEAR.Files.IncludingFile.UseRequire -- a partial of the plugin's own screens; should it ever be missing, the screen still opens, only without the period bar. ?>
			<?php submit_button( __( 'Apply', 'cartwin' ), '', 'submit', false ); ?>
			<a href="<?php echo esc_url( CartWin_Admin::action_url( 'export', array( 'type' => 'insights', 'period' => $period, 'from' => $from, 'to' => $to ), 'insights' ) ); ?>" class="button"><?php esc_html_e( 'Export to CSV', 'cartwin' ); ?></a>
		</form>
	</div>
	<p class="cartwin-card-subtitle cartwin-card-intro"><?php esc_html_e( 'Sent, opened, clicked and unsubscribed numbers for each follow-up.', 'cartwin' ); ?></p>

	<div class="cartwin-table-wrap">
		<table class="cartwin-table">
			<thead><tr>
				<th rowspan="2"><?php esc_html_e( 'Template', 'cartwin' ); ?></th>
				<th rowspan="2"><?php esc_html_e( 'Channel', 'cartwin' ); ?></th>
				<th rowspan="2" class="cartwin-num"><?php esc_html_e( 'Sent', 'cartwin' ); ?></th>
				<th colspan="2" class="cartwin-num"><?php esc_html_e( 'Opened', 'cartwin' ); ?></th>
				<th colspan="2" class="cartwin-num"><?php esc_html_e( 'Clicked', 'cartwin' ); ?></th>
				<th colspan="2" class="cartwin-num"><?php esc_html_e( 'Unsubscribed', 'cartwin' ); ?></th>
			</tr>
			<tr>
				<th class="cartwin-num"><?php esc_html_e( 'Count', 'cartwin' ); ?></th><th class="cartwin-num"><?php esc_html_e( 'Rate', 'cartwin' ); ?></th>
				<th class="cartwin-num"><?php esc_html_e( 'Count', 'cartwin' ); ?></th><th class="cartwin-num"><?php esc_html_e( 'Rate', 'cartwin' ); ?></th>
				<th class="cartwin-num"><?php esc_html_e( 'Count', 'cartwin' ); ?></th><th class="cartwin-num"><?php esc_html_e( 'Rate', 'cartwin' ); ?></th>
			</tr></thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="9" class="cartwin-muted"><?php esc_html_e( 'No follow-up was sent in this period.', 'cartwin' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php
							/* translators: %d: template id. */
							echo esc_html( '' !== $row['title'] ? $row['title'] : sprintf( __( 'Template #%d', 'cartwin' ), (int) $row['template_id'] ) ); ?></td>
						<td><?php echo esc_html( CartWin_Admin::channel_label( $row['channel'] ) ); ?></td>
						<td class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $row['sent'] ) ); ?></td>
						<td class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $row['opened'] ) ); ?></td>
						<td class="cartwin-num"><?php echo $rate( $row['opened'], $row['sent'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $row['clicked'] ) ); ?></td>
						<td class="cartwin-num"><?php echo $rate( $row['clicked'], $row['sent'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $row['unsubscribed'] ) ); ?></td>
						<td class="cartwin-num"><?php echo $rate( $row['unsubscribed'], $row['sent'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<?php if ( $rows ) : ?>
				<tfoot><tr>
					<th colspan="2"><?php esc_html_e( 'Total', 'cartwin' ); ?></th>
					<th class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $totals['sent'] ) ); ?></th>
					<th class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $totals['opened'] ) ); ?></th>
					<th class="cartwin-num"><?php echo $rate( $totals['opened'], $totals['sent'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
					<th class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $totals['clicked'] ) ); ?></th>
					<th class="cartwin-num"><?php echo $rate( $totals['clicked'], $totals['sent'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
					<th class="cartwin-num"><?php echo esc_html( number_format_i18n( (int) $totals['unsubscribed'] ) ); ?></th>
					<th class="cartwin-num"><?php echo $rate( $totals['unsubscribed'], $totals['sent'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
				</tr></tfoot>
			<?php endif; ?>
		</table>
	</div>
	<p class="cartwin-card-note"><?php esc_html_e( 'Open and click numbers are counted per email, not per open: an email that was opened three times counts once. Many mail clients block images, so the real open rate is higher than shown.', 'cartwin' ); ?></p>
</div>
