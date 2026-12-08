<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Retrieve settings to check if data cleanup is enabled.
$clsm_settings_opt = get_option( 'clsm_settings', array() );
$clsm_delete_data = isset( $clsm_settings_opt['delete_data_on_uninstall'] ) ? (bool) $clsm_settings_opt['delete_data_on_uninstall'] : false;

if ( $clsm_delete_data ) {
	global $wpdb;

	// Drop custom database tables.
	$clsm_tables = array(
		'clsm_cron_log',
		'clsm_error_log',
		'clsm_activity_log',
		'clsm_alert_log',
	);

	foreach ( $clsm_tables as $clsm_table ) {
		$clsm_table_name = $wpdb->prefix . $clsm_table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "DROP TABLE IF EXISTS " . esc_sql( $clsm_table_name ) );
	}

	// Delete options.
	delete_option( 'clsm_settings' );
	delete_option( 'clsm_alert_rules' );
	delete_option( 'clsm_db_version' );

	// Clear scheduled crons.
	wp_clear_scheduled_hook( 'clsm_daily_cleanup' );
	wp_clear_scheduled_hook( 'clsm_cron_watch' );
	wp_clear_scheduled_hook( 'clsm_digest_dispatch' );
}



