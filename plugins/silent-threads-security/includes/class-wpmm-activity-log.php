<?php
if (!defined('ABSPATH')) exit;

class WPMM_Activity_Log {

    const TABLE = 'wpmm_activity_log';

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = $wpdb->prefix . self::TABLE;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            action VARCHAR(50) NOT NULL,
            target TEXT NOT NULL,
            performed_by VARCHAR(100) NOT NULL,
            details TEXT NULL,
            created_at DATETIME NOT NULL,
            entry_hash CHAR(64) NULL,
            PRIMARY KEY (id),
            KEY action_idx (action)
        ) $charset_collate;";

        dbDelta($sql);
    }

public static function log($action, $target, $details = '', $performed_by = null) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        if ($wpdb->get_var("SHOW TABLES LIKE '{$table}'") !== $table) return;

        if ($performed_by === null) {
            $current = wp_get_current_user();
            $performed_by = ($current && $current->exists()) ? $current->user_login : 'system';
        }

        $action = sanitize_key($action);
        $created_at = current_time('mysql', true);

$previous_hash = self::get_latest_hash();
        $entry_hash = hash('sha256', $previous_hash . '|' . $action . '|' . $target . '|' . $details . '|' . $performed_by . '|' . $created_at);

        $wpdb->insert($wpdb->prefix . self::TABLE, [
            'action'       => $action,
            'target'       => $target,
            'performed_by' => $performed_by,
            'details'      => $details,
            'created_at'   => $created_at,
            'entry_hash'   => $entry_hash,
        ]);
    }

    protected static function get_latest_hash() {
        global $wpdb;
        $hash = $wpdb->get_var($wpdb->prepare("SELECT entry_hash FROM %i ORDER BY id DESC LIMIT 1", $wpdb->prefix . self::TABLE));

return $hash ?: 'wpmm-genesis';
    }

public static function verify_chain_integrity() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $rows = $wpdb->get_results("SELECT id, action, target, performed_by, details, created_at, entry_hash FROM {$table} ORDER BY id ASC", ARRAY_A);

        $previous_hash = 'wpmm-genesis';
        $checked = 0;
        $skipped_legacy = 0;

        foreach ($rows as $row) {
            if ($row['entry_hash'] === null || $row['entry_hash'] === '') {

$skipped_legacy++;
                $previous_hash = 'wpmm-genesis';
                continue;
            }

            $expected_hash = hash('sha256', $previous_hash . '|' . $row['action'] . '|' . $row['target'] . '|' . $row['details'] . '|' . $row['performed_by'] . '|' . $row['created_at']);
            if (!hash_equals($expected_hash, $row['entry_hash'])) {
                return [
                    'intact' => false,
                    'broken_at_id' => (int) $row['id'],
                    'checked' => $checked,
                    'total' => count($rows),
                    'skipped_legacy' => $skipped_legacy,
                ];
            }

            $previous_hash = $row['entry_hash'];
            $checked++;
        }

        return [
            'intact' => true,
            'broken_at_id' => null,
            'checked' => $checked,
            'total' => count($rows),
            'skipped_legacy' => $skipped_legacy,
        ];
    }

    public static function get_recent($limit = 200) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table ORDER BY id DESC LIMIT %d",
            $limit
        ), ARRAY_A);
    }
}
