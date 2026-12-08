<?php
/**
 * Database-backed System Log storage for Draft2Publish.
 *
 * @package Draft2Publish
 */

if (!defined('ABSPATH')) {
    exit;
}

class DRAFT2_System_Log {

    const DB_VERSION = '1.0';
    const RETENTION_DAYS = 14;
    const MAX_ROWS = 10000;
    const CLEANUP_HOOK = 'draft2_cleanup_system_logs';

    private static function table_name() {
        global $wpdb;
        return $wpdb->prefix . 'draft2_system_log';
    }

    public static function maybe_install() {
        if (get_option('draft2_system_log_db_version', '') !== self::DB_VERSION) {
            self::install();
        }

        if (!wp_next_scheduled(self::CLEANUP_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK);
        }
    }

    public static function install() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            logged_at bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'info',
            message text NOT NULL,
            run_id varchar(36) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY logged_at (logged_at),
            KEY status (status),
            KEY run_id (run_id)
        ) {$charset_collate};";

        dbDelta($sql);
        self::migrate_legacy_option();
        self::cleanup();
        update_option('draft2_system_log_db_version', self::DB_VERSION, false);
    }

    private static function migrate_legacy_option() {
        if (get_option('draft2_system_log_legacy_migrated', '0') === '1') {
            return;
        }

        $legacy = get_option('draft2_cron_log', array());
        if (is_array($legacy)) {
            foreach ($legacy as $entry) {
                if (!is_array($entry) || !isset($entry['message'])) {
                    continue;
                }

                $timestamp = isset($entry['time']) && is_numeric($entry['time'])
                    ? (int) $entry['time']
                    : strtotime(isset($entry['time']) ? $entry['time'] : '');
                if (!$timestamp) {
                    $timestamp = time();
                }

                self::add(
                    isset($entry['status']) ? $entry['status'] : 'info',
                    $entry['message'],
                    isset($entry['run_id']) ? $entry['run_id'] : '',
                    $timestamp
                );
            }
        }

        // Keep the legacy option as a rollback snapshot. New entries use the table.
        update_option('draft2_system_log_legacy_migrated', '1', false);
    }

    public static function add($status, $message, $run_id = '', $timestamp = null) {
        global $wpdb;

        $status = strtolower(sanitize_key($status));
        if ($status === 'warn') {
            $status = 'warning';
        }
        if ($status === '') {
            $status = 'info';
        }

        return false !== $wpdb->insert(
            self::table_name(),
            array(
                'logged_at' => $timestamp === null ? time() : (int) $timestamp,
                'status' => $status,
                'message' => (string) $message,
                'run_id' => sanitize_text_field((string) $run_id),
            ),
            array('%d', '%s', '%s', '%s')
        );
    }

    public static function get_recent($limit = 1000) {
        global $wpdb;

        $limit = max(1, min(self::MAX_ROWS, (int) $limit));
        $table = self::table_name();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT logged_at, status, message, run_id FROM {$table} ORDER BY id DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        );

        return array_reverse(array_map(array(__CLASS__, 'format_row'), (array) $rows));
    }

    public static function get_since($timestamp, $limit = self::MAX_ROWS) {
        global $wpdb;

        $limit = max(1, min(self::MAX_ROWS, (int) $limit));
        $table = self::table_name();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT logged_at, status, message, run_id FROM {$table} WHERE logged_at >= %d ORDER BY id DESC LIMIT %d",
                (int) $timestamp,
                $limit
            ),
            ARRAY_A
        );

        return array_reverse(array_map(array(__CLASS__, 'format_row'), (array) $rows));
    }

    public static function get_between($start_timestamp, $end_timestamp, $limit = self::MAX_ROWS) {
        global $wpdb;

        $limit = max(1, min(self::MAX_ROWS, (int) $limit));
        $table = self::table_name();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT logged_at, status, message, run_id FROM {$table} WHERE logged_at >= %d AND logged_at < %d ORDER BY id DESC LIMIT %d",
                (int) $start_timestamp,
                (int) $end_timestamp,
                $limit
            ),
            ARRAY_A
        );

        return array_reverse(array_map(array(__CLASS__, 'format_row'), (array) $rows));
    }

    public static function get_available_dates($since_timestamp) {
        global $wpdb;

        $table = self::table_name();
        $timestamps = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT logged_at FROM {$table} WHERE logged_at >= %d ORDER BY id DESC LIMIT %d",
                (int) $since_timestamp,
                self::MAX_ROWS
            )
        );
        $dates = array();
        foreach ((array) $timestamps as $timestamp) {
            $date = wp_date('Y-m-d', (int) $timestamp);
            $dates[$date] = true;
        }

        return array_keys($dates);
    }

    private static function format_row($row) {
        return array(
            'time' => (int) $row['logged_at'],
            'status' => (string) $row['status'],
            'message' => (string) $row['message'],
            'run_id' => isset($row['run_id']) ? (string) $row['run_id'] : '',
        );
    }

    public static function clear() {
        global $wpdb;

        $table = self::table_name();
        $wpdb->query("DELETE FROM {$table}");
        delete_option('draft2_cron_log');
    }

    public static function cleanup() {
        global $wpdb;

        $table = self::table_name();
        $cutoff = time() - (self::RETENTION_DAYS * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE logged_at < %d", $cutoff));

        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        if ($count > self::MAX_ROWS) {
            $excess = $count - self::MAX_ROWS;
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$table} ORDER BY id ASC LIMIT %d",
                    $excess
                )
            );
        }
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(self::CLEANUP_HOOK);
    }
}

add_action('plugins_loaded', array('DRAFT2_System_Log', 'maybe_install'), 5);
add_action(DRAFT2_System_Log::CLEANUP_HOOK, array('DRAFT2_System_Log', 'cleanup'));
