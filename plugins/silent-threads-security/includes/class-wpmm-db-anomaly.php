<?php
if (!defined('ABSPATH') ) exit;

class WPMM_DB_Anomaly {

    const TABLE = 'wpmm_db_write_stats';
    const BASELINE_DAYS = 14;
    const SPIKE_RATIO_THRESHOLD = 20; 
    const MIN_ABSOLUTE_WRITES = 25;   

    protected static $counts = [];

    public static function on_activate() {
        self::create_table();
    }

    public static function create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            table_name VARCHAR(64) NOT NULL,
            stat_date DATE NOT NULL,
            stat_hour TINYINT UNSIGNED NOT NULL,
            write_count INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY table_time (table_name, stat_date, stat_hour)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function init() {
        add_filter('query', [__CLASS__, 'track_query']);
        add_action('shutdown', [__CLASS__, 'flush_counts']);

        if (!wp_next_scheduled('wpmm_db_anomaly_check_event')) {
            wp_schedule_event(time() + (15 * MINUTE_IN_SECONDS), 'wpmm_15min', 'wpmm_db_anomaly_check_event');
        }
        add_action('wpmm_db_anomaly_check_event', [__CLASS__, 'check_for_anomalies']);

add_action('set_user_role', [__CLASS__, 'check_unusual_hour_role_change'], 10, 3);
        add_action('user_register', [__CLASS__, 'check_unusual_hour_new_user'], 20); 
    }

protected static function is_tracked_table($table) {
        global $wpdb;
        if (strpos($table, $wpdb->prefix . 'wpmm_') === 0) return false;
        $core_tables = [$wpdb->options, $wpdb->users, $wpdb->usermeta, $wpdb->posts, $wpdb->postmeta, $wpdb->comments];
        return in_array($table, $core_tables, true);
    }

    public static function track_query($query) {

$trimmed = ltrim($query);
        $verb = strtoupper(substr($trimmed, 0, 7));
        if (strpos($verb, 'INSERT') !== 0 && strpos($verb, 'UPDATE') !== 0 && strpos($verb, 'DELETE') !== 0 && strpos($verb, 'REPLACE') !== 0) {
            return $query;
        }

if (preg_match('/^(?:INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?([a-zA-Z0-9_]+)`?/i', $trimmed, $m)) {
            $table = $m[1];
            if (self::is_tracked_table($table)) {
                self::$counts[$table] = (self::$counts[$table] ?? 0) + 1;
            }
        }

        return $query;
    }

protected static $table_verified = null;

    public static function flush_counts() {
        if (empty(self::$counts)) return;

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

if (self::$table_verified === null) {
            self::$table_verified = $wpdb->get_var("SHOW TABLES LIKE '$table'") === $table;
        }
        if (!self::$table_verified) return;

        $date = current_time('Y-m-d', true);
        $hour = (int) current_time('G', true);

        foreach (self::$counts as $table_name => $count) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO $table (table_name, stat_date, stat_hour, write_count) VALUES (%s, %s, %d, %d)
                 ON DUPLICATE KEY UPDATE write_count = write_count + VALUES(write_count)",
                $table_name, $date, $hour, $count
            ));
        }
    }

public static function check_for_anomalies() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $today = current_time('Y-m-d', true);
        $hour = (int) current_time('G', true);

        $tracked_tables = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT table_name FROM $table WHERE stat_date = %s AND stat_hour = %d", $today, $hour
        ));

        foreach ($tracked_tables as $table_name) {
            $current = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT write_count FROM $table WHERE table_name = %s AND stat_date = %s AND stat_hour = %d",
                $table_name, $today, $hour
            ));
            if ($current < self::MIN_ABSOLUTE_WRITES) continue;

            $baseline = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT AVG(write_count) FROM $table WHERE table_name = %s AND stat_hour = %d AND stat_date < %s AND stat_date >= DATE_SUB(%s, INTERVAL %d DAY)",
                $table_name, $hour, $today, $today, self::BASELINE_DAYS
            ));

if ($baseline <= 0) continue;

            $ratio = $current / $baseline;
            if ($ratio >= self::SPIKE_RATIO_THRESHOLD) {
                self::flag_spike($table_name, $current, $baseline, $ratio);
            }
        }
    }

    protected static function flag_spike($table_name, $current, $baseline, $ratio) {
        $key = 'wpmm_db_anomaly_notified_' . $table_name . '_' . current_time('Y-m-d-G', true);
        if (get_transient($key)) return; 
        set_transient($key, 1, HOUR_IN_SECONDS);

        $message = "Unusual write activity: $table_name received $current write(s) in the last hour - " . round($ratio, 1) . "x its normal rate for this hour (typically ~" . round($baseline, 1) . ")";

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('db_write_anomaly', $table_name, $message);
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', $message, 'high');
        }
    }

protected static function is_quiet_hour($hour) {
        global $wpdb;
        if (!$wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_login_activity'")) return false;

        $total_logins = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wpmm_login_activity WHERE status = 'success'");
        
        if ($total_logins < 20) return false;

        $this_hour_logins = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}wpmm_login_activity WHERE status = 'success' AND HOUR(created_at) = %d",
            $hour
        ));

return ($this_hour_logins / $total_logins) < 0.02;
    }

    public static function check_unusual_hour_role_change($user_id, $new_role, $old_roles) {
        if ($new_role !== 'administrator' || in_array('administrator', (array) $old_roles, true)) return;

        $hour = (int) current_time('G', true);
        if (self::is_quiet_hour($hour)) {
            $user = get_userdata($user_id);
            $message = "A user (" . ($user ? $user->user_login : "#$user_id") . ") was promoted to Administrator at an hour when this site normally has no legitimate login activity";
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('unusual_hour_privilege_change', $user ? $user->user_login : "#$user_id", $message);
            }
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('malware_detected', $message, 'critical');
            }
        }
    }

    public static function check_unusual_hour_new_user($user_id) {
        $user = get_userdata($user_id);
        if (!$user || !in_array('administrator', (array) $user->roles, true)) return;

        $hour = (int) current_time('G', true);
        if (self::is_quiet_hour($hour)) {
            $message = "A new Administrator account (" . $user->user_login . ") was created at an hour when this site normally has no legitimate login activity";
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('unusual_hour_new_admin', $user->user_login, $message);
            }
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('malware_detected', $message, 'critical');
            }
        }
    }

    public static function get_recent_stats($hours = 24) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE CONCAT(stat_date, ' ', LPAD(stat_hour,2,'0'), ':00:00') >= DATE_SUB(%s, INTERVAL %d HOUR) ORDER BY stat_date DESC, stat_hour DESC",
            current_time('mysql', true), $hours
        ), ARRAY_A);
    }
}
