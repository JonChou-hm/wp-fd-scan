<?php
/**
 * Uninstall routine for Spindle Market Research Hub.
 *
 * Removes only the plugin's own settings, flags and cached data. Research
 * content (posts and their custom-field data) is deliberately left untouched so
 * reinstalling the plugin never loses published research.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$cbah_options = array(
	'cbah_settings',
	'cbah_plugin_version',
	'cbah_list_cache_ver',
	'cbah_rewrite_rev',
	'cbah_fixed_income_migrated',
	'cbah_fixed_income_sync_backfilled',
	'cbah_fixed_income_lock',
	'cbah_fi_migration_v185_state',
	'cbah_fi_v185_batch_lock',
	'cbah_rest_build_minute_v185',
);
foreach ( $cbah_options as $cbah_option ) {
	delete_option( $cbah_option );
}

// Cached list pages, live-metrics cache/lock/rate-limit entries (stored as options/transients).
$cbah_like_patterns = array(
	$wpdb->esc_like( '_transient_cbah_list_' ) . '%',
	$wpdb->esc_like( '_transient_cbah_fi_recent_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_cbah_fi_recent_' ) . '%',
	$wpdb->esc_like( '_transient_cbah_dates_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_cbah_dates_' ) . '%',
	$wpdb->esc_like( '_transient_cbah_flat_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_cbah_flat_' ) . '%',
	$wpdb->esc_like( '_transient_cbah_detail_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_cbah_detail_' ) . '%',
	$wpdb->esc_like( 'cbah_detail_lock_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_cbah_list_' ) . '%',
	$wpdb->esc_like( '_transient_spindle_mr_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_spindle_mr_' ) . '%',
	$wpdb->esc_like( 'spindle_mr_live_metrics_lock' ) . '%',
	$wpdb->esc_like( 'cbah_fixed_income_lock' ) . '%',
	$wpdb->esc_like( 'cbah_build_slot_v185_' ) . '%',
);
foreach ( $cbah_like_patterns as $cbah_pattern ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $cbah_pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

// Remove only this plugin's generated cache files, then the folder if (and only
// if) it is now empty. WP_Filesystem is used for every file operation; nothing
// else in the uploads directory is touched.
require_once ABSPATH . 'wp-admin/includes/file.php';
$cbah_upload    = wp_upload_dir();
$cbah_cache_dir = trailingslashit( $cbah_upload['basedir'] ) . 'spindle-market-research';
if ( WP_Filesystem() ) {
	global $wp_filesystem;

	$cbah_cache_json = trailingslashit( $cbah_cache_dir ) . 'live-metrics.json';
	if ( $wp_filesystem->is_file( $cbah_cache_json ) ) {
		$wp_filesystem->delete( $cbah_cache_json );
	}

	// Only the empty index.html this plugin writes is removed; unknown files are preserved.
	$cbah_cache_index = trailingslashit( $cbah_cache_dir ) . 'index.html';
	if ( $wp_filesystem->is_file( $cbah_cache_index ) && '' === trim( (string) $wp_filesystem->get_contents( $cbah_cache_index ) ) ) {
		$wp_filesystem->delete( $cbah_cache_index );
	}

	// A non-recursive rmdir only succeeds for an empty directory.
	if ( $wp_filesystem->is_dir( $cbah_cache_dir ) ) {
		$wp_filesystem->rmdir( $cbah_cache_dir, false );
	}
}
