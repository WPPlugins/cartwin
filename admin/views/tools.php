<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- every placeholder on this screen is described in the text around it.
/**
 * Tools.
 *
 * Expects: $legacy (array), $coupons (int), $next (int|false), $logs (array), $log_view (array), $log_conf (array).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Import', 'cartwin' ); ?></h2>
		<?php if ( ! empty( $legacy['available'] ) ) : ?>
			<a href="<?php echo esc_url( CartWin_Admin::action_url( 'legacy_import' ) ); ?>" class="button button-primary cartwin-confirm"><?php esc_html_e( 'Import now', 'cartwin' ); ?></a>
		<?php endif; ?>
	</div>
	<div class="cartwin-card-body">
		<?php if ( empty( $legacy['available'] ) ) : ?>
			<p class="cartwin-card-text">
				<?php esc_html_e( 'Import data from other cart recovery plugins. No data was found on this site. Supported today: CartFlows and Abandoned Cart Lite / Pro. If your plugin is not supported,', 'cartwin' ); ?>
				<a href="<?php echo esc_url( CartWin_Admin_Promo::mailto() ); ?>"><?php esc_html_e( 'contact us', 'cartwin' ); ?></a>.
			</p>
		<?php else : ?>
			<p class="cartwin-card-text">
				<?php esc_html_e( 'Import data from other cart recovery plugins. If your plugin is not supported,', 'cartwin' ); ?>
				<a href="<?php echo esc_url( CartWin_Admin_Promo::mailto() ); ?>"><?php esc_html_e( 'contact us', 'cartwin' ); ?></a>.
			</p>
			<p class="cartwin-card-note">
				<?php esc_html_e( 'Detected on this site:', 'cartwin' ); ?>
				<strong><?php echo esc_html( implode( ', ', (array) ( $legacy['source_labels'] ?? array() ) ) ); ?></strong>
			</p>
			<div class="cartwin-stats">
				<span class="cartwin-stat"><b><?php echo esc_html( number_format_i18n( (int) $legacy['carts'] ) ); ?></b><span><?php esc_html_e( 'Carts', 'cartwin' ); ?></span></span>
				<span class="cartwin-stat"><b><?php echo esc_html( number_format_i18n( (int) $legacy['open'] ) ); ?></b><span><?php esc_html_e( 'Open / abandoned', 'cartwin' ); ?></span></span>
				<span class="cartwin-stat"><b><?php echo esc_html( number_format_i18n( (int) $legacy['lost'] ) ); ?></b><span><?php esc_html_e( 'Lost', 'cartwin' ); ?></span></span>
				<span class="cartwin-stat"><b><?php echo esc_html( number_format_i18n( (int) $legacy['recovered'] ) ); ?></b><span><?php esc_html_e( 'Recovered', 'cartwin' ); ?></span></span>
				<span class="cartwin-stat"><b><?php echo esc_html( number_format_i18n( (int) $legacy['sent'] ) ); ?></b><span><?php esc_html_e( 'Emails sent', 'cartwin' ); ?></span></span>
				<span class="cartwin-stat"><b><?php echo esc_html( number_format_i18n( (int) $legacy['templates'] ) ); ?></b><span><?php esc_html_e( 'Templates', 'cartwin' ); ?></span></span>
			</div>
			<p class="cartwin-card-note">
				<?php
				/* translators: %s: number of days */
				printf( esc_html__( 'Lost carts are kept for the records and never emailed. Open and abandoned carts join the follow-up sequence once sending is on; carts abandoned more than %s days arrive as lost. Safe to run more than once.', 'cartwin' ), esc_html( (string) max( 1, (int) CartWin_Settings::get( 'cart_lost_days' ) ) ) );
				?>
			</p>
			<?php if ( ! empty( $legacy['active'] ) ) : ?>
				<div class="cartwin-alert cartwin-alert-warning"><p><?php esc_html_e( 'The previous plugin is still active and goes on sending its own emails. Deactivate it before you switch sending on here, or customers receive both.', 'cartwin' ); ?></p></div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>

