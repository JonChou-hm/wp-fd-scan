<?php
/**
 * WordPress uninstall cleanup.
 *
 * WordPress only supports one uninstall handler, so cleanup is centralized here.
 */

defined('ABSPATH') || exit;

if (!function_exists('pbggl_delete_matching_files')) {
    /**
     * Delete files that match a strict pattern inside a known upload subfolder.
     *
     * @param string $directory Absolute directory path.
     * @param string $pattern   Glob pattern for files inside the directory.
     */
    function pbggl_delete_matching_files($directory, $pattern) {
        if (!is_string($directory) || !is_dir($directory) || !is_string($pattern) || '' === $pattern) {
            return;
        }

        $directory = untrailingslashit($directory);
        $files     = glob($directory . DIRECTORY_SEPARATOR . $pattern);

        if (is_array($files)) {
            foreach ($files as $file) {
                if (
                    is_string($file)
                    && 0 === strpos($file, $directory . DIRECTORY_SEPARATOR)
                    && is_file($file)
                ) {
                    wp_delete_file($file);
                }
            }
        }

        if (function_exists('pbggl_delete_directory')) {
            pbggl_delete_directory($directory);
        }
    }
}

if (!function_exists('pbggl_uninstall_cleanup')) {
    /**
     * Clean scheduled tasks and, when configured, remove plugin data.
     */
    function pbggl_uninstall_cleanup() {
        // Always remove scheduled tasks.
        wp_clear_scheduled_hook('pbggl_refresh_scripts');
        wp_clear_scheduled_hook('pbggl_health_check');
        wp_clear_scheduled_hook('pbggl_audience_cron');
        wp_clear_scheduled_hook('pbggl_feed_cron');
        wp_clear_scheduled_hook('pbggl_purge_logs');
        wp_clear_scheduled_hook('pbggl_server_event_retry');
        wp_clear_scheduled_hook('pbggl_server_event_retry_now');
        wp_clear_scheduled_hook('pbggl_free_feed_batch');
        wp_clear_scheduled_hook('pbggl_free_audience_batch');
        wp_clear_scheduled_hook('pbggl_catalog_scan_batch');
        wp_clear_scheduled_hook('pbggl_catalog_advanced_monitor');

        // Support bearer credentials should never remain after the plugin is removed.
        delete_option('pbggl_support_auth');
        delete_option('pbggl_support_auth_refresh_lock');
        if (function_exists('delete_metadata')) {
            delete_metadata('user', 0, 'pbggl_support_pending_request_id', '', true);
        }

        $settings  = get_option('pbggl_settings', []);
        $keep_data = true;

        if (is_array($settings) && array_key_exists('keep_data_on_uninstall', $settings)) {
            $keep_data = (int) $settings['keep_data_on_uninstall'] === 1;
        }

        if ($keep_data) {
            return;
        }

        // Remove current options.
        delete_option('pbggl_settings');
        delete_option('pbggl_local_scripts_last_refresh');
        delete_option('pbggl_event_log');
        delete_option('pbggl_product_stats');
        delete_option('pbggl_last_purchase_ts');
        delete_option('pbggl_last_health_alert_ts');
        delete_option('pbggl_conflict_report');
        delete_option('pbggl_db_version');
        delete_option('pbggl_migration_version');
        delete_option('pbggl_audience_checkout_default_fixed');
        delete_option('pbggl_audience_segments');
        delete_option('pbggl_audience_free_token');
        delete_option('pbggl_audience_free_job');
        delete_option('pbggl_audience_free_segment_migrated');
        delete_option('pbggl_feeds');
        delete_option('pbggl_feed_free_token');
        delete_option('pbggl_feed_functions');
        delete_option('pbggl_category_map');
        delete_option('pbggl_feed_jobs');
        delete_option('pbggl_feed_locks');
        delete_option('pbggl_server_event_queue');
        delete_option('pbggl_schema_version');
        delete_option('pbggl_health_result');
        delete_option('pbggl_health_history');
        delete_option('pbggl_catalog_health_job');
        delete_option('pbggl_last_catalog_health_alert');
        delete_option('pbggl_campaign_ad_costs');
        delete_option('pbggl_value_counters');
        delete_option('pbggl_trial_local_state');
        delete_option('pbggl_last_migration_snapshot');
        delete_site_option('pbggl_agency_templates');

        global $wpdb;

        $events_table = $wpdb->prefix . 'pbggl_events';
        if (preg_match('/^[A-Za-z0-9_]+$/', $events_table)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the validated WordPress table prefix and a fixed suffix.
            $wpdb->query("DROP TABLE IF EXISTS {$events_table}");
        }
        foreach (['observations', 'catalog_health', 'migration_snapshots', 'audience_rows', 'server_events'] as $suffix) {
            $table = $wpdb->prefix . 'pbggl_' . $suffix;
            if (preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated prefix and fixed suffix.
                $wpdb->query("DROP TABLE IF EXISTS {$table}");
            }
        }

        $upload_dir = wp_upload_dir(null, false);
        if (empty($upload_dir['basedir'])) {
            return;
        }

        $base = trailingslashit($upload_dir['basedir']);

        pbggl_delete_matching_files($base . 'pbggl-cache', 'gtm-*.js');
        pbggl_delete_matching_files($base . 'pluginbros-audiences', '*.csv');
        pbggl_delete_matching_files($base . 'pluginbros-feeds', '*.xml');

        $legacy_dir = $base . 'pbggl';
        if (is_dir($legacy_dir)) {
            $legacy_files = [
                $legacy_dir . '/gtm.js',
                $legacy_dir . '/gtm.js.etag',
                $legacy_dir . '/gtm.js.updated',
            ];

            foreach ($legacy_files as $file) {
                if (is_string($file) && 0 === strpos($file, $legacy_dir . '/') && file_exists($file)) {
                    wp_delete_file($file);
                }
            }

            if (function_exists('pbggl_delete_directory')) {
                pbggl_delete_directory($legacy_dir);
            }
        }
    }
}
