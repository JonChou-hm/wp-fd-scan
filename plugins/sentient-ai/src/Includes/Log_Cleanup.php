<?php
namespace SentientAi;

defined('ABSPATH') || exit;

/**
 * Scheduled Log Cleanup
 *
 * Manages automatic purging of old log entries via WP-Cron.
 * Supports configurable retention periods and manual cleanup.
 */
class Log_Cleanup {

    /**
     * Cron hook name.
     */
    const CRON_HOOK = 'sentient_ai_log_cleanup';

    /**
     * Initialize hooks.
     */
    public static function init() {
        add_action('init', [__CLASS__, 'schedule_cron']);
        add_action(self::CRON_HOOK, [__CLASS__, 'run_cleanup']);

        // Admin AJAX handlers
        add_action('wp_ajax_sentient_ai_cleanup_logs', [__CLASS__, 'ajax_cleanup_logs']);
        add_action('wp_ajax_sentient_ai_get_cleanup_status', [__CLASS__, 'ajax_get_status']);
    }

    /**
     * Schedule the cleanup cron if not already scheduled.
     */
    public static function schedule_cron() {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            // Run daily at 3 AM
            wp_schedule_event(strtotime('today 3:00 AM'), 'daily', self::CRON_HOOK);
        }
    }

    /**
     * Run the log cleanup process.
     */
    public static function run_cleanup() {
        $enabled = get_option('sentient_ai_log_cleanup_enabled', true);
        if (!$enabled) {
            return;
        }

        $retention_days = intval(get_option('sentient_ai_log_retention_days', 90));
        if ($retention_days < 1) {
            $retention_days = 90;
        }

        $deleted = Logger::purge_old_logs($retention_days);

        // Log the cleanup
        Logger::debug_log("[sentientai] Log cleanup: deleted {$deleted} entries older than {$retention_days} days");

        // Store cleanup stats
        set_transient('sentient_ai_last_cleanup', [
            'date'     => current_time('mysql'),
            'deleted'  => $deleted,
            'retention'=> $retention_days,
        ], WEEK_IN_SECONDS);

        // Also clear the file log if enabled
        if (get_option('sentient_ai_cleanup_file_logs', false)) {
            Logger::clear_log_file();
        }
    }

    /**
     * AJAX handler for manual cleanup.
     */
    public static function ajax_cleanup_logs() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentient_ai_cleanup_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $retention_days = intval($_POST['retention_days'] ?? 90);
        if ($retention_days < 1) {
            $retention_days = 90;
        }

        $deleted = Logger::purge_old_logs($retention_days);

        set_transient('sentient_ai_last_cleanup', [
            'date'     => current_time('mysql'),
            'deleted'  => $deleted,
            'retention'=> $retention_days,
        ], WEEK_IN_SECONDS);

        wp_send_json_success([
            'deleted'  => $deleted,
            'retention'=> $retention_days,
            'message'  => sprintf(
                /* translators: 1: number of deleted entries, 2: retention period in days */
                esc_html__('Deleted %1$d log entries older than %2$d days.', 'sentient-ai'),
                $deleted,
                $retention_days
            ),
        ]);
    }

    /**
     * AJAX handler to get cleanup status.
     */
    public static function ajax_get_status() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $last_cleanup = get_transient('sentient_ai_last_cleanup');
        $total_logs = Logger::get_total_log_count();
        $next_scheduled = wp_next_scheduled(self::CRON_HOOK);

        wp_send_json_success([
            'last_cleanup'  => $last_cleanup ?: null,
            'total_logs'    => $total_logs,
            'next_scheduled'=> $next_scheduled ? date('Y-m-d H:i:s', $next_scheduled) : null,
            'retention_days'=> intval(get_option('sentient_ai_log_retention_days', 90)),
            'cleanup_enabled'=> get_option('sentient_ai_log_cleanup_enabled', true),
        ]);
    }

    /**
     * Unschedule the cron event.
     */
    public static function unschedule() {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
        }
    }
}
