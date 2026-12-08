<?php
/**
 * Uninstall Web Analytics (Webnalytics)
 *
 * By default, Webnalytics removes its options and custom tables on uninstall.
 * To keep data, add this to wp-config.php:
 * define('WEBNALYTICS_KEEP_DATA', true);
 *
 * @package webnalytics
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
  exit;
}

if (defined('WEBNALYTICS_KEEP_DATA') && WEBNALYTICS_KEEP_DATA) {
  return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup queries.

// Options
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'webnalytics_v3_%'");

// Custom tables
$webnalytics_tables = [
  $wpdb->prefix . 'webnalytics_v3_events',
  $wpdb->prefix . 'webnalytics_v3_sessions',
  $wpdb->prefix . 'webnalytics_v3_visitors',
  $wpdb->prefix . 'webnalytics_v3_pages_dim',
  $wpdb->prefix . 'webnalytics_v3_flow_edges',
  $wpdb->prefix . 'webnalytics_v3_clicks',
];

foreach ($webnalytics_tables as $webnalytics_table) {
  $wpdb->query("DROP TABLE IF EXISTS {$webnalytics_table}");
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
