<?php
/**
 * DominoPost Uninstall
 *
 * This file is called when the plugin is deleted from the WordPress admin.
 *
 * @package DominoPost
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Track uninstall event if user consented
if (get_option('dominopost_insights_consent') === 'yes') {
    $api_url = 'https://dominopress.com/api/woocommerce/events';
    global $wp_version;
    $theme = wp_get_theme();

    $data = [
        'site_url' => (string) get_site_url(),
        'date' => (string) current_time('mysql'),
        'plugin_slug' => 'dominopost',
        'plugin_version' => defined('DOMINOPOST_VERSION') ? DOMINOPOST_VERSION : '3.0.0',
        'event_type' => 'delete',
        'wp_version' => (string) $wp_version,
        'email'=> get_option('admin_email'),
        'country' => (string) get_option('woocommerce_default_country', ''),
        'meta' => [
            'theme' => $theme->get('Name') . ' ' . $theme->get('Version'),
            'server' => isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '',
            'php_version' => PHP_VERSION,
            'memory_limit' => ini_get('memory_limit'),
            'is_ecommerce' => class_exists('WooCommerce'),
        ]
    ];

    wp_remote_post($api_url, [
        'method' => 'POST',
        'timeout' => 15,
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer z1yN6YtKp3dQw8VhR2cU9mlb7XjA4DFMG0He9qPiDoSrTuWvYlZkBnCfDgEhJiY5',
        ],
        'body' => wp_json_encode($data),
        'blocking' => true,
    ]);
}

// Clean up options
delete_option('dominopost_daily_usage');
delete_option('dominopost_ai_options');
delete_option('dominopost_insights_consent');
delete_option('dominopost_install_event_sent');
delete_option('dominopost_version_tracked');
delete_option('dominopost_just_activated');
delete_option('dominopost_general_options');
delete_option('dominopost_related_posts_options');
delete_option('dominopost_update_reminder_options');
delete_option('dominopost_find_replace_options');
delete_option('dominopost_meta_box_options');
delete_option('dominopost_sitemap_options');

// SEO Suite: options + redirect / 404 tables (post meta is intentionally kept)
delete_option('dominopost_seo_options');
delete_option('dominopost_seo_db_version');
delete_transient('dominopost_seo_regex_rules');
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}dominopost_redirects");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}dominopost_404_log");
