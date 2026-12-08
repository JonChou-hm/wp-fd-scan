<?php
/**
 * Removes Sync Failure Alerts's own table and options. Forminator data is never touched.
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Direct queries are required: Forminator's entry tables and this plugin's own
// table have no WordPress API, and monitoring must read fresh data, so results
// are deliberately not cached. Every query uses $wpdb->prepare() placeholders.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

global $wpdb;
$sync_failure_alerts_table = $wpdb->prefix . 'sync_failure_alerts_entries';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $sync_failure_alerts_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange

foreach ( array( 'sync_failure_alerts_settings', 'sync_failure_alerts_db_version', 'sync_failure_alerts_last_entry_id', 'sync_failure_alerts_health', 'sync_failure_alerts_lock', 'sync_failure_alerts_summary_last', 'sync_failure_alerts_forms_cache', 'sync_failure_alerts_activated_at' ) as $sync_failure_alerts_option ) {
	delete_option( $sync_failure_alerts_option );
}
wp_clear_scheduled_hook( 'sync_failure_alerts_scan' );
wp_clear_scheduled_hook( 'sync_failure_alerts_daily_summary' );
