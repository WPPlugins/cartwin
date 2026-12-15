<?php
/**
 * Uninstall.
 *
 * Removes everything the plugin created, but only when the store owner
 * ticked "Delete everything when the plugin is deleted" in the settings.
 * Otherwise the data stays, so reinstalling picks up where it left off.
 *
 * @package CartWin
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstalling removes the plugin's own tables, coupons, log files and options; nothing is read twice.

global $wpdb;

require_once __DIR__ . '/includes/cartwin-functions.php';
require_once __DIR__ . '/includes/class-cartwin-settings.php';

if ( ! CartWin_Settings::get( 'delete_data' ) ) {
	return;
}

foreach ( array( 'cartwin_cron_run', 'cartwin_engine_soon', 'cartwin_subjects_backfill', 'cartwin_telemetry_tick', 'cartwin_telemetry_now' ) as $cartwin_hook ) {
	wp_clear_scheduled_hook( $cartwin_hook );
}

// Every table of the plugin, including ones an earlier build left behind.
$cartwin_like   = $wpdb->esc_like( $wpdb->prefix . 'cartwin_' ) . '%';
$cartwin_tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cartwin_like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
foreach ( (array) $cartwin_tables as $cartwin_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . str_replace( '`', '', (string) $cartwin_table ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names come from SHOW TABLES of this prefix, with backticks removed.
}

// Only the coupons this plugin created.
$cartwin_coupon_ids = get_posts(
	array(
		'post_type'      => 'shop_coupon',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_key'       => '_cartwin_generated', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	)
);
foreach ( (array) $cartwin_coupon_ids as $cartwin_coupon_id ) {
	wp_delete_post( (int) $cartwin_coupon_id, true );
}

// The activity-log files, including the secret folder an earlier build created.
$cartwin_uploads = wp_get_upload_dir();
$cartwin_log_dir = rtrim( (string) $cartwin_uploads['basedir'], '/' ) . '/cartwin-logs';
if ( is_dir( $cartwin_log_dir ) ) {
	$cartwin_items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $cartwin_log_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $cartwin_items as $cartwin_item ) {
		if ( $cartwin_item->isDir() ) {
			@rmdir( $cartwin_item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- a folder that is not empty yet stays; the last rmdir() below takes it.
		} else {
			@unlink( $cartwin_item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- the plugin's own log files; a file already gone is fine.
		}
	}
	@rmdir( $cartwin_log_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own log folder; it stays when something in it could not be removed.
}

// Every option and transient of the plugin, including ones of earlier builds.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		array(
			$wpdb->esc_like( 'cartwin_' ) . '%',
			$wpdb->esc_like( '_transient_cartwin_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_cartwin_' ) . '%',
			$wpdb->esc_like( '_site_transient_cartwin_' ) . '%',
		)
	)
); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$wpdb->options} is WordPress' own table name; every pattern is prepared.
