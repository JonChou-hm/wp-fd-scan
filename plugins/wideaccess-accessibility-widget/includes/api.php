<?php
/**
 * REST API endpoints for WideAccess plugin.
 *
 * Exposes a public endpoint to fetch all saved plugin settings from the
 * database. The endpoint is intended for the front-end widget to initialize
 * with the site's configured options.
 *
 * Route: /wp-json/wideaccess/v1/settings
 * Method: GET
 * Auth: Public (permission_callback returns true)
 * Response: Associative array of setting_key => setting_value
 */
if (!defined('ABSPATH')) exit;

add_action('rest_api_init', function() {
    // Register settings endpoint: returns all settings as key/value pairs
    register_rest_route('wideaccess/v1', '/settings', [
        'methods' => 'GET',
        'callback' => function($request) {
            // Try to get from cache first
            $cache_key = 'wideaccess_all_settings';
            $cached_settings = wp_cache_get($cache_key, 'wideaccess_settings');
            
            if ($cached_settings !== false) {
                return $cached_settings;
            }
            
            // Not in cache, query database
            global $wpdb;
            $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names cannot be placeholders
            $rows = $wpdb->get_results("SELECT setting_key, setting_value FROM " . esc_sql($wideaccess_table_name), OBJECT_K);
            $settings = [];
            foreach ($rows as $key => $row) {
                $settings[$key] = $row->setting_value;
            }
            
            // Cache the entire settings array for 1 hour
            wp_cache_set($cache_key, $settings, 'wideaccess_settings', 3600);
            
            return $settings;
        },
        // intended to be public
        'permission_callback' => '__return_true'
    ]);
});
