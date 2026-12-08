<?php
if (!defined('ABSPATH')) exit;

class WPMM_Notifications {

    const EVENT_TYPES = [
        'malware_detected'      => 'Malware Detected',
        'new_php_file'          => 'New PHP File Created',
        'core_file_modified'    => 'Core File Modified',
        'admin_user_created'    => 'Admin User Created',
        'brute_force_attack'    => 'Brute-Force Attack',
        'firewall_block_spike'  => 'Firewall Block Spike',
        'plugin_theme_modified' => 'Plugin/Theme File Modified',
        'security_score_dropped'=> 'Security Score Dropped',
    ];

    public static function init() {
        add_action('admin_post_wpmm_save_notification_settings', [__CLASS__, 'handle_save_settings']);
        add_action('admin_post_wpmm_test_notification', [__CLASS__, 'handle_test_notification']);
        add_action('admin_post_wpmm_send_waf_report', [__CLASS__, 'handle_send_waf_report']);
        add_action('admin_post_wpmm_send_incident_report', [__CLASS__, 'handle_send_incident_report']);
        add_action('admin_post_wpmm_send_multi_site_report', [__CLASS__, 'handle_send_multi_site_report']);
        add_action('admin_post_wpmm_send_malware_report', [__CLASS__, 'handle_send_malware_report']);
        add_action('admin_post_wpmm_send_integrity_report', [__CLASS__, 'handle_send_integrity_report']);
        add_action('admin_post_wpmm_send_admin_security_report', [__CLASS__, 'handle_send_admin_security_report']);
    }

    public static function default_settings() {
        return [
            'email_enabled'   => true,
            'email_to'        => get_option('admin_email'),
            'slack_enabled'   => false,
            'slack_webhook'   => '',
            'teams_enabled'   => false,
            'teams_webhook'   => '',
            'discord_enabled' => false,
            'discord_webhook' => '',
            'custom_enabled'  => false,
            'custom_webhook'  => '',
            'min_severity'    => 'high', 
        ];
    }

    protected static function settings() {
        return wp_parse_args((array) get_option('wpmm_notification_settings', []), self::default_settings());
    }

    protected static function severity_rank($severity) {
        $ranks = ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
        return $ranks[$severity] ?? 2;
    }

public static function notify($event_type, $message, $severity = 'high') {
        $settings = self::settings();

        $immediate = ($event_type === 'admin_user_created');
        $min_rank = self::severity_rank($settings['min_severity'] ?? 'high');
        if (!$immediate && self::severity_rank($severity) < $min_rank) return;

        $label = self::EVENT_TYPES[$event_type] ?? $event_type;
        $site = home_url();
        $full_message = "[$label] $message\nSite: $site";

        if (!empty($settings['email_enabled']) && !empty($settings['email_to'])) {

if (!$immediate && class_exists('WPMM_Email_Digest') && WPMM_Email_Digest::is_enabled()) {
                WPMM_Email_Digest::queue_event($event_type, $message, $severity);
            } else {
                self::send_email($settings['email_to'], $label, self::alert_html($label, $message, $severity, $site));
            }
        }
        if (!empty($settings['slack_enabled']) && !empty($settings['slack_webhook'])) {
            self::send_webhook($settings['slack_webhook'], ['text' => "*$label*\n$message\n_Site: {$site}_"]);
        }
        if (!empty($settings['teams_enabled']) && !empty($settings['teams_webhook'])) {
            self::send_webhook($settings['teams_webhook'], [
                '@type'      => 'MessageCard',
                '@context'   => 'http://schema.org/extensions',
                'summary'    => $label,
                'themeColor' => self::severity_color($severity),
                'title'      => $label,
                'text'       => $message . "\n\nSite: $site",
            ]);
        }
        if (!empty($settings['discord_enabled']) && !empty($settings['discord_webhook'])) {
            self::send_webhook($settings['discord_webhook'], ['content' => "**$label**\n$message\nSite: $site"]);
        }
        if (!empty($settings['custom_enabled']) && !empty($settings['custom_webhook'])) {
            self::send_webhook($settings['custom_webhook'], [
                'event'     => $event_type,
                'label'     => $label,
                'message'   => $message,
                'severity'  => $severity,
                'site_url'  => $site,
                'timestamp' => current_time('mysql', true),
            ]);
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('alert_sent', $event_type, $message);
        }
    }

