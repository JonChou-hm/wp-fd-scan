<?php
/**
 * Uninstall file for Mira LLM Optimizer
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
 * phpcs:disable WordPress.DB.DirectDatabaseQuery
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Clear scheduled hooks
wp_clear_scheduled_hook('mirallmopt_update_file_cron');
wp_clear_scheduled_hook('mirallmopt_scheduled_update');

// Clear admin verification transients
delete_transient('mirallmopt_url_status');
delete_transient('mirallmopt_robots_verified');

global $wpdb;

// Delete custom cache table
$mirallmopt_table_name = esc_sql($wpdb->prefix . 'mirallmopt_cache');
$wpdb->query($wpdb->prepare("DROP TABLE IF EXISTS %i", $mirallmopt_table_name));

// Delete options (includes v1 and v2 keys)
$mirallmopt_options_to_delete = [
    'mirallmopt_generator_settings',
    'mirallmopt_schema_version',
    'mirallmopt_baseline_scan',
    'mirallmopt_add_to_robots',
    'mirallmopt_local_log',
    'mirallmopt_bot_hits_today',
    'mirallmopt_pending_initial_generation',
    'mirallmopt_flush_rewrite_rules',
];
foreach ( $mirallmopt_options_to_delete as $mirallmopt_option ) {
    delete_option( $mirallmopt_option );
    delete_site_option( $mirallmopt_option );
}

// Clean up uploads copies
$mirallmopt_siteurl = get_option('siteurl');
if ($mirallmopt_siteurl) {
    $domain = wp_parse_url($mirallmopt_siteurl, PHP_URL_HOST);
    if ($domain) {
        $mirallmopt_upload_dir = wp_upload_dir();
        $mirallmopt_basedir = $mirallmopt_upload_dir['basedir'] . '/mirallmopt';
        
        $mirallmopt_files_to_delete = [
            $mirallmopt_basedir . '/' . $domain . '.llms.txt',
            $mirallmopt_basedir . '/' . $domain . '.temp.llms.txt',
            $mirallmopt_basedir . '/' . $domain . '.llms-full.txt',
            $mirallmopt_basedir . '/' . $domain . '.temp.llms-full.txt'
        ];
        
        foreach ($mirallmopt_files_to_delete as $mirallmopt_file) {
            if (file_exists($mirallmopt_file)) {
                wp_delete_file($mirallmopt_file);
            }
        }
    }
}