<div class="cartwin-grid">
	<div class="cartwin-card">
		<div class="cartwin-card-head">
			<h2 class="cartwin-card-title"><?php esc_html_e( 'Engine', 'cartwin' ); ?></h2>
			<a href="<?php echo esc_url( CartWin_Admin::action_url( 'cron_run' ) ); ?>" class="button"><?php esc_html_e( 'Run the engine now', 'cartwin' ); ?></a>
		</div>
		<div class="cartwin-card-body">
			<div class="cartwin-facts">
				<div class="cartwin-fact"><dt><?php esc_html_e( 'Next scheduled run', 'cartwin' ); ?></dt><dd><?php echo $next ? esc_html( cartwin_local_date( gmdate( 'Y-m-d H:i:s', (int) $next ) ) ) : esc_html__( 'Not scheduled', 'cartwin' ); ?></dd></div>
			</div>
			<p class="cartwin-card-note"><?php esc_html_e( 'One run marks quiet carts as abandoned, queues their follow-ups, sends the messages that are due, and marks old carts as lost.', 'cartwin' ); ?></p>
		</div>
	</div>

	<div class="cartwin-card">
		<div class="cartwin-card-head">
			<h2 class="cartwin-card-title"><?php esc_html_e( 'Coupons', 'cartwin' ); ?></h2>
		</div>
		<div class="cartwin-card-body">
			<p class="cartwin-card-text">
				<?php
				/* translators: number of coupons */
				printf( esc_html( _n( 'CartWin has created %s coupon.', 'CartWin has created %s coupons.', $coupons, 'cartwin' ) ), esc_html( number_format_i18n( $coupons ) ) );
				?>
			</p>
			<div class="cartwin-actions">
				<a href="<?php echo esc_url( CartWin_Admin::action_url( 'coupons_purge' ) ); ?>" class="button cartwin-confirm cartwin-delete"><?php esc_html_e( 'Delete all of them', 'cartwin' ); ?></a>
			</div>
			<p class="cartwin-card-note"><?php esc_html_e( 'Only coupons created by this plugin are deleted. Customers who were sent one can no longer use it.', 'cartwin' ); ?></p>
		</div>
	</div>
</div>