    protected static function severity_color($severity) {
        return ['critical' => 'DC2626', 'high' => 'D97706', 'medium' => 'EAB308', 'low' => '0284C7'][$severity] ?? '0284C7';
    }

    // The immediate alert email: same facts as before (event, message, site), laid out for a quick read.
    protected static function alert_html($label, $message, $severity, $site) {
        $tones = [
            'critical' => ['#9B2C3A', '#F6E3E5'], 'high' => ['#B5531F', '#F8E6D6'],
            'medium'   => ['#8A5A12', '#F7EBCF'], 'low'  => ['#2F6B4A', '#E1EEE4'],
        ];
        list($ink, $wash) = $tones[$severity] ?? $tones['high'];
        $when = wp_date(get_option('date_format') . ' ' . get_option('time_format'));
        $dash = admin_url('admin.php?page=wpmm-dashboard');
        return '<div style="background:' . $wash . '; border-left:4px solid ' . $ink . '; border-radius:8px; padding:14px 18px; margin:0 0 18px;">'
            . '<div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; font-weight:700; color:' . $ink . ';">' . esc_html(ucfirst((string) $severity)) . ' alert</div>'
            . '<div style="font-size:19px; font-weight:700; color:#111318; margin-top:2px;">' . esc_html($label) . '</div></div>'
            . '<p style="margin:0 0 16px; font-size:15px; line-height:1.6; color:#111318; word-break:break-word;">' . nl2br(esc_html($message)) . '</p>'
            . '<table role="presentation" style="width:100%; font-size:13px; margin:0 0 20px; border-collapse:collapse;">'
            . '<tr><td style="color:#5E574C; padding:4px 0; width:70px;">Site</td><td style="padding:4px 0;"><a href="' . esc_url($site) . '" style="color:#702B38;">' . esc_html($site) . '</a></td></tr>'
            . '<tr><td style="color:#5E574C; padding:4px 0;">Time</td><td style="padding:4px 0;">' . esc_html($when) . '</td></tr></table>'
            . '<a href="' . esc_url($dash) . '" style="display:inline-block; background:#111318; color:#FBF8F3; text-decoration:none; padding:11px 22px; border-radius:999px; font-size:14px; font-weight:600;">Open Silent Threads</a>';
    }

    protected static function send_email($to, $subject, $message) {
        WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] ' . $subject, $message);
    }

    protected static function send_webhook($url, $payload) {
        wp_remote_post($url, [
            'timeout' => 8,
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
        ]);
    }

public static function send_waf_attack_report($to = null, $period_days = 7) {
        if (!class_exists('WPMM_Firewall')) return false;
        $settings = self::settings();
        $to = $to ?: ($settings['email_to'] ?? get_option('admin_email'));

        $top_ips = WPMM_Firewall::get_top_attacking_ips('7days', 10);
        $summary = WPMM_Firewall::get_attack_summary();
        $site = home_url();

        $rows_html = '';
        foreach ($top_ips as $row) {
            $rows_html .= '<tr><td><code>' . esc_html($row['ip_address']) . '</code></td><td>' . (int) ($row['block_count'] ?? $row['count'] ?? 0) . '</td></tr>';
        }
        if (empty($top_ips)) {
            $rows_html = '<tr><td colspan="2">No attacking IPs recorded in this period.</td></tr>';
        }

        $body = '
        <div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; max-width:600px; margin:0 auto; color:#111318;">
            <div style="background:#F1EBE1; color:#111318; padding:14px 18px; border-left:4px solid #B58A45; border-radius:8px;">
                <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#8C6A34; font-weight:700;">Silent Threads Security</div>
                <div style="font-size:18px; font-weight:700;">WAF Attack Report - Last 7 Days</div>
            </div>
            <div style="padding:18px 0 0;">
                <p style="font-size:13px;">Site: ' . esc_html($site) . '</p>
                <table style="width:100%; font-size:13px; margin-bottom:16px;">
                    <tr><td style="color:#5E574C;">Requests blocked (7 days)</td><td style="font-weight:700; text-align:right;">' . (int) ($summary['week']['total'] ?? 0) . '</td></tr>
                    <tr><td style="color:#5E574C;">Requests blocked (30 days)</td><td style="font-weight:700; text-align:right;">' . (int) ($summary['month']['total'] ?? 0) . '</td></tr>
                </table>
                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">TOP ATTACKING IPs</div>
                <table style="width:100%; border-collapse:collapse; font-size:12.5px;">
                    <tr style="background:#F3EEE5;"><th style="text-align:left; padding:6px;">IP</th><th style="text-align:left; padding:6px;">Attacks</th></tr>
                    ' . $rows_html . '
                </table>
            </div>
        </div>';

        return WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] WAF Attack Report', $body, ['Content-Type: text/html; charset=UTF-8']);
    }

