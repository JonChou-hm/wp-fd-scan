<?php
if (!defined('ABSPATH')) exit;

class WPMM_Email_Digest {

    const TABLE = 'wpmm_email_digest_queue';
    const OPTION_ENABLED = 'wpmm_email_digest_enabled';
    const OPTION_INTERVAL_HOURS = 'wpmm_email_digest_interval_hours';
    const CRON_HOOK = 'wpmm_send_email_digest';
    const OPTION_CRON_HEALED = 'wpmm_email_digest_cron_healed';
    const OPTION_CRON_HEAL_LOCK = 'wpmm_email_digest_cron_heal_lock';
    const CRON_HEAL_VERSION = '2';

    public static function init() {
        add_action(self::CRON_HOOK, [__CLASS__, 'send_digest']);
        add_action('admin_post_wpmm_save_digest_settings', [__CLASS__, 'handle_save_settings']);
        if (did_action('init')) self::ensure_scheduled(); else add_action('init', [__CLASS__, 'ensure_scheduled'], 20);
    }

    public static function create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;
        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(60) NOT NULL,
            category VARCHAR(40) NOT NULL,
            message TEXT NOT NULL,
            severity VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL,
            dedupe_key CHAR(32) NOT NULL DEFAULT '',
            occurrences INT UNSIGNED NOT NULL DEFAULT 1,
            last_seen_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY dedupe_idx (dedupe_key),
            KEY category_idx (category),
            KEY created_idx (created_at)
        ) $charset_collate;";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    const BASIC_INTERVAL_HOURS = 168;
    const DEFAULT_PAID_INTERVAL_HOURS = 48;
    const MAX_QUEUED_EVENTS = 500;
    const OPTION_OVERFLOW = 'wpmm_email_digest_overflow';

    public static function can_customize() {
        return class_exists('WPMM_Premium_Gate') && WPMM_Premium_Gate::has_access('digest_custom_schedule');
    }

    // A custom digest schedule is provided by the Pro add-on; otherwise one weekly digest.
    public static function is_enabled() {
        return (bool) apply_filters('wpmm_digest_enabled', true);
    }

    public static function get_interval_hours() {
        return (int) apply_filters('wpmm_digest_interval_hours', self::BASIC_INTERVAL_HOURS);
    }

public static function ensure_scheduled() {
        self::heal_duplicate_events();

        $existing_timestamp = wp_next_scheduled(self::CRON_HOOK);

        if (!self::is_enabled()) {
            if ($existing_timestamp) self::remove_events(false);
            return;
        }

        if ($existing_timestamp && (int) get_option('wpmm_email_digest_scheduled_hours') === self::get_interval_hours()) return;
        if ($existing_timestamp) { self::reschedule(); return; }

        self::schedule_next();
    }

    public static function reschedule() {
        self::remove_events(false);
        if (self::is_enabled()) self::schedule_next();
    }

    protected static function schedule_next() {
        update_option('wpmm_email_digest_scheduled_hours', self::get_interval_hours(), false);
        $bucketed_now = intdiv(time(), 300) * 300;
        wp_schedule_event($bucketed_now + (self::get_interval_hours() * HOUR_IN_SECONDS), 'wpmm_email_digest_interval', self::CRON_HOOK);
    }

    protected static function remove_events($keep_earliest) {
        if (!function_exists('_get_cron_array') || !function_exists('_set_cron_array')) {
            if (!$keep_earliest) wp_clear_scheduled_hook(self::CRON_HOOK);
            return;
        }

        $crons = _get_cron_array();
        if (!is_array($crons)) return;

        $kept = false;
        $changed = false;
        foreach ($crons as $timestamp => $hooks) {
            if (!is_array($hooks) || !isset($hooks[self::CRON_HOOK])) continue;

            if ($keep_earliest && !$kept) {
                $first_key = array_key_first($hooks[self::CRON_HOOK]);
                foreach (array_keys($hooks[self::CRON_HOOK]) as $key) {
                    if ($key !== $first_key) { unset($crons[$timestamp][self::CRON_HOOK][$key]); $changed = true; }
                }
                $kept = true;
                continue;
            }

            unset($crons[$timestamp][self::CRON_HOOK]);
            if (empty($crons[$timestamp])) unset($crons[$timestamp]);
            $changed = true;
        }

        if ($changed) _set_cron_array($crons);
    }

    protected static function heal_duplicate_events() {
        if (get_option(self::OPTION_CRON_HEALED) === self::CRON_HEAL_VERSION) return;

        global $wpdb;
        $won_lock = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::OPTION_CRON_HEAL_LOCK, (string) time()
        ));

        if (!$won_lock) {
            $started = (int) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION_CRON_HEAL_LOCK));
            if ($started && (time() - $started) < 10 * MINUTE_IN_SECONDS) return;
            $wpdb->update($wpdb->options, ['option_value' => (string) time()], ['option_name' => self::OPTION_CRON_HEAL_LOCK]);
        }

        self::remove_events(true);

        update_option(self::OPTION_CRON_HEALED, self::CRON_HEAL_VERSION, false);
        $wpdb->delete($wpdb->options, ['option_name' => self::OPTION_CRON_HEAL_LOCK]);
        wp_cache_delete('alloptions', 'options');
    }

