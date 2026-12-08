<?php
/**
 * Uninstall handler for ABCode Cache Warmer.
 *
 * Removes every option the plugin creates. The plugin stores no custom tables,
 * no post meta and no files, so this is the whole footprint.
 *
 * @package abcode-cache-warmer
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$abcw_options = [
    'abcw_settings',
    'abcw_server_profile',
    'abcw_last_run',
    'abcw_session',
    'abcw_session_log',
    'abcw_session_urls',
    'abcw_stop_flag',
    'abcw_batch_lock',
    'abcw_auto_last',
    'abcw_auto_reason',
    'abcw_page_queue',
    'abcw_last_page_warm',
    'abcw_sentinels',
    'abcw_version',
    'abcw_last_results',
    'abcw_results_buffer',
    'abcw_run_log',
];

$abcw_hooks = [
    'abcw_scheduled_warm',
    'abcw_continue_run',
    'abcw_auto_warm',
    'abcw_warm_pages',
    'abcw_watchdog',
    'abcw_warm_all_run',
];

foreach ($abcw_options as $abcw_option) {
    delete_option($abcw_option);
}

// Per-run results are stored one option per run (abcw_run_<id>, abcw_run_index).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of dynamically named options.
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'abcw\_run\_%' OR option_name = 'abcw_run_index'");

foreach ($abcw_hooks as $abcw_hook) {
    wp_unschedule_hook($abcw_hook);
}

// Multisite: clean each site in the network.
if (is_multisite()) {
    $abcw_sites = get_sites(['fields' => 'ids', 'number' => 0]);

    foreach ($abcw_sites as $abcw_site_id) {
        switch_to_blog($abcw_site_id);

        foreach ($abcw_options as $abcw_option) {
            delete_option($abcw_option);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of dynamically named options.
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'abcw\_run\_%' OR option_name = 'abcw_run_index'");

        foreach ($abcw_hooks as $abcw_hook) {
            wp_unschedule_hook($abcw_hook);
        }

        restore_current_blog();
    }
}
