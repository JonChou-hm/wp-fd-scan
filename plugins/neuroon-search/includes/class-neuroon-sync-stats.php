<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Sync_Stats {

    public static function get_sync_stats() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $stats = $wpdb->get_row(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'SYNCED' THEN 1 ELSE 0 END) as synced,
                SUM(CASE WHEN status = 'ERROR' THEN 1 ELSE 0 END) as error,
                SUM(CASE WHEN status = 'SYNCING' THEN 1 ELSE 0 END) as syncing,
                SUM(CASE WHEN status = 'PENDING_DELETE' THEN 1 ELSE 0 END) as pending_delete,
                SUM(CASE WHEN status = 'ERROR_DELETE' THEN 1 ELSE 0 END) as error_delete,
                SUM(CASE WHEN status = 'NOT_SYNCED' THEN 1 ELSE 0 END) as not_synced,
                SUM(CASE WHEN status = 'PENDING' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'PROCESSING' THEN 1 ELSE 0 END) as processing,
                SUM(CASE WHEN status = 'FAILED' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN has_changes = 1 THEN 1 ELSE 0 END) as has_changes,
                SUM(CASE WHEN status IN ('SYNCED', 'SYNCING') OR last_synced_at IS NOT NULL THEN 1 ELSE 0 END) as ever_sent,
                SUM(CASE WHEN status IN ('PENDING', 'SYNCING', 'PROCESSING') AND last_synced_at IS NOT NULL THEN 1 ELSE 0 END) as queued_ever_sent,
                SUM(CASE WHEN status = 'SYNCED' OR (status IN ('ERROR', 'PENDING', 'SYNCING', 'PROCESSING') AND last_synced_at IS NOT NULL) THEN 1 ELSE 0 END) as sent
            FROM {$wpdb->prefix}neuroon_product_sync"
        );
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if (!$stats) {
            return array(
                'total' => 0,
                'syncing' => 0,
                'synced' => 0,
                'error' => 0,
                'has_changes' => 0,
                'pending_delete' => 0,
                'error_delete' => 0,
                'not_synced' => 0,
                'pending' => 0,
                'processing' => 0,
                'failed' => 0,
                'queued' => 0,
                'ever_sent' => 0,
                'queued_ever_sent' => 0,
                'sent' => 0,
            );
        }

        return array(
            'total' => (int) $stats->total,
            'syncing' => (int) $stats->syncing,
            'synced' => (int) $stats->synced,
            'error' => (int) $stats->error,
            'has_changes' => (int) $stats->has_changes,
            'pending_delete' => (int) $stats->pending_delete,
            'error_delete' => (int) $stats->error_delete,
            'not_synced' => (int) $stats->not_synced,
            'pending' => (int) $stats->pending,
            'processing' => (int) $stats->processing,
            'failed' => (int) $stats->failed,
            'queued' => (int) $stats->pending + (int) $stats->syncing + (int) $stats->processing,
            'ever_sent' => (int) ($stats->ever_sent ?? 0),
            'queued_ever_sent' => (int) ($stats->queued_ever_sent ?? 0),
            'sent' => (int) ($stats->sent ?? 0),
        );
    }

    public static function resending_note($queued_again) {
        $queued_again = (int) $queued_again;
        if ($queued_again <= 0) {
            return '';
        }

        return sprintf(
            /* translators: %s: number of products Neuroon is updating, already sent before */
            _n('Updating %s product', 'Updating %s products', $queued_again, 'neuroon-search'),
            number_format_i18n($queued_again)
        );
    }

    public static function count_untracked_syncable() {
        global $wpdb;
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $count = $wpdb->get_var(
            "SELECT COUNT(*)
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->prefix}neuroon_product_sync s ON s.product_id = p.ID
             LEFT JOIN {$wpdb->posts} parent_p
               ON p.post_type = 'product_variation' AND p.post_parent = parent_p.ID
             WHERE (s.product_id IS NULL OR s.status = 'NOT_SYNCED')
               AND p.post_status = 'publish'
               AND p.post_password = ''
               AND p.post_type IN ('product', 'product_variation')
               AND (
                   p.post_type = 'product'
                   OR (parent_p.ID IS NOT NULL AND parent_p.post_status = 'publish' AND parent_p.post_password = '')
               )"
        );
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $count;
    }

    public static function queue_size() {
        $stats = self::get_sync_stats();
        return (int) $stats['queued'] + self::count_untracked_syncable();
    }

    public static function count_by_status($status = null) {
        if ($status !== null && !is_string($status)) {
            return 0;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        if ($status === null) {
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}neuroon_product_sync");
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            return (int) $count;
        }

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT COUNT(*) FROM {$wpdb->prefix}neuroon_product_sync WHERE status = %s",
            $status
        ));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return (int) $count;
    }

    public static function count_with_variations() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $stats = $wpdb->get_row(
            "SELECT
                SUM(CASE WHEN is_variation = 0 THEN 1 ELSE 0 END) as products_total,
                SUM(CASE WHEN is_variation = 1 THEN 1 ELSE 0 END) as variations_total,
                SUM(CASE WHEN is_variation = 0 AND status = 'SYNCED' THEN 1 ELSE 0 END) as products_synced,
                SUM(CASE WHEN is_variation = 1 AND status = 'SYNCED' THEN 1 ELSE 0 END) as variations_synced,
                SUM(CASE WHEN is_variation = 0 AND status = 'ERROR' THEN 1 ELSE 0 END) as products_error,
                SUM(CASE WHEN is_variation = 1 AND status = 'ERROR' THEN 1 ELSE 0 END) as variations_error,
                SUM(CASE WHEN is_variation = 0 AND has_changes = 1 THEN 1 ELSE 0 END) as products_changed,
                SUM(CASE WHEN is_variation = 1 AND has_changes = 1 THEN 1 ELSE 0 END) as variations_changed,
                COUNT(*) as total
            FROM {$wpdb->prefix}neuroon_product_sync"
        );
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if (!$stats) {
            return array(
                'products_total' => 0,
                'variations_total' => 0,
                'products_synced' => 0,
                'variations_synced' => 0,
                'products_error' => 0,
                'variations_error' => 0,
                'products_changed' => 0,
                'variations_changed' => 0,
                'total' => 0,
            );
        }

        return array(
            'products_total' => (int) $stats->products_total,
            'variations_total' => (int) $stats->variations_total,
            'products_synced' => (int) $stats->products_synced,
            'variations_synced' => (int) $stats->variations_synced,
            'products_error' => (int) $stats->products_error,
            'variations_error' => (int) $stats->variations_error,
            'products_changed' => (int) $stats->products_changed,
            'variations_changed' => (int) $stats->variations_changed,
            'total' => (int) $stats->total,
        );
    }

    public static function get_total_synced_count() {
        return self::count_by_status(null);
    }

    public static function get_products_with_changes($limit = 100) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_col($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT product_id FROM {$wpdb->prefix}neuroon_product_sync WHERE has_changes = 1 AND status IN ('SYNCED', 'ERROR') ORDER BY last_modified_at ASC, product_id ASC LIMIT %d",
            $limit
        ));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function get_products_modified_since_last_sync($limit = null) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        if ($limit === null) {
            $limit = Neuroon_Constants::MAX_PER_PAGE;
        }

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->prefix}neuroon_product_sync s ON p.ID = s.product_id
             WHERE p.post_type IN ('product', 'product_variation')
               AND p.post_status = 'publish'
               AND s.status = 'SYNCED'
               AND s.has_changes = 0
               AND s.last_synced_at IS NOT NULL
               AND p.post_modified_gmt > s.last_synced_at
             ORDER BY p.post_modified_gmt DESC
             LIMIT %d",
            $limit
        ));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_persistent_errors($limit = 100) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_col($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT product_id FROM {$wpdb->prefix}neuroon_product_sync
             WHERE status = 'ERROR'
             AND retry_count < 3
             ORDER BY (last_retry_at IS NULL) DESC, last_retry_at ASC, product_id ASC
             LIMIT %d",
            $limit
        ));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function get_last_error_message() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT error_message FROM {$wpdb->prefix}neuroon_product_sync WHERE status = %s AND error_message IS NOT NULL ORDER BY last_modified_at DESC LIMIT 1",
            'ERROR'
        ) );
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function get_error_products($limit = 50, $offset = 0) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results($wpdb->prepare(
            "SELECT product_id, error_message, retry_count, last_retry_at
             FROM {$wpdb->prefix}neuroon_product_sync
             WHERE status = %s
             ORDER BY last_retry_at DESC, product_id DESC
             LIMIT %d OFFSET %d",
            'ERROR',
            $limit,
            $offset
        ));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function retry_all_errors() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->query(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
                "UPDATE {$wpdb->prefix}neuroon_product_sync SET status = 'PENDING', retry_count = 0, error_message = NULL, last_retry_at = NULL WHERE status = %s",
                'ERROR'
            )
        );
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return $count !== false ? $count : 0;
    }

    public static function reset_sync_blocks() {
        delete_transient('neuroon_autosync_circuit_open');
        delete_transient('neuroon_autosync_circuit_ttl');
        delete_option('neuroon_autosync_consecutive_batch_failures');

        $api_key = function_exists('neuroon_get_api_key') ? neuroon_get_api_key() : '';
        if (!empty($api_key)) {
            delete_transient('neuroon_shop_info_' . md5($api_key));
        }

        if (class_exists('Neuroon_Rate_Limit_Handler')) {
            Neuroon_Rate_Limit_Handler::clear_all_rate_limits();
        }
    }

    public static function is_sync_in_progress() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $count = $wpdb->get_var(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT COUNT(*) FROM {$wpdb->prefix}neuroon_product_sync WHERE status = 'SYNCING'"
        );
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return (int) $count > 0;
    }

    public static function count_stuck_syncing($timeout_minutes = 15) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        $cutoff_time = gmdate('Y-m-d H:i:s', strtotime("-{$timeout_minutes} minutes"));

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT COUNT(*) FROM {$wpdb->prefix}neuroon_product_sync
             WHERE status = 'SYNCING'
             AND last_modified_at < %s",
            $cutoff_time
        ));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return (int) $count;
    }

    public static function recover_stuck_syncing($timeout_minutes = 15) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';

        $cutoff_time = gmdate('Y-m-d H:i:s', strtotime("-{$timeout_minutes} minutes"));
        $max_attempts = class_exists('Neuroon_Constants') ? Neuroon_Constants::MAX_RETRY_ATTEMPTS : 3;

        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE {$wpdb->prefix}neuroon_product_sync
             SET status = CASE WHEN sync_attempts + 1 >= %d THEN 'ERROR' ELSE 'PENDING' END,
                 has_changes = 0,
                 sync_attempts = sync_attempts + 1,
                 error_message = CASE WHEN sync_attempts + 1 >= %d THEN %s ELSE %s END
             WHERE status = 'SYNCING'
             AND last_modified_at < %s",
            $max_attempts,
            $max_attempts,
            __('Sync repeatedly interrupted; marked as error after retries.', 'neuroon-search'),
            __('Sync interrupted - retrying', 'neuroon-search'),
            $cutoff_time
        ));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        if ($updated > 0) {
            neuroon_log(sprintf(
                'Neuroon: Recovered %d products stuck in SYNCING status (timeout: %d minutes)',
                $updated,
                $timeout_minutes
            ));
        }

        return (int) $updated;
    }
}