public static function send_incident_report($incident_id, $to = null) {
        if (!class_exists('WPMM_Incident')) return false;
        $incident = WPMM_Incident::get_incident($incident_id);
        if (!$incident) return false;

        $settings = self::settings();
        $to = $to ?: ($settings['email_to'] ?? get_option('admin_email'));
        $timeline = WPMM_Incident::get_incident_timeline($incident_id);

        $timeline_html = '';
        foreach ($timeline as $ev) {
            $timeline_html .= '<tr><td style="font-size:11px; color:#5E574C;">' . esc_html($ev['event_time']) . '</td><td style="font-size:12.5px;">' . esc_html($ev['description']) . '</td></tr>';
        }
        if (empty($timeline)) {
            $timeline_html = '<tr><td colspan="2">No timeline events recorded.</td></tr>';
        }

        $body = '
        <div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; max-width:600px; margin:0 auto; color:#111318;">
            <div style="background:#F1EBE1; color:#111318; padding:14px 18px; border-left:4px solid #B58A45; border-radius:8px;">
                <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#8C6A34; font-weight:700;">Silent Threads Security</div>
                <div style="font-size:18px; font-weight:700;">Incident Report - WPMM-' . (int) $incident['id'] . '</div>
            </div>
            <div style="padding:18px 0 0;">
                <table style="width:100%; font-size:13px; margin-bottom:16px;">
                    <tr><td style="color:#5E574C;">Title</td><td>' . esc_html($incident['title']) . '</td></tr>
                    <tr><td style="color:#5E574C;">Severity</td><td>' . esc_html(ucfirst($incident['severity'])) . '</td></tr>
                    <tr><td style="color:#5E574C;">Risk Score</td><td>' . (int) $incident['risk_score'] . '/100</td></tr>
                    <tr><td style="color:#5E574C;">Status</td><td>' . esc_html(ucfirst($incident['status'])) . '</td></tr>
                    <tr><td style="color:#5E574C;">First Seen</td><td>' . esc_html($incident['first_seen']) . ' UTC</td></tr>
                    <tr><td style="color:#5E574C;">Last Seen</td><td>' . esc_html($incident['last_seen']) . ' UTC</td></tr>
                </table>
                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">TIMELINE</div>
                <table style="width:100%; border-collapse:collapse;">' . $timeline_html . '</table>
            </div>
        </div>';

        return WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] Incident Report WPMM-' . (int) $incident['id'], $body, ['Content-Type: text/html; charset=UTF-8']);
    }

