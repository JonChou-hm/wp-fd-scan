<?php
/**
 * Plugin Uninstall Handler
 * 
 * This file is executed when the WideAccess plugin is deleted from WordPress.
 * It performs complete cleanup of all plugin data.
 * 
 * Reference: https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/
 */

// If uninstall.php is not called by WordPress, die
if (!defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

// Get all settings keys before dropping the table to clear their cache
$wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';

// Get license key before dropping the table to deactivate license via API
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names cannot be placeholders
$wideaccess_license_key = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM " . esc_sql($wideaccess_table_name) . " WHERE setting_key = %s", 'wideaccess_license_key'));

// Deactivate license via API if license key exists
if (!empty($wideaccess_license_key)) {
    // Define API host if not already defined
    if (!defined('WIDEACCESS_API_HOST')) {
        define('WIDEACCESS_API_HOST', 'https://api.wideaccess.ca');
    }
    $wideaccess_license_api_base = WIDEACCESS_API_HOST . '/api/license';
    
    // Build deactivate URL with license key parameter
    $wideaccess_deactivate_url = $wideaccess_license_api_base . '/deactivate?licenseKey=' . urlencode($wideaccess_license_key);
    
    // Call API to deactivate license
    wp_remote_post($wideaccess_deactivate_url, [
        'timeout' => 10,
        'method' => 'POST'
    ]);
    // Note: We don't check the response - we proceed with cleanup regardless of API call success
}

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names cannot be placeholders
$wideaccess_rows = $wpdb->get_results("SELECT setting_key FROM " . esc_sql($wideaccess_table_name), ARRAY_A);

// Clear all cached settings before dropping the table
if ($wideaccess_rows) {
    foreach ($wideaccess_rows as $wideaccess_row) {
        $wideaccess_cache_key = 'wideaccess_setting_' . $wideaccess_row['setting_key'];
        wp_cache_delete($wideaccess_cache_key, 'wideaccess_settings');
    }
}
// Clear the all_settings cache entry
wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');

// Drop custom database table
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names cannot be placeholders
$wpdb->query("DROP TABLE IF EXISTS " . esc_sql($wideaccess_table_name));

// Delete options from wp_options table
delete_option('wideaccess_db_version');

// For site options in Multisite
delete_site_option('wideaccess_db_version');

// Clear all scheduled cron jobs
wp_clear_scheduled_hook('wideaccess_daily_license_check');
wp_clear_scheduled_hook('wideaccess_recurring_license_check');
wp_clear_scheduled_hook('wideaccess_minute_license_check');

// Clear all transients
delete_transient('wideaccess_license_valid');
delete_transient('wideaccess_license_data');