protected static function categorize($event_type) {
        if (strpos($event_type, 'ip') !== false || strpos($event_type, 'block') !== false || strpos($event_type, 'firewall') !== false || strpos($event_type, 'honeytoken') !== false || strpos($event_type, 'waf') !== false) {
            return 'Blocked IPs & Firewall';
        }
        if (strpos($event_type, 'user') !== false || strpos($event_type, 'admin') !== false || strpos($event_type, 'registration') !== false || strpos($event_type, 'login') !== false) {
            return 'Accounts & Logins';
        }
        if (strpos($event_type, 'malware') !== false || strpos($event_type, 'scan') !== false || strpos($event_type, 'vulnerab') !== false) {
            return 'Malware & Scan Findings';
        }
        return 'Other Security Events';
    }

public static function queue_event($event_type, $message, $severity) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $now = current_time('mysql', true);
        $key = md5($event_type . '|' . $message);

        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE dedupe_key = %s LIMIT 1", $key));
        if ($existing) {
            $wpdb->query($wpdb->prepare("UPDATE {$table} SET occurrences = occurrences + 1, last_seen_at = %s WHERE id = %d", $now, $existing));
            return;
        }

        if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}") >= self::MAX_QUEUED_EVENTS) {
            update_option(self::OPTION_OVERFLOW, (int) get_option(self::OPTION_OVERFLOW, 0) + 1, false);
            return;
        }

        $wpdb->insert($table, [
            'event_type'   => $event_type,
            'category'     => self::categorize($event_type),
            'message'      => $message,
            'severity'     => $severity,
            'created_at'   => $now,
            'dedupe_key'   => $key,
            'occurrences'  => 1,
            'last_seen_at' => $now,
        ]);
    }

    public static function get_pending_count() {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . self::TABLE));
    }

    protected static function severity_color($severity) {
        return ['critical' => '#9B2C3A', 'high' => '#B5531F', 'medium' => '#8A5A12', 'low' => '#5E574C'][$severity] ?? '#5E574C';
    }

