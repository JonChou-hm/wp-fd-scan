<?php
/**
 * Uninstall script
 * 
 * Cleans up plugin data on uninstall
 * 
 * @package SFR_Analytics
 */

// If uninstall not called from WordPress, then exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Delete options
delete_option('sfran_version');
delete_option('sfran_retention_days');
delete_option('sfran_bot_retention_days');
delete_option('sfran_store_known_bots');
delete_option('sfran_last_cleanup');
delete_option('sfran_exclude_roles');
delete_option('sfran_exclude_ips');
delete_option('sfran_exclude_countries');
delete_option('sfran_session_timeout');
delete_option('sfran_anonymize_ip');
delete_option('sfran_respect_dnt');
delete_option('sfran_custom_sources');
delete_option('sfran_custom_mediums');

// Delete transients
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup, table name is safe
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_sfran_%'");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup, table name is safe
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_sfran_%'");

// Delete database tables
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup, custom tables
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}sfran_analytics");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup, custom tables
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}sfran_analytics_meta");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup, custom tables
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}sfran_analytics_buffer");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup, custom tables
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}sfran_campaigns");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup, custom tables
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}sfran_utm_links");

// Clear scheduled events
wp_clear_scheduled_hook('sfran_process_buffer');
wp_clear_scheduled_hook('sfran_cleanup_old_data');