public static function send_multi_site_report($to = null) {
        if (!class_exists('WPMM_Hub') || !WPMM_Hub::is_enabled()) return false;

        $settings = self::settings();
        $to = $to ?: ($settings['email_to'] ?? get_option('admin_email'));
        $overview = WPMM_Hub::get_overview();
        $sites = WPMM_Hub::get_sites();

        $rows_html = '';
        foreach ($sites as $site) {
            $status_label = $site['status'] === 'unreachable' ? 'Unreachable' : (((int) $site['critical_issues'] > 0) ? 'Critical' : (((int) $site['active_issues'] > 0) ? 'Warning' : 'Healthy'));
            $rows_html .= '<tr><td style="font-size:12.5px;">' . esc_html($site['site_url']) . '</td><td style="font-size:12.5px;">' . esc_html($status_label) . '</td><td style="font-size:12.5px; text-align:right;">' . (int) $site['active_issues'] . '</td></tr>';
        }
        if (empty($sites)) {
            $rows_html = '<tr><td colspan="3">No sites are currently registered in the Hub.</td></tr>';
        }

        $body = '
        <div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; max-width:620px; margin:0 auto; color:#111318;">
            <div style="background:#F1EBE1; color:#111318; padding:14px 18px; border-left:4px solid #B58A45; border-radius:8px;">
                <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#8C6A34; font-weight:700;">Silent Threads Security</div>
                <div style="font-size:18px; font-weight:700;">Multi-Site Security Report</div>
            </div>
            <div style="padding:18px 0 0;">
                <table style="width:100%; font-size:13px; margin-bottom:16px;">
                    <tr><td style="color:#5E574C;">Sites Protected</td><td style="font-weight:700; text-align:right;">' . (int) $overview['total'] . '</td></tr>
                    <tr><td style="color:#5E574C;">Healthy</td><td style="text-align:right;">' . (int) $overview['healthy'] . '</td></tr>
                    <tr><td style="color:#5E574C;">Warning</td><td style="text-align:right;">' . (int) $overview['warning'] . '</td></tr>
                    <tr><td style="color:#9B2C3A; font-weight:700;">Critical</td><td style="text-align:right; font-weight:700; color:#9B2C3A;">' . (int) $overview['critical'] . '</td></tr>
                    <tr><td style="color:#5E574C;">Unreachable</td><td style="text-align:right;">' . (int) $overview['unreachable'] . '</td></tr>
                </table>
                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">SITES</div>
                <table style="width:100%; border-collapse:collapse;">
                    <tr style="background:#F3EEE5;"><th style="text-align:left; padding:6px; font-size:12px;">Site</th><th style="text-align:left; padding:6px; font-size:12px;">Status</th><th style="text-align:right; padding:6px; font-size:12px;">Issues</th></tr>
                    ' . $rows_html . '
                </table>
            </div>
        </div>';

        return WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] Multi-Site Security Report', $body, ['Content-Type: text/html; charset=UTF-8']);
    }

public static function send_malware_report($to = null) {
        if (!class_exists('WPMM_Scanner')) return false;
        $settings = self::settings();
        $to = $to ?: ($settings['email_to'] ?? get_option('admin_email'));

        $summary = WPMM_Scanner::get_summary();
        $findings = array_slice(WPMM_Scanner::get_findings(), 0, 15);

        $rows_html = '';
        foreach ($findings as $f) {
            $rows_html .= '<tr><td style="font-size:12px;"><code>' . esc_html($f['file_path'] ?? '') . '</code></td><td style="font-size:12px;">' . esc_html(ucfirst($f['severity'] ?? '')) . '</td><td style="font-size:12px;">' . esc_html($f['reason'] ?? '') . '</td></tr>';
        }
        if (empty($findings)) {
            $rows_html = '<tr><td colspan="3">No malware findings currently on file - the site is clean per the last scan.</td></tr>';
        }

        $body = '
        <div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; max-width:640px; margin:0 auto; color:#111318;">
            <div style="background:#F1EBE1; color:#111318; padding:14px 18px; border-left:4px solid #B58A45; border-radius:8px;">
                <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#8C6A34; font-weight:700;">Silent Threads Security</div>
                <div style="font-size:18px; font-weight:700;">Malware Report</div>
            </div>
            <div style="padding:18px 0 0;">
                <table style="width:100%; font-size:13px; margin-bottom:16px;">
                    <tr><td style="color:#5E574C;">Active issues</td><td style="font-weight:700; text-align:right;">' . (int) ($summary['active_issues'] ?? 0) . '</td></tr>
                    <tr><td style="color:#5E574C;">Critical issues</td><td style="font-weight:700; text-align:right; color:#9B2C3A;">' . (int) ($summary['critical_issues'] ?? 0) . '</td></tr>
                </table>
                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">FINDINGS (up to 15 shown)</div>
                <table style="width:100%; border-collapse:collapse;">
                    <tr style="background:#F3EEE5;"><th style="text-align:left; padding:6px; font-size:12px;">File</th><th style="text-align:left; padding:6px; font-size:12px;">Severity</th><th style="text-align:left; padding:6px; font-size:12px;">Reason</th></tr>
                    ' . $rows_html . '
                </table>
            </div>
        </div>';

        return WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] Malware Report', $body, ['Content-Type: text/html; charset=UTF-8']);
    }

