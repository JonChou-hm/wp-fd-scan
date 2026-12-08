<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Product_Sync_DB {

    const TABLE_NAME = 'neuroon_product_sync';
    const LOCKS_TABLE_NAME = 'neuroon_locks';
    const VERSION = Neuroon_Sync_Schema::VERSION;

    const DISCONNECT_MARKER = 'Disconnected. Previous status: ';

    const STATUSES_BEFORE_DISCONNECT = array(
        'SYNCED', 'ERROR', 'PENDING', 'SYNCING', 'PROCESSING', 'FAILED', 'DRIFT',
        'PENDING_DELETE', 'ERROR_DELETE', 'NOT_SYNCED',
    );

    const STATUSES_KEPT_OUT_OF_INDEX = array('PENDING_DELETE', 'ERROR_DELETE', 'NOT_SYNCED');

    private static $table_ensured = false;
    public static function ensure_table_exists() {
        if (self::$table_ensured) {
            return;
        }
        if (!Neuroon_Sync_Schema::table_exists()) {
            Neuroon_Sync_Schema::create_table();
            neuroon_log('Neuroon: Sync table was missing, recreated automatically.');
        } else {
            $stored_version = get_option('neuroon_product_sync_db_version', get_option('neuroon_db_version', '1.0.0'));
            if (version_compare($stored_version, self::VERSION, '<')) {
                Neuroon_Sync_Schema::create_table();
                update_option('neuroon_product_sync_db_version', self::VERSION);
                neuroon_log('Neuroon: DB schema upgraded from ' . $stored_version . ' to ' . self::VERSION);
            }
            delete_option('neuroon_db_version');
        }
        self::$table_ensured = true;
    }

    private static function log_db_error_if_any($operation, $product_id = 0) {
        global $wpdb;
        if (!empty($wpdb->last_error)) {
            $context = $product_id > 0 ? " (product_id: {$product_id})" : '';
            neuroon_log("Neuroon DB Error in {$operation}{$context}: " . $wpdb->last_error);
        }
    }

    public static function create_table() {
        Neuroon_Sync_Schema::create_table();
    }

    public static function table_exists() {
        return Neuroon_Sync_Schema::table_exists();
    }

    public static function create_locks_table() {
        global $wpdb;

        $table_name = $wpdb->prefix . self::LOCKS_TABLE_NAME;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            lock_name VARCHAR(64) NOT NULL,
            lock_holder VARCHAR(128) NOT NULL,
            acquired_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            PRIMARY KEY (lock_name),
            KEY idx_expires (expires_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    public static function locks_table_exists() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::LOCKS_TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function invalidate_count_cache() {
        delete_transient('neuroon_pending_count');
        delete_transient('neuroon_error_count');
    }

    public static function upsert_product($product_id, $status = 'PENDING', $error_message = null) {
        self::ensure_table_exists();
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        $now = gmdate('Y-m-d H:i:s');

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "INSERT INTO $table_name (product_id, status, last_modified_at, error_message, created_at)
             VALUES (%d, %s, %s, %s, %s)
             ON DUPLICATE KEY UPDATE
             status = IF(status = 'PENDING_DELETE', status, VALUES(status)),
             last_modified_at = VALUES(last_modified_at),
             error_message = VALUES(error_message)",
            $product_id,
            $status,
            $now,
            $error_message,
            $now
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        self::invalidate_count_cache();
    }

    public static function get_review_rows_after($after_id, $limit) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT product_id, status FROM $table_name WHERE status IN ('SYNCED', 'SYNCING') AND product_id > %d ORDER BY product_id ASC LIMIT %d",
            (int) $after_id,
            (int) $limit
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return (array) $rows;
    }

    public static function get_shop_created_at_candidates_after($after_id, $limit) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT product_id, status, error_message FROM $table_name WHERE status IN ('SYNCED', 'SYNCING', 'DISCONNECTED') AND product_id > %d ORDER BY product_id ASC LIMIT %d",
            (int) $after_id,
            (int) $limit
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        if ('' !== (string) $wpdb->last_error) {
            return false;
        }

        return (array) $rows;
    }

    public static function requeue_batch_rows(array $synced_ids, array $disconnected_ids) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        $synced_ids       = self::positive_ids($synced_ids);
        $disconnected_ids = self::positive_ids($disconnected_ids);
        $requeued         = 0;
        $rewritten        = 0;

        if (!empty($synced_ids)) {
            $placeholders = implode(',', array_fill(0, count($synced_ids), '%d'));

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $result = $wpdb->query($wpdb->prepare(
                "UPDATE $table_name SET status = 'PENDING' WHERE status = 'SYNCED' AND product_id IN ($placeholders)",
                ...$synced_ids
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

            if (false === $result) {
                return false;
            }
            $requeued = (int) $result;
        }

        if (!empty($disconnected_ids)) {
            $markers = array(
                self::disconnect_marker_for('PENDING'),
                self::disconnect_marker_for('SYNCED'),
                self::disconnect_marker_for('SYNCING'),
            );

            $placeholders = implode(',', array_fill(0, count($disconnected_ids), '%d'));

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $result = $wpdb->query($wpdb->prepare(
                "UPDATE $table_name SET error_message = %s WHERE status = 'DISCONNECTED' AND error_message IN (%s, %s) AND product_id IN ($placeholders)",
                ...array_merge($markers, $disconnected_ids)
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

            if (false === $result) {
                return false;
            }
            $rewritten = (int) $result;
        }

        self::log_db_error_if_any('requeue_batch_rows', 0);

        if ($requeued + $rewritten > 0) {
            self::invalidate_count_cache();
        }

        return array('requeued' => $requeued, 'rewritten' => $rewritten);
    }

    public static function disconnect_marker_for($status) {
        return self::DISCONNECT_MARKER . $status;
    }

    private static function positive_ids(array $ids) {
        return array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        })));
    }

    public static function get_product_status($product_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_row($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT * FROM $table_name WHERE product_id = %d",
            $product_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function was_ever_synced($row) {
        if (!$row) {
            return false;
        }
        if ($row->status === 'SYNCED' || $row->status === 'SYNCING') {
            return true;
        }
        return !empty($row->last_synced_at);
    }

    public static function get_products_by_status($status, $limit = 100, $only_ids = null) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // Optional filter: when $only_ids is a non-empty array of product
        // IDs, restrict the batch to that set. Used by the "Send selected"
        // bulk action so the queue drainer respects the user's selection
        // (previous behaviour drained the entire PENDING queue ordered by
        // last_modified_at ASC, ignoring which products the user picked).
        if (is_array($only_ids) && !empty($only_ids)) {
            $only_ids = array_map('intval', $only_ids);
            $placeholders = implode(',', array_fill(0, count($only_ids), '%d'));
            $args = array_merge(array($status), $only_ids, array($limit));
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table_name WHERE status = %s AND product_id IN ($placeholders) ORDER BY (last_synced_at IS NULL) DESC, COALESCE(parent_product_id, product_id) ASC, is_variation ASC, last_modified_at ASC, product_id ASC LIMIT %d",
                ...$args
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT * FROM $table_name WHERE status = %s ORDER BY (last_synced_at IS NULL) DESC, COALESCE(parent_product_id, product_id) ASC, is_variation ASC, last_modified_at ASC, product_id ASC LIMIT %d",
            $status,
            $limit
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function update_status($product_id, $status, $error_message = null) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if ($status === 'FAILED') {
            $status = 'ERROR';
        }

        if ($status === 'SYNCED') {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->query($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
                "UPDATE {$table_name}
                 SET status = 'SYNCED',
                     last_synced_at = %s,
                     has_changes = CASE WHEN claimed_at IS NOT NULL AND last_modified_at > claimed_at THEN has_changes ELSE 0 END,
                     claimed_at = NULL,
                     retry_count = 0,
                     last_retry_at = NULL,
                     error_message = NULL
                 WHERE product_id = %d
                 AND status != 'PENDING_DELETE'",
                gmdate('Y-m-d H:i:s'),
                $product_id
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            self::log_db_error_if_any('update_status:SYNCED', $product_id);
            self::invalidate_count_cache();
            return $result;
        }

        if ($status === 'ERROR') {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->query($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
                "UPDATE {$table_name}
                 SET status = 'ERROR',
                     sync_attempts = sync_attempts + 1,
                     retry_count = retry_count + 1,
                     last_retry_at = %s,
                     error_message = %s
                 WHERE product_id = %d
                 AND status != 'PENDING_DELETE'",
                gmdate('Y-m-d H:i:s'),
                $error_message,
                $product_id
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            self::log_db_error_if_any('update_status:ERROR', $product_id);
            self::invalidate_count_cache();
            return $result;
        }

        $protected_statuses = array('SYNCED', 'ERROR', 'SYNCING');
        $allow_overwrite = !in_array($status, $protected_statuses, true);

        if ($allow_overwrite) {
            $data = array('status' => $status);
            $format = array('%s');

            if ($error_message !== null) {
                $data['error_message'] = $error_message;
                $format[] = '%s';
            }

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->update(
                $table_name,
                $data,
                array('product_id' => $product_id),
                $format,
                array('%d')
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            self::log_db_error_if_any('update_status:' . $status, $product_id);
            self::invalidate_count_cache();
            return $result;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $sql = $wpdb->prepare(
            "UPDATE {$table_name}
             SET status = %s" . ($error_message !== null ? ", error_message = %s" : "") . "
             WHERE product_id = %d
             AND status != 'PENDING_DELETE'",
            $error_message !== null ? array($status, $error_message, $product_id) : array($status, $product_id)
        );
        // phpcs:enable

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $result = $wpdb->query($sql);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        self::log_db_error_if_any('update_status:' . $status, $product_id);
        self::invalidate_count_cache();
        return $result;
    }

    public static function mark_as_processing($product_ids) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if (empty($product_ids)) {
            return 0;
        }

        $ids_placeholder = implode(',', array_fill(0, count($product_ids), '%d'));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $result = $wpdb->query($wpdb->prepare(
            "UPDATE $table_name SET status = 'SYNCING', claimed_at = %s WHERE product_id IN ($ids_placeholder) AND status != 'PENDING_DELETE'",
            array_merge(array(gmdate('Y-m-d H:i:s')), array_map('intval', $product_ids))
        ));
        // phpcs:enable
        return $result;
    }

    public static function mark_as_syncing($product_ids) {
        return self::mark_as_processing($product_ids);
    }

    public static function release_claim($product_ids) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if (empty($product_ids)) {
            return 0;
        }

        $ids_placeholder = implode(',', array_fill(0, count($product_ids), '%d'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $result = $wpdb->query($wpdb->prepare(
            "UPDATE $table_name SET status = 'PENDING', claimed_at = NULL WHERE product_id IN ($ids_placeholder) AND status = 'SYNCING'",
            array_map('intval', $product_ids)
        ));
        // phpcs:enable
        self::log_db_error_if_any('release_claim');
        self::invalidate_count_cache();
        return $result !== false ? (int) $result : 0;
    }

    public static function count_by_status($status = null) {
        return Neuroon_Sync_Stats::count_by_status($status);
    }

    public static function count_untracked_syncable() {
        return Neuroon_Sync_Stats::count_untracked_syncable();
    }

    public static function queue_size() {
        return Neuroon_Sync_Stats::queue_size();
    }

    /**
     * Count rows whose product_id is in $ids AND status matches.
     * Used by the "selected" sync chain to know when its slice of the
     * queue is drained without scanning the whole table.
     */
    public static function count_selection_by_status(array $ids, $status) {
        if (empty($ids)) {
            return 0;
        }
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $ids = array_map('intval', $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $args = array_merge(array($status), $ids);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from prefix, IDs cast to int
            "SELECT COUNT(*) FROM $table_name WHERE status = %s AND product_id IN ($placeholders)",
            ...$args
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * True when any row in $ids is still PENDING / SYNCING / PROCESSING.
     * Lets the AJAX chain know whether to keep draining.
     */
    public static function count_selection_in_progress(array $ids) {
        if (empty($ids)) {
            return 0;
        }
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $ids = array_map('intval', $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE product_id IN ($placeholders) AND status IN ('PENDING','SYNCING','PROCESSING')",
            ...$ids
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    }

    public static function get_sync_stats() {
        self::ensure_table_exists();
        return Neuroon_Sync_Stats::get_sync_stats();
    }

    public static function get_products_with_changes($limit = 100) {
        return Neuroon_Sync_Stats::get_products_with_changes($limit);
    }

    public static function get_products_modified_since_last_sync($limit = null) {
        return Neuroon_Sync_Stats::get_products_modified_since_last_sync($limit);
    }

    public static function get_persistent_errors($limit = 100) {
        return Neuroon_Sync_Stats::get_persistent_errors($limit);
    }

    public static function set_has_changes($product_id, $has_changes) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->update(
            $table_name,
            array(
                'has_changes' => $has_changes ? 1 : 0,
                'last_modified_at' => gmdate('Y-m-d H:i:s'),
            ),
            array('product_id' => $product_id),
            array('%d', '%s'),
            array('%d')
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return $result !== false;
    }

    public static function get_product_row($product_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_row($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT * FROM $table_name WHERE product_id = %d",
            $product_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function increment_retry_count($product_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE $table_name
             SET retry_count = retry_count + 1,
                 last_retry_at = %s
             WHERE product_id = %d",
            gmdate('Y-m-d H:i:s'),
            $product_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        self::log_db_error_if_any('increment_retry_count', $product_id);
    }

    public static function increment_sync_attempts($product_id, $error_message = '') {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE $table_name
             SET sync_attempts = sync_attempts + 1,
                 error_message = %s,
                 last_modified_at = %s
             WHERE product_id = %d",
            $error_message,
            gmdate('Y-m-d H:i:s'),
            $product_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        self::log_db_error_if_any('increment_sync_attempts', $product_id);
    }

    public static function reset_retry_count($product_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table_name,
            array(
                'retry_count' => 0,
                'last_retry_at' => null
            ),
            array('product_id' => $product_id),
            array('%d', '%s'),
            array('%d')
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        self::log_db_error_if_any('reset_retry_count', $product_id);
    }

    public static function get_products_paginated($page = 1, $per_page = 50, $status_filter = null, $search = '', $category_id = 0, $orderby = 'last_sent', $order = 'desc') {
        return Neuroon_Sync_Display::get_products_paginated($page, $per_page, $status_filter, $search, $category_id, $orderby, $order);
    }

    public static function get_variations_for_display($parent_id) {
        return Neuroon_Sync_Display::get_variations_for_display($parent_id);
    }

    public static function count_with_variations() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
                SUM(CASE WHEN is_variation = 0 AND (status = 'SYNCED' OR (status IN ('ERROR', 'PENDING', 'SYNCING', 'PROCESSING') AND last_synced_at IS NOT NULL)) THEN 1 ELSE 0 END) as products_sent,
                SUM(CASE WHEN is_variation = 1 AND (status = 'SYNCED' OR (status IN ('ERROR', 'PENDING', 'SYNCING', 'PROCESSING') AND last_synced_at IS NOT NULL)) THEN 1 ELSE 0 END) as variations_sent,
                COUNT(*) as total
            FROM {$table_name}"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if (!$stats) {
            return array(
                'products_total' => 0,
                'variations_total' => 0,
                'products_synced' => 0,
                'variations_synced' => 0,
                'products_sent' => 0,
                'variations_sent' => 0,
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
            'products_sent' => (int) $stats->products_sent,
            'variations_sent' => (int) $stats->variations_sent,
            'products_error' => (int) $stats->products_error,
            'variations_error' => (int) $stats->variations_error,
            'products_changed' => (int) $stats->products_changed,
            'variations_changed' => (int) $stats->variations_changed,
            'total' => (int) $stats->total,
        );
    }

    public static function count_variations_for_product($parent_id) {
        return Neuroon_Sync_Display::count_variations_for_product($parent_id);
    }

    public static function delete_product($product_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(
            $table_name,
            array('product_id' => $product_id),
            array('%d')
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function clear_all() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("TRUNCATE TABLE $table_name");
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function update_wc_modified_timestamp($product_id, $timestamp_utc = null) {
        Neuroon_Sync_Drift::update_wc_modified_timestamp($product_id, $timestamp_utc);
    }

    public static function update_api_modified_timestamp($product_id, $timestamp_utc) {
        Neuroon_Sync_Drift::update_api_modified_timestamp($product_id, $timestamp_utc);
    }

    public static function update_drift_checked($product_id) {
        Neuroon_Sync_Drift::update_drift_checked($product_id);
    }

    public static function update_pre_sync_validated($product_id) {
        Neuroon_Sync_Drift::update_pre_sync_validated($product_id);
    }


    public static function get_products_for_drift_check($limit = 1000) {
        return Neuroon_Sync_Drift::get_products_for_drift_check($limit);
    }

    public static function mark_as_drift($product_id, $api_timestamp_utc = null) {
        Neuroon_Sync_Drift::mark_as_drift($product_id, $api_timestamp_utc);
    }

    public static function get_raw_neuroon_description($product_id) {
        return Neuroon_Sync_Description::get_raw_neuroon_description($product_id);
    }

    public static function get_auto_description($product_id, $max_length = 2000) {
        return Neuroon_Sync_Description::get_auto_description($product_id, $max_length);
    }

    public static function get_neuroon_description($product_id) {
        return Neuroon_Sync_Description::get_neuroon_description($product_id);
    }

    public static function set_neuroon_description($product_id, $description) {
        return Neuroon_Sync_Description::set_neuroon_description($product_id, $description);
    }

    public static function has_custom_description($product_id) {
        return Neuroon_Sync_Description::has_custom_description($product_id);
    }

    public static function recover_stuck_syncing($timeout_minutes = 15) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        $cutoff_time = gmdate('Y-m-d H:i:s', strtotime("-{$timeout_minutes} minutes"));
        $max_attempts = class_exists('Neuroon_Constants') ? Neuroon_Constants::MAX_RETRY_ATTEMPTS : 3;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE {$table_name}
             SET status = CASE WHEN sync_attempts + 1 >= %d THEN 'ERROR' ELSE 'PENDING' END,
                 has_changes = 0,
                 sync_attempts = sync_attempts + 1,
                 error_message = CASE WHEN sync_attempts + 1 >= %d THEN %s ELSE %s END
             WHERE status = 'SYNCING'
             AND COALESCE(claimed_at, last_modified_at) < %s",
            $max_attempts,
            $max_attempts,
            __('Sync repeatedly interrupted; marked as error after retries.', 'neuroon-search'),
            __('Sync interrupted - retrying', 'neuroon-search'),
            $cutoff_time
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        if ($updated > 0) {
            neuroon_log(sprintf(
                'Neuroon: Recovered %d products stuck in SYNCING status (timeout: %d minutes)',
                $updated,
                $timeout_minutes
            ));
        }

        return (int) $updated;
    }

    public static function count_stuck_syncing($timeout_minutes = 15) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        $cutoff_time = gmdate('Y-m-d H:i:s', strtotime("-{$timeout_minutes} minutes"));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT COUNT(*) FROM {$table_name}
             WHERE status = 'SYNCING'
             AND last_modified_at < %s",
            $cutoff_time
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return (int) $count;
    }

    public static function get_last_successful_sync_date() {
        return Neuroon_Sync_Drift::get_last_successful_sync_date();
    }

    public static function is_sync_in_progress() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $count = $wpdb->get_var(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT COUNT(*) FROM {$table_name} WHERE status = 'SYNCING'"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return (int) $count > 0;
    }

    public static function set_last_drift_detection_date($date_utc = null) {
        Neuroon_Sync_Drift::set_last_drift_detection_date($date_utc);
    }

    public static function get_last_drift_detection_date() {
        return Neuroon_Sync_Drift::get_last_drift_detection_date();
    }

    public static function get_ghost_product_ids($limit = 500) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_col($wpdb->prepare(
            "SELECT s.product_id
             FROM {$table_name} s
             LEFT JOIN {$wpdb->posts} p
               ON s.product_id = p.ID
               AND p.post_type IN ('product', 'product_variation')
             LEFT JOIN {$wpdb->posts} parent_p
               ON s.parent_product_id IS NOT NULL
               AND parent_p.ID = s.parent_product_id
               AND parent_p.post_type = 'product'
             WHERE s.status IN ('SYNCED', 'SYNCING', 'PENDING', 'ERROR')
             AND (
                 p.ID IS NULL
                 OR (s.is_variation = 1 AND s.parent_product_id IS NOT NULL AND parent_p.ID IS NULL)
             )
             LIMIT %d",
            $limit
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_unpublished_indexed_count() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from the WP table prefix, never user input
        return (int) $wpdb->get_var(
            "SELECT COUNT(*)
             FROM {$table_name} s
             INNER JOIN {$wpdb->posts} p
               ON s.product_id = p.ID
               AND p.post_type IN ('product', 'product_variation')
             LEFT JOIN {$wpdb->posts} parent_p
               ON s.is_variation = 1
               AND s.parent_product_id = parent_p.ID
               AND parent_p.post_type = 'product'
             WHERE (s.status IN ('SYNCED', 'SYNCING') OR s.last_synced_at IS NOT NULL)
               AND s.status NOT IN ('PENDING_DELETE', 'ERROR_DELETE', 'NOT_SYNCED')
               AND (
                   p.post_status <> 'publish'
                   OR p.post_password <> ''
                   OR (parent_p.ID IS NOT NULL AND (parent_p.post_status <> 'publish' OR parent_p.post_password <> ''))
               )"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_unpublished_indexed_ids($limit = 200) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from the WP table prefix, never user input
        return array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT s.product_id
             FROM {$table_name} s
             INNER JOIN {$wpdb->posts} p
               ON s.product_id = p.ID
               AND p.post_type IN ('product', 'product_variation')
             LEFT JOIN {$wpdb->posts} parent_p
               ON s.is_variation = 1
               AND s.parent_product_id = parent_p.ID
               AND parent_p.post_type = 'product'
             WHERE (s.status IN ('SYNCED', 'SYNCING') OR s.last_synced_at IS NOT NULL)
               AND s.status NOT IN ('PENDING_DELETE', 'ERROR_DELETE', 'NOT_SYNCED')
               AND (
                   p.post_status <> 'publish'
                   OR p.post_password <> ''
                   OR (parent_p.ID IS NOT NULL AND (parent_p.post_status <> 'publish' OR parent_p.post_password <> ''))
               )
             LIMIT %d",
            max(1, (int) $limit)
        )));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_unpublished_indexed_details($limit = 25, $offset = 0) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from the WP table prefix, never user input
        return $wpdb->get_results($wpdb->prepare(
            "SELECT s.product_id, s.is_variation, s.parent_product_id, s.last_synced_at,
                    p.post_status, p.post_title,
                    parent_p.post_status AS parent_post_status, parent_p.post_title AS parent_post_title
             FROM {$table_name} s
             INNER JOIN {$wpdb->posts} p
               ON s.product_id = p.ID
               AND p.post_type IN ('product', 'product_variation')
             LEFT JOIN {$wpdb->posts} parent_p
               ON s.is_variation = 1
               AND s.parent_product_id = parent_p.ID
               AND parent_p.post_type = 'product'
             WHERE (s.status IN ('SYNCED', 'SYNCING') OR s.last_synced_at IS NOT NULL)
               AND s.status NOT IN ('PENDING_DELETE', 'ERROR_DELETE', 'NOT_SYNCED')
               AND (
                   p.post_status <> 'publish'
                   OR p.post_password <> ''
                   OR (parent_p.ID IS NOT NULL AND (parent_p.post_status <> 'publish' OR parent_p.post_password <> ''))
               )
             ORDER BY s.last_synced_at DESC, s.product_id DESC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function filter_unpublished_synced_ids(array $ids) {
        if (empty($ids)) {
            return array();
        }
        global $wpdb;
        $ids = array_values(array_filter(array_map('absint', $ids)));
        if (empty($ids)) {
            return array();
        }
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from the WP table prefix, never user input
        $sql = "SELECT s.product_id FROM {$table_name} s
                INNER JOIN {$wpdb->posts} p
                  ON s.product_id = p.ID
                  AND p.post_type IN ('product','product_variation')
                LEFT JOIN {$wpdb->posts} parent_p
                  ON s.is_variation = 1
                  AND s.parent_product_id = parent_p.ID
                  AND parent_p.post_type = 'product'
                WHERE (s.status IN ('SYNCED', 'SYNCING') OR s.last_synced_at IS NOT NULL)
                  AND s.status NOT IN ('PENDING_DELETE', 'ERROR_DELETE', 'NOT_SYNCED')
                  AND (
                      p.post_status <> 'publish'
                      OR p.post_password <> ''
                      OR (parent_p.ID IS NOT NULL AND (parent_p.post_status <> 'publish' OR parent_p.post_password <> ''))
                  )
                  AND s.product_id IN ($placeholders)";
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- only the prefix-derived table name is interpolated; values bound via prepare()
        return $wpdb->get_col($wpdb->prepare($sql, $ids));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function get_ghost_product_details($limit = 500, $offset = 0) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from the WP table prefix, never user input
        return $wpdb->get_results($wpdb->prepare(
            "SELECT s.product_id, s.status, s.is_variation, s.parent_product_id, s.last_synced_at, s.last_modified_at, s.error_message
             FROM {$table_name} s
             LEFT JOIN {$wpdb->posts} p
               ON s.product_id = p.ID
               AND p.post_type IN ('product', 'product_variation')
             LEFT JOIN {$wpdb->posts} parent_p
               ON s.parent_product_id IS NOT NULL
               AND parent_p.ID = s.parent_product_id
               AND parent_p.post_type = 'product'
             WHERE s.status IN ('SYNCED', 'SYNCING', 'PENDING', 'ERROR')
             AND (
                 p.ID IS NULL
                 OR (s.is_variation = 1 AND s.parent_product_id IS NOT NULL AND parent_p.ID IS NULL)
             )
             ORDER BY s.last_synced_at DESC, s.product_id DESC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_untracked_product_ids($limit = 100) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID
             FROM {$wpdb->posts} p
             LEFT JOIN {$table_name} s ON p.ID = s.product_id
             LEFT JOIN {$wpdb->posts} parent_p
               ON p.post_type = 'product_variation'
               AND p.post_parent = parent_p.ID
               AND parent_p.post_type = 'product'
             WHERE p.post_type IN ('product', 'product_variation')
             AND p.post_status = 'publish'
             AND p.post_password = ''
             AND (s.product_id IS NULL OR s.status = 'NOT_SYNCED')
             AND (
                 p.post_type = 'product'
                 OR (parent_p.ID IS NOT NULL AND parent_p.post_status = 'publish' AND parent_p.post_password = '')
             )
             ORDER BY p.post_date ASC
             LIMIT %d",
            $limit
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_pending_product_ids($limit = 100) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_col($wpdb->prepare(
            "SELECT product_id
             FROM {$table_name}
             WHERE status IN ('PENDING', 'SYNCING')
             ORDER BY last_modified_at ASC, product_id ASC
             LIMIT %d",
            $limit
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_total_synced_count() {
        return self::count_by_status(null);
    }

    public static function is_reconciliation_pending() {
        if (get_option('neuroon_reconciliation_done', false)) {
            return false;
        }

        if (get_option('neuroon_reconciliation_discarded', false)) {
            return false;
        }

        $local_count = self::get_total_synced_count();
        if ($local_count > 0) {
            return false;
        }

        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-manager.php';
        }

        $shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
        if (!$shop_info || is_wp_error($shop_info)) {
            return false;
        }

        $neuroon_count = isset($shop_info['productsCount']) ? intval($shop_info['productsCount']) : 0;

        if ($neuroon_count === 0) {
            return false;
        }

        $first_detected = get_option('neuroon_reconciliation_first_detected', 0);

        if ($first_detected === 0) {
            update_option('neuroon_reconciliation_first_detected', time());
        } else {
            $hours_elapsed = (time() - $first_detected) / 3600;

            if ($hours_elapsed >= 24) {
                update_option('neuroon_reconciliation_discarded', true);
                delete_option('neuroon_reconciliation_first_detected');

                neuroon_log('Neuroon C.5: Reconciliation auto-discarded after 24 hours of inactivity. Auto-sync is now enabled.');

                return false;
            }
        }

        return true;
    }

    public static function insert_as_synced($product_id, $last_synced_at = null, $parent_product_id = null, $is_variation = false, $product_type = null) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if ($last_synced_at === null) {
            $last_synced_at = gmdate('Y-m-d H:i:s');
        }

        $data = array(
            'product_id'       => $product_id,
            'status'           => 'SYNCED',
            'has_changes'      => 0,
            'last_synced_at'   => $last_synced_at,
            'last_modified_at' => gmdate('Y-m-d H:i:s'),
            'is_variation'     => $is_variation ? 1 : 0,
        );
        $formats = array('%d', '%s', '%d', '%s', '%s', '%d');

        if ($parent_product_id !== null) {
            $data['parent_product_id'] = $parent_product_id;
            $formats[] = '%d';
        }

        if ($product_type !== null) {
            $data['product_type'] = $product_type;
            $formats[] = '%s';
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert($table_name, $data, $formats);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return $result !== false;
    }

    public static function mark_all_disconnected() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if (!self::table_exists()) {
            return 0;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $updated = $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE {$table_name}
             SET error_message = CONCAT(%s, status),
                 status = 'DISCONNECTED'
             WHERE status != 'DISCONNECTED'",
            self::DISCONNECT_MARKER
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ($updated > 0) {
            neuroon_log(sprintf(
                'Neuroon: Marked %d products as DISCONNECTED after shop unverification',
                $updated
            ));
        }

        return (int) $updated;
    }

    public static function status_before_disconnect($marker) {
        if (!is_string($marker) || strpos($marker, self::DISCONNECT_MARKER) !== 0) {
            return null;
        }

        $previous = substr($marker, strlen(self::DISCONNECT_MARKER));

        return in_array($previous, self::STATUSES_BEFORE_DISCONNECT, true) ? $previous : null;
    }

    public static function restore_from_disconnected() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if (!self::table_exists()) {
            return 0;
        }

        $reconnection = self::consume_reconnection();
        $same_store = $reconnection['same_store'];

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $markers = $wpdb->get_col(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT DISTINCT error_message FROM {$table_name} WHERE status = 'DISCONNECTED'"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $restored = 0;

        foreach ((array) $markers as $marker) {
            $previous = self::status_before_disconnect($marker);

            if ($previous === null) {
                continue;
            }

            $needs_resend = ($same_store || in_array($previous, self::STATUSES_KEPT_OUT_OF_INDEX, true)) ? 0 : 1;

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $restored += (int) $wpdb->query($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
                "UPDATE {$table_name}
                 SET status = %s,
                     has_changes = CASE WHEN %d = 1 THEN has_changes ELSE %d END,
                     error_message = NULL
                 WHERE status = 'DISCONNECTED' AND error_message = %s",
                $previous,
                $same_store ? 1 : 0,
                $needs_resend,
                $marker
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $restored += (int) $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE {$table_name}
             SET status = 'SYNCED',
                 has_changes = CASE WHEN %d = 1 THEN has_changes ELSE %d END,
                 error_message = NULL
             WHERE status = 'DISCONNECTED'",
            $same_store ? 1 : 0,
            $same_store ? 0 : 1
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ($same_store) {
            self::mark_edited_since_disconnect($reconnection['disconnected_at']);
        }

        if ($restored > 0) {
            neuroon_log(sprintf(
                'Neuroon: Restored %d products from DISCONNECTED state after reconnection',
                $restored
            ));
        }

        return $restored;
    }

    private static function consume_reconnection() {
        $disconnected_shop_id = (string) get_option('neuroon_disconnected_shop_id', '');
        $disconnected_at = (string) get_option('neuroon_disconnected_at', '');
        delete_option('neuroon_disconnected_shop_id');
        delete_option('neuroon_disconnected_at');

        return array(
            'same_store'      => '' !== $disconnected_shop_id && '' !== $disconnected_at && $disconnected_shop_id === (string) get_option('neuroon_shop_id', ''),
            'disconnected_at' => $disconnected_at,
        );
    }

    private static function mark_edited_since_disconnect($disconnected_at) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if ('' === $disconnected_at) {
            return 0;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table and posts from prefix
            "UPDATE {$table_name} AS sync
             INNER JOIN {$wpdb->posts} AS product ON product.ID = sync.product_id
             SET sync.has_changes = 1
             WHERE sync.status = 'SYNCED' AND product.post_modified_gmt > %s",
            $disconnected_at
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function truncate_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        if (self::table_exists()) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query("TRUNCATE TABLE {$table_name}");
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            neuroon_log('Neuroon: Sync table truncated');
        }
    }

    public static function acquire_process_lock($process_name, $timeout = null) {
        return Neuroon_Process_Lock::acquire_process_lock($process_name, $timeout);
    }

    public static function release_process_lock($process_name) {
        return Neuroon_Process_Lock::release_process_lock($process_name);
    }

    public static function is_process_locked($process_name) {
        return Neuroon_Process_Lock::is_process_locked($process_name);
    }

    public static function is_any_process_running() {
        return Neuroon_Process_Lock::is_any_process_running();
    }

    public static function is_sync_pipeline_busy() {
        return Neuroon_Process_Lock::is_sync_pipeline_busy();
    }

    public static function get_lock_info() {
        return Neuroon_Process_Lock::get_lock_info();
    }

    public static function cleanup_expired_locks() {
        return Neuroon_Process_Lock::cleanup_expired_locks();
    }

    public static function upsert_product_with_parent($product_id, $status, $parent_id = null, $is_variation = false) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        $now = gmdate('Y-m-d H:i:s');

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "INSERT INTO $table_name (product_id, status, parent_product_id, is_variation, last_modified_at, created_at)
             VALUES (%d, %s, %d, %d, %s, %s)
             ON DUPLICATE KEY UPDATE
             status = IF(status = 'PENDING_DELETE', status, VALUES(status)),
             parent_product_id = VALUES(parent_product_id),
             is_variation = VALUES(is_variation),
             last_modified_at = VALUES(last_modified_at)",
            $product_id,
            $status,
            $parent_id,
            $is_variation ? 1 : 0,
            $now,
            $now
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        self::invalidate_count_cache();

        return $result !== false;
    }

    public static function get_variations_by_parent($parent_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT * FROM {$table_name} WHERE parent_product_id = %d",
            $parent_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function get_synced_count() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from the WP table prefix, never user input
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table_name} WHERE status = 'SYNCED'"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_pending_delete_count() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from the WP table prefix, never user input
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table_name} WHERE status = 'PENDING_DELETE'"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function count_storefront_syncable() {
        global $wpdb;
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            "SELECT
                COALESCE(SUM(p.post_type = 'product'), 0) AS products,
                COALESCE(SUM(p.post_type = 'product_variation'), 0) AS variations
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->posts} parent_p
               ON p.post_type = 'product_variation' AND p.post_parent = parent_p.ID
             WHERE p.post_status = 'publish'
               AND p.post_password = ''
               AND p.post_type IN ('product', 'product_variation')
               AND (
                   p.post_type = 'product'
                   OR (parent_p.ID IS NOT NULL AND parent_p.post_status = 'publish' AND parent_p.post_password = '')
               )"
        );
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return array(
            'products' => $row ? (int) $row->products : 0,
            'variations' => $row ? (int) $row->variations : 0,
        );
    }

    public static function count_storefront_syncable_total() {
        $counts = self::count_storefront_syncable();
        return (int) $counts['products'] + (int) $counts['variations'];
    }

    public static function clear_last_synced_at($product_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE {$table_name} SET last_synced_at = NULL WHERE product_id = %d",
            $product_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        self::invalidate_count_cache();
        return $result;
    }

    public static function restore_variations_from_delete($parent_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = (int) $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "UPDATE {$table_name} s
             INNER JOIN {$wpdb->posts} v
               ON s.product_id = v.ID
               AND v.post_type = 'product_variation'
               AND v.post_status = 'publish'
               AND v.post_password = ''
             SET s.status = 'PENDING', s.last_modified_at = %s
             WHERE s.parent_product_id = %d
               AND s.is_variation = 1
               AND s.status IN ('PENDING_DELETE', 'NOT_SYNCED')",
            gmdate('Y-m-d H:i:s'),
            $parent_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        self::invalidate_count_cache();
        return $count;
    }

    public static function mark_variations_for_delete($parent_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        $variations = self::get_variations_by_parent($parent_id);
        $count = 0;

        foreach ($variations as $variation) {
            if (self::was_ever_synced($variation)) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(
                    $table_name,
                    array('status' => 'PENDING_DELETE', 'last_modified_at' => gmdate('Y-m-d H:i:s')),
                    array('product_id' => $variation->product_id),
                    array('%s', '%s'),
                    array('%d')
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $count++;
            } else {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->delete($table_name, array('product_id' => $variation->product_id), array('%d'));
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            }
        }

        self::invalidate_count_cache();
        return $count;
    }

    public static function update_product_type($product_id, $type) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table_name,
            array('product_type' => $type),
            array('product_id' => $product_id),
            array('%s'),
            array('%d')
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function reset_synced_products_of_types(array $product_types) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $resynced = 0;

        foreach ($product_types as $product_type) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $updated = $wpdb->update(
                $table_name,
                array('status' => 'PENDING'),
                array('status' => 'SYNCED', 'product_type' => $product_type),
                array('%s'),
                array('%s', '%s')
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $resynced += (int) $updated;
        }

        self::invalidate_count_cache();
        return $resynced;
    }

    public static function retry_all_errors() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->query(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
                "UPDATE {$table_name} SET status = 'PENDING', retry_count = 0, error_message = NULL, last_retry_at = NULL WHERE status = %s",
                'ERROR'
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        self::log_db_error_if_any('retry_all_errors');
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

    public static function get_last_error_message() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
            "SELECT error_message FROM {$table_name} WHERE status = %s AND error_message IS NOT NULL ORDER BY last_modified_at DESC LIMIT 1",
            'ERROR'
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function get_error_products($limit = 50, $offset = 0) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results($wpdb->prepare(
            "SELECT product_id, error_message, retry_count, last_retry_at
             FROM {$table_name}
             WHERE status = %s
             ORDER BY last_retry_at DESC, product_id DESC
             LIMIT %d OFFSET %d",
            'ERROR',
            $limit,
            $offset
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }
}