<div class="cartwin-card">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Activity log', 'cartwin' ); ?></h2>
		<?php if ( $log_conf['enabled'] && $logs ) : ?>
			<div class="cartwin-actions">
				<a href="<?php echo esc_url( CartWin_Admin::action_url( 'log_download', array( 'date' => $log_view['date'] ) ) ); ?>" class="button"><?php esc_html_e( 'Download this day', 'cartwin' ); ?></a>
				<a href="<?php echo esc_url( CartWin_Admin::action_url( 'log_clear' ) ); ?>" class="button cartwin-confirm cartwin-delete"><?php esc_html_e( 'Delete all log files', 'cartwin' ); ?></a>
			</div>
		<?php endif; ?>
	</div>
	<div class="cartwin-card-body">
		<?php if ( ! $log_conf['enabled'] ) : ?>
			<p class="cartwin-card-text"><?php esc_html_e( 'Logging is switched off. Turn it on under Settings → General.', 'cartwin' ); ?></p>
		<?php else : ?>
			<p class="cartwin-card-text">
				<?php
				printf(
					/* translators: 1: detail level, 2: days kept */
					esc_html__( 'Recording at %1$s detail, files kept for %2$s days. Change it under Settings → General.', 'cartwin' ),
					esc_html( 'debug' === $log_conf['level'] ? __( 'full', 'cartwin' ) : __( 'key events', 'cartwin' ) ),
					esc_html( number_format_i18n( $log_conf['days'] ) )
				);
				?>
			</p>
			<?php if ( $logs ) : ?>
				<form method="get" class="cartwin-toolbar cartwin-log-filter">
					<input type="hidden" name="page" value="<?php echo esc_attr( CartWin_Admin::PAGE ); ?>"/>
					<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::TAB ); ?>" value="tools"/>
					<label for="cartwin_log_date"><?php esc_html_e( 'Day', 'cartwin' ); ?>
						<select name="log_date" id="cartwin_log_date">
							<?php foreach ( $logs as $log_file ) : ?>
								<option value="<?php echo esc_attr( $log_file['date'] ); ?>" <?php selected( $log_file['date'], $log_view['date'] ); ?>><?php echo esc_html( $log_file['date'] ); ?> · <?php echo esc_html( number_format_i18n( $log_file['entries'] ) ); ?> <?php esc_html_e( 'entries', 'cartwin' ); ?> · <?php echo esc_html( size_format( $log_file['size'] ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label for="cartwin_log_level"><?php esc_html_e( 'Level', 'cartwin' ); ?>
						<select name="log_level" id="cartwin_log_level">
							<option value=""><?php esc_html_e( 'All levels', 'cartwin' ); ?></option>
							<?php foreach ( array( 'error' => __( 'Errors', 'cartwin' ), 'warning' => __( 'Warnings', 'cartwin' ), 'info' => __( 'Key events', 'cartwin' ), 'debug' => __( 'Tracking detail', 'cartwin' ) ) as $level => $level_label ) : ?>
								<option value="<?php echo esc_attr( $level ); ?>" <?php selected( $level, $log_view['level'] ); ?>><?php echo esc_html( $level_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label for="cartwin_log_source"><?php esc_html_e( 'From', 'cartwin' ); ?>
						<select name="log_source" id="cartwin_log_source">
							<option value=""><?php esc_html_e( 'Everywhere', 'cartwin' ); ?></option>
							<?php foreach ( CartWin_Logger::sources() as $source => $source_label ) : ?>
								<option value="<?php echo esc_attr( $source ); ?>" <?php selected( $source, $log_view['source'] ); ?>><?php echo esc_html( $source_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label for="cartwin_log_s"><?php esc_html_e( 'Search', 'cartwin' ); ?>
						<input type="search" name="log_s" id="cartwin_log_s" value="<?php echo esc_attr( $log_view['search'] ); ?>" placeholder="<?php esc_attr_e( 'Email address, cart number, message…', 'cartwin' ); ?>"/>
					</label>
					<?php submit_button( __( 'Show', 'cartwin' ), '', 'submit', false ); ?>
				</form>
				<p class="cartwin-card-note">
					<?php
					printf(
						/* translators: 1: entries shown, 2: entries matching, 3: day */
						esc_html__( 'Newest %1$s of %2$s entries of %3$s, newest first.', 'cartwin' ),
						esc_html( number_format_i18n( count( $log_view['entries'] ) ) ),
						esc_html( number_format_i18n( $log_view['total'] ) ),
						esc_html( $log_view['date'] )
					);
					?>
				</p>
				<div class="cartwin-log-view">
					<?php
					$source_labels = CartWin_Logger::sources();
					$level_labels  = array( 'error' => __( 'Error', 'cartwin' ), 'warning' => __( 'Warning', 'cartwin' ), 'info' => __( 'Event', 'cartwin' ), 'debug' => __( 'Detail', 'cartwin' ) );
					foreach ( $log_view['entries'] as $entry ) {
						$stamp  = strtotime( (string) ( $entry['time'] ?? '' ) );
						$when   = $stamp ? cartwin_local_date( gmdate( 'Y-m-d H:i:s', $stamp ), 'H:i:s' ) : (string) ( $entry['time'] ?? '' );
						$detail = '';
						foreach ( (array) ( $entry['context'] ?? array() ) as $key => $value ) {
							if ( in_array( $value, array( '', '0', 0, 0.0, array(), null ), true ) ) {
								continue; // Zeroes and empty values say nothing.
							}
							$detail .= '<span class="cartwin-log-ctx"><b>' . esc_html( $key ) . '</b> ' . esc_html( is_array( $value ) ? wp_json_encode( $value ) : (string) $value ) . '</span> ';
						}
						printf(
							'<div class="cartwin-log-line cartwin-log-%1$s"><span class="cartwin-log-time">%2$s</span> <span class="cartwin-log-level">%3$s</span> <span class="cartwin-log-src">%4$s</span> %5$s %6$s</div>',
							esc_attr( (string) ( $entry['level'] ?? '' ) ),
							esc_html( $when ),
							esc_html( $level_labels[ $entry['level'] ] ?? (string) ( $entry['level'] ?? '' ) ),
							esc_html( $source_labels[ $entry['source'] ] ?? (string) ( $entry['source'] ?? '' ) ),
							esc_html( (string) ( $entry['message'] ?? '' ) ),
							wp_kses( $detail, array( 'span' => array( 'class' => array() ), 'b' => array() ) )
						);
					}
					if ( ! $log_view['entries'] ) {
						echo '<p class="cartwin-muted">' . esc_html__( 'No entry matches.', 'cartwin' ) . '</p>';
					}
					?>
				</div>
			<?php else : ?>
				<p class="cartwin-muted"><?php esc_html_e( 'No log files yet. Entries appear here as carts are captured and follow-ups are sent.', 'cartwin' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>

<div class="cartwin-grid">
	<div class="cartwin-card">
		<div class="cartwin-card-head">
			<h2 class="cartwin-card-title"><?php esc_html_e( 'Export', 'cartwin' ); ?></h2>
		</div>
		<div class="cartwin-card-body">
			<div class="cartwin-actions">
				<a href="<?php echo esc_url( CartWin_Admin::action_url( 'export', array( 'type' => 'carts', 'period' => 'all' ) ) ); ?>" class="button"><?php esc_html_e( 'Carts (CSV)', 'cartwin' ); ?></a>
				<a href="<?php echo esc_url( CartWin_Admin::action_url( 'export', array( 'type' => 'messages', 'period' => 'all' ) ) ); ?>" class="button"><?php esc_html_e( 'Message log (CSV)', 'cartwin' ); ?></a>
				<a href="<?php echo esc_url( CartWin_Admin::action_url( 'export', array( 'type' => 'products', 'period' => 'all' ) ) ); ?>" class="button"><?php esc_html_e( 'Product report (CSV)', 'cartwin' ); ?></a>
				<a href="<?php echo esc_url( CartWin_Admin::action_url( 'export', array( 'type' => 'insights', 'period' => 'all' ) ) ); ?>" class="button"><?php esc_html_e( 'Insights (CSV)', 'cartwin' ); ?></a>
				<?php foreach ( CartWin_Admin::channels() as $channel_id => $channel_label ) : ?>
					<a href="<?php echo esc_url( CartWin_Admin::action_url( 'template_export', array( CartWin_Admin::CHANNEL => $channel_id ) ) ); ?>" class="button"><?php
						/* translators: %s: channel name. */
						echo esc_html( sprintf( __( 'Templates (%s)', 'cartwin' ), $channel_label ) ); ?></a>
				<?php endforeach; ?>
			</div>
			<p class="cartwin-card-note"><?php esc_html_e( 'Template files are imported on the templates tab of each channel.', 'cartwin' ); ?></p>
		</div>
	</div>

	<?php echo CartWin_Admin_Promo::card(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaped values. ?>
</div>