public static function send_integrity_report($to = null) {
        if (!class_exists('WPMM_File_Integrity')) return false;
        $settings = self::settings();
        $to = $to ?: ($settings['email_to'] ?? get_option('admin_email'));

        $events = array_slice(WPMM_File_Integrity::get_events(), 0, 15);

        $rows_html = '';
        foreach ($events as $e) {
            $rows_html .= '<tr><td style="font-size:12px;"><code>' . esc_html($e['file_path'] ?? '') . '</code></td><td style="font-size:12px;">' . esc_html(ucfirst($e['event_type'] ?? '')) . '</td><td style="font-size:11px; color:#5E574C;">' . esc_html($e['detected_at'] ?? '') . '</td></tr>';
        }
        if (empty($events)) {
            $rows_html = '<tr><td colspan="3">No file-integrity events recorded - no unexpected file changes detected.</td></tr>';
        }

        $body = '
        <div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; max-width:640px; margin:0 auto; color:#111318;">
            <div style="background:#F1EBE1; color:#111318; padding:14px 18px; border-left:4px solid #B58A45; border-radius:8px;">
                <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#8C6A34; font-weight:700;">Silent Threads Security</div>
                <div style="font-size:18px; font-weight:700;">File Integrity / Tampering Report</div>
            </div>
            <div style="padding:18px 0 0;">
                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">RECENT FILE-INTEGRITY EVENTS (up to 15 shown)</div>
                <table style="width:100%; border-collapse:collapse;">
                    <tr style="background:#F3EEE5;"><th style="text-align:left; padding:6px; font-size:12px;">File</th><th style="text-align:left; padding:6px; font-size:12px;">Event</th><th style="text-align:left; padding:6px; font-size:12px;">When</th></tr>
                    ' . $rows_html . '
                </table>
            </div>
        </div>';

        return WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] File Integrity Report', $body, ['Content-Type: text/html; charset=UTF-8']);
    }

public static function send_admin_security_report($to = null) {
        if (!class_exists('WPMM_User_Security')) return false;
        $settings = self::settings();
        $to = $to ?: ($settings['email_to'] ?? get_option('admin_email'));

        $accounts = WPMM_User_Security::scan_admin_accounts();

        $rows_html = '';
        foreach ($accounts as $a) {
            $login = isset($a['user']) && $a['user'] instanceof WP_User ? $a['user']->user_login : 'unknown';
            $flags = !empty($a['flags']) ? implode(', ', $a['flags']) : 'None';
            $rows_html .= '<tr><td style="font-size:12px;">' . esc_html($login) . '</td><td style="font-size:12px;">' . esc_html($flags) . '</td></tr>';
        }
        if (empty($accounts)) {
            $rows_html = '<tr><td colspan="2">No administrator accounts found.</td></tr>';
        }

        $body = '
        <div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; max-width:640px; margin:0 auto; color:#111318;">
            <div style="background:#F1EBE1; color:#111318; padding:14px 18px; border-left:4px solid #B58A45; border-radius:8px;">
                <div style="font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#8C6A34; font-weight:700;">Silent Threads Security</div>
                <div style="font-size:18px; font-weight:700;">Admin Security Report</div>
            </div>
            <div style="padding:18px 0 0;">
                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">ADMINISTRATOR ACCOUNTS (' . count($accounts) . ')</div>
                <table style="width:100%; border-collapse:collapse;">
                    <tr style="background:#F3EEE5;"><th style="text-align:left; padding:6px; font-size:12px;">Login</th><th style="text-align:left; padding:6px; font-size:12px;">Flags</th></tr>
                    ' . $rows_html . '
                </table>
            </div>
        </div>';

        return WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] Admin Security Report', $body, ['Content-Type: text/html; charset=UTF-8']);
    }

