<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- every placeholder on this screen is described in the text around it.
/**
 * Dashboard.
 *
 * Expects: $totals (array), $series (array), $recent (array), $counts (array), $next (int|false), $view (array).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

$period = isset( $view['period'] ) ? $view['period'] : '30';
$from   = isset( $view['from'] ) ? $view['from'] : '';
$to     = isset( $view['to'] ) ? $view['to'] : '';
$id     = 'cartwin_dashboard_period';
$hidden = array( 'page' => CartWin_Admin::PAGE, CartWin_Admin::TAB => 'dashboard' );

$sent_notes = array();
/* translators: placeholders are replaced with the values shown on the screen. */
foreach ( array( 'email' => _n_noop( '%s email', '%s emails', 'cartwin' ), 'sms' => _n_noop( '%s SMS', '%s SMS', 'cartwin' ), 'whatsapp' => _n_noop( '%s WhatsApp message', '%s WhatsApp messages', 'cartwin' ) ) as $channel => $label ) {
	if ( $totals[ $channel ] ) {
		$sent_notes[] = sprintf( translate_nooped_plural( $label, $totals[ $channel ], 'cartwin' ), number_format_i18n( $totals[ $channel ] ) );
	}
}
?>
<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Overview', 'cartwin' ); ?></h2>
		<form method="get" class="cartwin-toolbar">
			<?php include __DIR__ . '/partials/period.php'; // phpcs:ignore PEAR.Files.IncludingFile.UseRequire -- a partial of the plugin's own screens; should it ever be missing, the screen still opens, only without the period bar. ?>
			<?php submit_button( __( 'Apply', 'cartwin' ), '', 'submit', false ); ?>
		</form>
	</div>
	<div class="cartwin-card-body">
		<div class="cartwin-kpis">
			<div class="cartwin-kpi">
				<span class="cartwin-kpi-label"><?php esc_html_e( 'Recovered revenue', 'cartwin' ); ?></span>
				<span class="cartwin-kpi-value"><?php echo esc_html( cartwin_price( $totals['revenue'] ) ); ?></span>
				<span class="cartwin-kpi-note"><?php esc_html_e( 'Total of the recovered orders', 'cartwin' ); ?></span>
			</div>
			<div class="cartwin-kpi">
				<span class="cartwin-kpi-label"><?php esc_html_e( 'Recovered carts', 'cartwin' ); ?></span>
				<span class="cartwin-kpi-value"><?php echo esc_html( number_format_i18n( $totals['recovered'] ) ); ?></span>
				<span class="cartwin-kpi-note"><?php
					/* translators: %s: recovery rate. */
					echo esc_html( sprintf( __( '%s%% of abandoned carts', 'cartwin' ), esc_html( number_format_i18n( $totals['recovery_rate'], 1 ) ) ) );
				?></span>
			</div>
			<div class="cartwin-kpi">
				<span class="cartwin-kpi-label"><?php esc_html_e( 'Abandoned carts', 'cartwin' ); ?></span>
				<span class="cartwin-kpi-value"><?php echo esc_html( number_format_i18n( $totals['abandoned'] ) ); ?></span>
				<span class="cartwin-kpi-note"><?php
					/* translators: %s: number of lost carts. */
					echo esc_html( sprintf( _n( '%s lost', '%s lost', $totals['lost'], 'cartwin' ), number_format_i18n( $totals['lost'] ) ) );
				?></span>
			</div>
			<div class="cartwin-kpi">
				<span class="cartwin-kpi-label"><?php esc_html_e( 'Follow-ups sent', 'cartwin' ); ?></span>
				<span class="cartwin-kpi-value"><?php echo esc_html( number_format_i18n( $totals['email'] + $totals['sms'] + $totals['whatsapp'] ) ); ?></span>
				<span class="cartwin-kpi-note"><?php echo esc_html( $sent_notes ? implode( ', ', $sent_notes ) : __( 'No follow-ups in this period', 'cartwin' ) ); ?></span>
			</div>
			<div class="cartwin-kpi">
				<span class="cartwin-kpi-label"><?php esc_html_e( 'Open rate', 'cartwin' ); ?></span>
				<span class="cartwin-kpi-value"><?php echo esc_html( number_format_i18n( $totals['open_rate'], 1 ) ); ?>%</span>
				<span class="cartwin-kpi-note"><?php
					/* translators: %s: number of opened emails. */
					echo esc_html( sprintf( _n( '%s email opened', '%s emails opened', $totals['opened'], 'cartwin' ), number_format_i18n( $totals['opened'] ) ) );
				?></span>
			</div>
			<div class="cartwin-kpi">
				<span class="cartwin-kpi-label"><?php esc_html_e( 'Click rate', 'cartwin' ); ?></span>
				<span class="cartwin-kpi-value"><?php echo esc_html( number_format_i18n( $totals['click_rate'], 1 ) ); ?>%</span>
				<span class="cartwin-kpi-note"><?php
					/* translators: %s: number of unsubscribes. */
					echo esc_html( sprintf( _n( '%s unsubscribed', '%s unsubscribed', $totals['unsubscribed'], 'cartwin' ), number_format_i18n( $totals['unsubscribed'] ) ) );
				?></span>
			</div>
		</div>

		<?php
		$max = 1;
		foreach ( $series as $day ) {
			$max = max( $max, (int) $day['abandoned'], (int) $day['recovered'] );
		}
		?>
		<p class="cartwin-chart-title"><?php esc_html_e( 'Abandoned and recovered carts, last 14 days', 'cartwin' ); ?></p>
		<div class="cartwin-chart" role="img" aria-label="<?php esc_attr_e( 'Bar chart of abandoned and recovered carts per day', 'cartwin' ); ?>">
			<?php foreach ( $series as $day ) : ?>
				<?php
				$abandoned = (int) $day['abandoned'];
				$recovered = (int) $day['recovered'];
				?>
				<div class="cartwin-bar-col" title="<?php echo esc_attr( mysql2date( get_option( 'date_format' ), $day['day'] ) . ' · ' . sprintf( _n( '%d abandoned', '%d abandoned', $abandoned, 'cartwin' ), $abandoned ) . ', ' . sprintf( _n( '%d recovered', '%d recovered', $recovered, 'cartwin' ), $recovered ) ); ?>">
					<div class="cartwin-bars">
						<div class="cartwin-bar cartwin-bar-abandoned" <?php echo $abandoned ? 'style="height:' . (int) max( 4, round( 150 * $abandoned / $max ) ) . 'px;"' : ''; ?>></div>
						<div class="cartwin-bar cartwin-bar-recovered" <?php echo $recovered ? 'style="height:' . (int) max( 4, round( 150 * $recovered / $max ) ) . 'px;"' : ''; ?>></div>
					</div>
					<span class="cartwin-bar-label"><?php echo esc_html( mysql2date( 'M j', $day['day'] ) ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="cartwin-legend"><span class="cartwin-swatch cartwin-bar-abandoned"></span><?php esc_html_e( 'Abandoned', 'cartwin' ); ?><span class="cartwin-swatch cartwin-bar-recovered"></span><?php esc_html_e( 'Recovered', 'cartwin' ); ?></p>
	</div>
</div>

<div class="cartwin-grid">
	<div class="cartwin-card">
		<div class="cartwin-card-head">
			<h2 class="cartwin-card-title"><?php esc_html_e( 'Recent carts', 'cartwin' ); ?></h2>
			<a href="<?php echo esc_url( CartWin_Admin::url( 'carts', array( 'period' => 'all' ) ) ); ?>" class="cartwin-view-all"><?php esc_html_e( 'View all', 'cartwin' ); ?><?php CartWin_Admin::icon( 'arrow' ); ?></a>
		</div>
		<div class="cartwin-card-body">
			<?php if ( ! $recent ) : ?>
				<p class="cartwin-muted"><?php esc_html_e( 'No carts yet. A cart appears here as soon as a shopper types an email address or a phone number at checkout.', 'cartwin' ); ?></p>
			<?php else : ?>
				<div class="cartwin-table-wrap">
					<table class="cartwin-table">
						<thead><tr>
							<th><?php esc_html_e( 'Customer', 'cartwin' ); ?></th>
							<th><?php esc_html_e( 'Cart contents', 'cartwin' ); ?></th>
							<th class="cartwin-num"><?php esc_html_e( 'Value', 'cartwin' ); ?></th>
							<th><?php esc_html_e( 'Status', 'cartwin' ); ?></th>
							<th><?php esc_html_e( 'Captured', 'cartwin' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $recent as $cart ) : ?>
								<?php
								$names = array();
								foreach ( (array) $cart['items'] as $item ) {
									if ( is_array( $item ) ) {
										$names[] = CartWin_List_Table::item_name( $item );
									}
								}
								$name    = trim( (string) $cart['first_name'] . ' ' . (string) $cart['last_name'] );
								$contact = '' !== (string) $cart['email'] ? (string) $cart['email'] : (string) $cart['phone'];
								/* translators: placeholders are replaced with the values shown on the screen. */
								$label   = '' !== $name ? $name : ( '' !== $contact ? $contact : sprintf( __( 'Cart #%d', 'cartwin' ), (int) $cart['id'] ) );
								?>
								<tr>
									<td>
										<a href="<?php echo esc_url( CartWin_Admin::url( 'carts', array( CartWin_Admin::VIEW => 'cart', 'id' => (int) $cart['id'] ) ) ); ?>"><strong><?php echo esc_html( $label ); ?></strong></a>
										<?php if ( '' !== $name && '' !== $contact ) : ?>
											<div class="cartwin-muted"><?php echo esc_html( $contact ); ?></div>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( implode( ', ', array_slice( $names, 0, 3 ) ) . ( count( $names ) > 3 ? ' +' . ( count( $names ) - 3 ) : '' ) ); ?></td>
									<td class="cartwin-num"><?php echo esc_html( cartwin_price( $cart['cart_total'], $cart['currency'] ) ); ?></td>
									<td><?php echo CartWin_List_Table::status_badge( $cart['status'], $cart['recovered'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaped values. ?></td>
									<td><?php echo esc_html( cartwin_local_date( $cart['cart_time'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="cartwin-card">
		<div class="cartwin-card-head">
			<h2 class="cartwin-card-title"><?php esc_html_e( 'Right now', 'cartwin' ); ?></h2>
		</div>
		<div class="cartwin-card-body">
			<dl class="cartwin-facts">
				<div class="cartwin-fact">
					<dt><a href="<?php echo esc_url( CartWin_Admin::url( 'carts', array( 'status' => 'abandoned', 'period' => 'all' ) ) ); ?>"><?php esc_html_e( 'Waiting for follow-ups', 'cartwin' ); ?></a></dt>
					<dd><?php echo esc_html( number_format_i18n( $counts['abandoned'] ) ); ?></dd>
				</div>
				<div class="cartwin-fact">
					<dt><a href="<?php echo esc_url( CartWin_Admin::url( 'carts', array( 'status' => 'normal', 'period' => 'all' ) ) ); ?>"><?php esc_html_e( 'Carts still being filled in', 'cartwin' ); ?></a></dt>
					<dd><?php echo esc_html( number_format_i18n( $counts['normal'] ) ); ?></dd>
				</div>
				<div class="cartwin-fact">
					<dt><?php esc_html_e( 'Recovered in total', 'cartwin' ); ?></dt>
					<dd><?php echo esc_html( number_format_i18n( $counts['recovered'] ) ); ?></dd>
				</div>
				<div class="cartwin-fact">
					<dt><a href="<?php echo esc_url( CartWin_Admin::url( 'carts', array( 'status' => 'lost', 'period' => 'all' ) ) ); ?>"><?php esc_html_e( 'Lost in total', 'cartwin' ); ?></a></dt>
					<dd><?php echo esc_html( number_format_i18n( $counts['lost'] ) ); ?></dd>
				</div>
				<div class="cartwin-fact">
					<dt><?php esc_html_e( 'Tracking', 'cartwin' ); ?></dt>
					<dd><?php echo CartWin_Settings::get( 'enabled' ) ? '<span class="cartwin-badge cartwin-sent">' . esc_html__( 'On', 'cartwin' ) . '</span>' : '<span class="cartwin-badge cartwin-cancelled">' . esc_html__( 'Off', 'cartwin' ) . '</span>'; ?></dd>
				</div>
				<div class="cartwin-fact">
					<dt><?php esc_html_e( 'Sending', 'cartwin' ); ?></dt>
					<dd><?php echo CartWin_Settings::get( 'sending_enabled' ) ? '<span class="cartwin-badge cartwin-sent">' . esc_html__( 'On', 'cartwin' ) . '</span>' : '<span class="cartwin-badge cartwin-pending">' . esc_html__( 'Paused', 'cartwin' ) . '</span>'; ?></dd>
				</div>
				<div class="cartwin-fact">
					<dt><?php esc_html_e( 'Next engine run', 'cartwin' ); ?></dt>
					<dd><?php echo $next ? esc_html( cartwin_local_date( gmdate( 'Y-m-d H:i:s', (int) $next ), get_option( 'time_format' ) ) ) : esc_html__( 'Not scheduled', 'cartwin' ); ?></dd>
				</div>
			</dl>
		</div>
	</div>

	<?php echo CartWin_Admin_Promo::card(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaped values. ?>
</div>
