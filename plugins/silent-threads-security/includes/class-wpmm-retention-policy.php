<?php
if (!defined('ABSPATH')) exit;

class WPMM_Retention_Policy {

    const OPTION_DAYS = 'wpmm_retention_days';
    const DEFAULT_DAYS = 90;
    const ALLOWED_DAYS = [7, 30, 90, 180, 365];

    const TABLES = [
        'wpmm_firewall_events'      => 'created_at',
        'wpmm_login_activity'       => 'created_at',
        'wpmm_fim_events'           => 'detected_at',
        'wpmm_endpoint_hits'        => 'created_at',
        'wpmm_user_security_events' => 'created_at',
        'wpmm_incident_events'      => 'event_time',
        'wpmm_honeypot_hits'        => 'created_at',
        'wpmm_db_write_events'      => 'created_at',
        'wpmm_function_guard_hits'  => 'created_at',
        'wpmm_waf_events'           => 'created_at',
        'wpmm_email_digest_queue'   => 'created_at',
    ];

    public static function get_retention_days() {
        $days = (int) get_option(self::OPTION_DAYS, self::DEFAULT_DAYS);
        return in_array($days, self::ALLOWED_DAYS, true) ? $days : self::DEFAULT_DAYS;
    }

    public static function init() {
        add_action('admin_post_wpmm_save_retention_policy', [__CLASS__, 'handle_save_policy']);
        add_action('wpmm_retention_cleanup_event', [__CLASS__, 'run_cleanup']);
        if (!wp_next_scheduled('wpmm_retention_cleanup_event')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'wpmm_retention_cleanup_event');
        }
    }

    public static function handle_save_policy() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_retention_policy');

        $days = isset($_POST['days']) ? absint(wp_unslash($_POST['days'])) : self::DEFAULT_DAYS;
        if (!in_array($days, self::ALLOWED_DAYS, true)) $days = self::DEFAULT_DAYS;
        update_option(self::OPTION_DAYS, $days);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('retention_policy_saved', 'site', "Data retention period set to {$days} day(s).");
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=overview&retention_saved=1'));
        exit;
    }

public static function run_cleanup() {
        global $wpdb;
        $days = self::get_retention_days();
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));
        $results = [];

        foreach (self::TABLES as $table => $date_column) {
            $full_table = $wpdb->prefix . $table;
            if ($wpdb->get_var("SHOW TABLES LIKE '{$full_table}'") !== $full_table) {
                $results[$table] = ['ok' => false, 'reason' => 'table_not_found'];
                continue;
            }
            $deleted = $wpdb->query($wpdb->prepare(
                "DELETE FROM {$full_table} WHERE {$date_column} < %s", $cutoff
            ));
            $results[$table] = ['ok' => $deleted !== false, 'deleted' => (int) $deleted];
        }

        $total_deleted = array_sum(array_column($results, 'deleted'));
        if (class_exists('WPMM_Activity_Log') && $total_deleted > 0) {
            WPMM_Activity_Log::log('retention_cleanup_ran', 'site', "Retention cleanup (older than {$days} days) removed {$total_deleted} row(s) across " . count(self::TABLES) . ' table(s).');
        }

        return $results;
    }
}