public static function send_critical_incident_email($incident_id) {
        $settings = self::settings();
        if (empty($settings['email_enabled']) || empty($settings['email_to'])) return;
        if (!class_exists('WPMM_Incident')) return;

        $incident = WPMM_Incident::get_incident($incident_id);
        if (!$incident) return;

        $site = home_url();
        $timestamp = current_time('mysql', true) . ' UTC';
        $stages = json_decode($incident['kill_chain_stages'] ?? '[]', true) ?: [];
        $ips = json_decode($incident['source_ips'] ?? '[]', true) ?: [];
        $signal_types = json_decode($incident['signal_types'] ?? '[]', true) ?: [];
        $timeline = class_exists('WPMM_Incident') ? WPMM_Incident::get_incident_timeline($incident_id) : [];

        $containment_actions = [];
        if (class_exists('WPMM_Firewall')) {
            foreach ($ips as $ip) {
                if (WPMM_Firewall::is_blocked($ip)) $containment_actions[] = "IP Blocked ({$ip})";
            }
        }

        $subject = "[CRITICAL] Silent Threads Security \xe2\x80\x94 Active Attack Detected on " . wp_parse_url($site, PHP_URL_HOST);

        $stage_html = '';
        foreach ($stages as $stage) {
            $stage_html .= '<span style="display:inline-block; background:#F6E3E5; color:#9B2C3A; border:1px solid #9B2C3A; border-radius:14px; padding:4px 10px; font-size:11px; font-weight:600; margin:2px;">' . esc_html($stage) . '</span> ';
        }

        $signals_html = '';
        foreach ($signal_types as $type) {
            $signals_html .= '<li>' . esc_html(str_replace('_', ' ', $type)) . '</li>';
        }

        $actions_html = empty($containment_actions)
            ? '<li>No automatic containment action was taken (containment may be disabled, or already handled by IP-independent means).</li>'
            : implode('', array_map(function ($a) { return '<li>' . esc_html($a) . '</li>'; }, $containment_actions));

        $body = '
        <div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; max-width:640px; margin:0 auto; color:#111318;">
            <div style="background:#702B38; color:#FBF8F3; padding:16px 20px; border-left:4px solid #B58A45; border-radius:8px;">
                <div style="font-size:13px; opacity:0.9;">Silent Threads Security \xe2\x80\x94 Security Operations Alert</div>
                <div style="font-size:20px; font-weight:700; margin-top:4px;">THREAT LEVEL: CRITICAL</div>
            </div>
            <div style="padding:18px 0 0;">
                <table style="width:100%; font-size:13px; margin-bottom:18px;">
                    <tr><td style="color:#5E574C; padding:3px 0; width:120px;">Site</td><td style="font-weight:600;">' . esc_html($site) . '</td></tr>
                    <tr><td style="color:#5E574C; padding:3px 0;">Incident ID</td><td style="font-weight:600;">WPMM-' . (int) $incident['id'] . '</td></tr>
                    <tr><td style="color:#5E574C; padding:3px 0;">Time</td><td>' . esc_html($timestamp) . '</td></tr>
                    <tr><td style="color:#5E574C; padding:3px 0;">Status</td><td style="font-weight:600;">' . esc_html(ucfirst($incident['status'])) . '</td></tr>
                    <tr><td style="color:#5E574C; padding:3px 0;">Risk Score</td><td style="font-weight:600;">' . (int) $incident['risk_score'] . '/100</td></tr>
                </table>

                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">ATTACK KILL CHAIN</div>
                <div style="margin-bottom:18px;">' . ($stage_html ?: '<span style="color:#6F675A; font-size:12px;">No specific stages mapped yet.</span>') . '</div>

                <div style="font-weight:700; font-size:13px; margin-bottom:8px;">DETECTION</div>
                <div style="font-size:13px; margin-bottom:4px;">' . esc_html($incident['title']) . '</div>
                <ul style="font-size:12.5px; color:#4A4339; margin-top:4px; padding-left:20px;">' . $signals_html . '</ul>

                <div style="font-weight:700; font-size:13px; margin:14px 0 8px;">SOURCE</div>
                <div style="font-size:12.5px; color:#4A4339;">IP(s): ' . (empty($ips) ? 'None recorded' : esc_html(implode(', ', $ips))) . '</div>

                <div style="font-weight:700; font-size:13px; margin:14px 0 8px;">ACTIONS TAKEN</div>
                <ul style="font-size:12.5px; color:#4A4339; margin-top:4px; padding-left:20px;">' . $actions_html . '</ul>

                <div style="margin-top:20px; padding-top:16px; border-top:1px solid #DED6C8;">
                    <a href="' . esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=incidents&incident_id=' . (int) $incident['id'])) . '" style="display:inline-block; background:#111318; color:#FBF8F3; text-decoration:none; padding:10px 18px; border-radius:6px; font-size:13px; font-weight:600;">Investigate in Security Center &rarr;</a>
                </div>
            </div>
            <div style="text-align:center; font-size:11px; color:#6F675A; margin-top:14px;">
                Silent Threads Security \xe2\x80\x94 Security Operations Platform<br>
                Report generated: ' . esc_html($timestamp) . '
            </div>
        </div>';

        WPMM_Email_Template::mail($settings['email_to'], $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
    }

    public static function handle_send_waf_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_send_waf_report');
        self::send_waf_attack_report();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=firewall&waf_report_sent=1'));
        exit;
    }

    public static function handle_send_incident_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_send_incident_report');
        $incident_id = isset($_POST['incident_id']) ? absint(wp_unslash($_POST['incident_id'])) : 0;
        self::send_incident_report($incident_id);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=incidents&incident_id=' . $incident_id . '&report_sent=1'));
        exit;
    }

    public static function handle_send_multi_site_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_send_multi_site_report');
        self::send_multi_site_report();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=hub&multi_site_report_sent=1'));
        exit;
    }

    public static function handle_send_malware_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_send_malware_report');
        self::send_malware_report();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=malware-scanner&malware_report_sent=1'));
        exit;
    }

    public static function handle_send_integrity_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_send_integrity_report');
        self::send_integrity_report();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=file-integrity&integrity_report_sent=1'));
        exit;
    }

    public static function handle_send_admin_security_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_send_admin_security_report');
        self::send_admin_security_report();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=login-security&admin_report_sent=1'));
        exit;
    }

    public static function handle_save_settings() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_notification_settings');

        $settings = [
            'email_enabled'   => isset($_POST['email_enabled']),
            'email_to'        => isset($_POST['email_to']) ? sanitize_email(wp_unslash($_POST['email_to'])) : get_option('admin_email'),
            'slack_enabled'   => isset($_POST['slack_enabled']),
            'slack_webhook'   => esc_url_raw(wp_unslash($_POST['slack_webhook'] ?? '')),
            'teams_enabled'   => isset($_POST['teams_enabled']),
            'teams_webhook'   => esc_url_raw(wp_unslash($_POST['teams_webhook'] ?? '')),
            'discord_enabled' => isset($_POST['discord_enabled']),
            'discord_webhook' => esc_url_raw(wp_unslash($_POST['discord_webhook'] ?? '')),
            'custom_enabled'  => isset($_POST['custom_enabled']),
            'custom_webhook'  => esc_url_raw(wp_unslash($_POST['custom_webhook'] ?? '')),
            'min_severity'    => in_array(isset($_POST['min_severity']) ? sanitize_text_field(wp_unslash($_POST['min_severity'])) : '', ['low', 'medium', 'high', 'critical'], true) ? sanitize_text_field(wp_unslash($_POST['min_severity'])) : 'high',
        ];

        update_option('wpmm_notification_settings', $settings);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=general&saved=1') . '#notifications');
        exit;
    }

    public static function handle_test_notification() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_test_notification');

        $settings = self::settings();
        $to = $settings['email_to'] ?? get_option('admin_email');
        $result = WPMM_Email_Template::mail($to, '[' . wp_specialchars_decode(get_bloginfo('name')) . '] Test Alert', "This is a test alert from Silent Threads Security - if you received this, the channel is working.\n\nSite: " . home_url());

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('alert_sent', 'test', 'Test alert - ' . ($result ? 'accepted by the mail system (WordPress cannot confirm inbox delivery)' : 'could not be sent (the server\'s outgoing mail may not be set up; see Settings > Email delivery)'));
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=general&tested=' . ($result ? '1' : 'failed')) . '#notifications');
        exit;
    }


}