public static function send_digest() {
        global $wpdb;
        $events = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY created_at ASC", $wpdb->prefix . self::TABLE), ARRAY_A);

        if (empty($events)) return; 

        $by_category = [];
        foreach ($events as $e) {
            $by_category[$e['category']][] = $e;
        }

        $site_name = wp_specialchars_decode(get_bloginfo('name'));
        $site_url = home_url();
        $total = count($events);
        $total_occurrences = 0;
        foreach ($events as $e) $total_occurrences += max(1, (int) ($e['occurrences'] ?? 1));
        $overflow = (int) get_option(self::OPTION_OVERFLOW, 0);

        $html = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:680px;margin:0 auto;">';
        $html .= '<div style="background:#F1EBE1;padding:14px 18px;border-left:4px solid #B58A45;border-radius:8px;"><h1 style="color:#111318;margin:0;font-size:18px;">Security Digest - ' . esc_html($site_name) . '</h1><p style="color:#5E574C;margin:6px 0 0;font-size:13px;">' . esc_html($total) . ' event(s) in the last ' . esc_html(self::get_interval_hours()) . ' hour(s) - ' . esc_html($site_url) . '</p></div>';
        $html .= '<div style="padding:18px 0 0;">';

        foreach ($by_category as $category => $category_events) {
            $html .= '<h2 style="font-size:15px;color:#111318;margin:20px 0 10px;">' . esc_html($category) . ' (' . count($category_events) . ')</h2>';
            $html .= '<table style="width:100%;border-collapse:collapse;font-size:13px;">';
            $html .= '<tr style="background:#F3EEE5;text-align:left;"><th style="padding:8px;border-bottom:2px solid #DED6C8;width:80px;">Severity</th><th style="padding:8px;border-bottom:2px solid #DED6C8;">Event</th><th style="padding:8px;border-bottom:2px solid #DED6C8;width:140px;">Time</th></tr>';
            foreach ($category_events as $e) {
                $color = self::severity_color($e['severity']);
                $html .= '<tr>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #EAE3D7;"><span style="background:' . $color . ';color:#fff;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:bold;">' . esc_html(ucfirst($e['severity'])) . '</span></td>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #EAE3D7;color:#2A2620;">' . esc_html($e['message']) . ((int) ($e['occurrences'] ?? 1) > 1 ? ' <strong style="color:#5E574C;">&times;' . (int) $e['occurrences'] . '</strong>' : '') . '</td>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #EAE3D7;color:#6F675A;font-size:11px;">' . esc_html($e['created_at']) . ' UTC</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
        }

        if ($overflow > 0) $html .= '<p style="margin-top:16px;font-size:13px;color:#8A5A12;">+ ' . (int) $overflow . ' more event(s) were not listed because the digest reached its size limit. Check the Activity Log in the plugin for the full history.</p>';
        $html .= '<p style="margin-top:24px;font-size:12px;color:#6F675A;">Sent by Silent Threads Security. Adjust digest frequency or switch back to immediate emails in Settings &rsaquo; Notifications.</p>';
        $html .= '</div></div>';

        $settings_email = get_option('wpmm_notification_settings', []);
        $to = $settings_email['email_to'] ?? get_option('admin_email');

        add_filter('wp_mail_content_type', [__CLASS__, 'set_html_content_type']);
        $sent = WPMM_Email_Template::mail($to, '[' . $site_name . '] Security Digest - ' . $total . ' event(s)', $html);
        remove_filter('wp_mail_content_type', [__CLASS__, 'set_html_content_type']);

        if (!$sent) {
            if (class_exists('WPMM_Activity_Log')) WPMM_Activity_Log::log('email_digest_failed', 'site', "Security digest could not be sent; {$total} event(s) were kept and will be retried next time.");
            return false;
        }
        delete_option(self::OPTION_OVERFLOW);

$ids = wp_list_pluck($events, 'id');
        if (!empty($ids)) {

$ids = array_map('intval', $ids);
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is only a list of %d placeholders.
            $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE id IN ($placeholders)", array_merge([$wpdb->prefix . self::TABLE], $ids)));
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('email_digest_sent', 'site', "Security digest sent with {$total} event(s) ({$total_occurrences} occurrence(s)).");
        }
        return true;
    }

    public static function set_html_content_type() {
        return 'text/html';
    }

    public static function handle_save_settings() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_digest_settings');

        do_action('wpmm_save_digest_schedule'); // Pro add-on saves its custom schedule here.
        self::reschedule();

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('digest_settings_saved', 'site', 'Email digest settings updated.');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=settings&digest_saved=1'));
        exit;
    }
}
