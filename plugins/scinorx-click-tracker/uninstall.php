<?php
/**
 * Uninstall cleanup.
 *
 * @package ClickTrackerByScinorx
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$scxct_settings = get_option('scxct_settings', array());

if (is_array($scxct_settings) && !empty($scxct_settings['delete_on_uninstall'])) {
    global $wpdb;

    $scxct_table_name = esc_sql($wpdb->prefix . 'scxct_clicks');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Optional uninstall cleanup for plugin-owned custom table.
    $wpdb->query("DROP TABLE IF EXISTS {$scxct_table_name}");

    delete_option('scxct_settings');
    delete_option('scxct_db_version');
}
