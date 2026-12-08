<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Only drop the table and settings if Pro isn't also installed — removing Free
// shouldn't delete data Pro's own extended copy of the same table still owns.
if ( ! file_exists( WP_PLUGIN_DIR . '/wpsp-stock-return-alert-pro/wpsp-stock-return-alert-pro.php' ) ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'wpsp_stock_return_alert_optins' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table.
	delete_option( 'wpsp_stock_return_alert_settings' );
}

// This plugin's own pending send batch and notice (Pro uses its own hook name).
wp_unschedule_hook( 'wpsp_stock_return_alert/send_notifications' );
wp_unschedule_hook( 'wpsp_stock_return_alert/daily_purge' );
delete_option( 'wpsp_stock_return_alert_db_version' );

// Rate-limit counters, confirmation-email counters and confirmation-resend markers are named after a hash or an id, so they can only be removed by prefix.
foreach ( array( 'rl_', 'ce_', 'resend_' ) as $wpsp_stock_return_alert_kind ) {
	$wpsp_stock_return_alert_like_a = $wpdb->esc_like( '_transient_wpsp_stock_return_alert_' . $wpsp_stock_return_alert_kind ) . '%';
	$wpsp_stock_return_alert_like_b = $wpdb->esc_like( '_transient_timeout_wpsp_stock_return_alert_' . $wpsp_stock_return_alert_kind ) . '%';
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpsp_stock_return_alert_like_a, $wpsp_stock_return_alert_like_b ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removing the plugin's own transients by prefix.
}
