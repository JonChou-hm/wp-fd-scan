<?php
/**
 * Batimo uninstall handler.
 *
 * Removes all Batimo data from the WordPress database when the plugin is deleted.
 *
 * @package Batimo
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete all Batimo options.
delete_option( 'batimo_api_key' );
delete_option( 'batimo_connected' );
delete_option( 'batimo_selected_channel' );
delete_option( 'batimo_webchat_enabled' );
delete_option( 'batimo_debug_enabled' );
delete_option( 'batimo_disabled_tools' );

// Delete all transients.
delete_transient( 'batimo_channel_list' );
delete_transient( 'batimo_webchat_script' );

// Delete all webchat script transients (dynamic per channel).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_batimo_webchat_script_' ) . '%'
	)
);

// Remove debug log files created in uploads/batimo-logs.
$batimo_upload_dir = wp_upload_dir();
$batimo_log_dir    = trailingslashit( $batimo_upload_dir['basedir'] ) . 'batimo-logs';

$batimo_htaccess_file = $batimo_log_dir . '/.htaccess';
if ( file_exists( $batimo_htaccess_file ) ) {
	wp_delete_file( $batimo_htaccess_file );
}

$batimo_log_file = $batimo_log_dir . '/debug.log';
if ( file_exists( $batimo_log_file ) ) {
	wp_delete_file( $batimo_log_file );
}

$batimo_old_log_file = $batimo_log_dir . '/debug.log.old';
if ( file_exists( $batimo_old_log_file ) ) {
	wp_delete_file( $batimo_old_log_file );
}

$batimo_index_file = $batimo_log_dir . '/index.php';
if ( file_exists( $batimo_index_file ) ) {
	wp_delete_file( $batimo_index_file );
}

if ( is_dir( $batimo_log_dir ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	rmdir( $batimo_log_dir );
}
