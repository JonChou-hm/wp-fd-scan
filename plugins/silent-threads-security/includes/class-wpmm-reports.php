<?php
if (!defined('ABSPATH')) exit;

class WPMM_Reports {

    const TABLE = 'wpmm_reports';

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            period_start DATETIME NOT NULL,
            period_end DATETIME NOT NULL,
            html_content LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        dbDelta($sql);
    }

    public static function init() {
        add_action('admin_post_wpmm_generate_report', [__CLASS__, 'handle_generate_report']);
        add_action('admin_post_wpmm_save_weekly_report_email', [__CLASS__, 'handle_save_email_setting']);
        add_action('admin_post_wpmm_save_daily_digest_setting', [__CLASS__, 'handle_save_daily_digest_setting']);
        add_action('admin_post_wpmm_view_report', [__CLASS__, 'handle_view_report']);
        add_action('admin_post_wpmm_delete_report', [__CLASS__, 'handle_delete_report']);

        add_action('wpmm_weekly_report_event', [__CLASS__, 'generate_weekly_report']);
        if (!wp_next_scheduled('wpmm_weekly_report_event')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'wpmm_weekly', 'wpmm_weekly_report_event');
        }

        add_action('wpmm_daily_digest_event', [__CLASS__, 'generate_daily_digest']);
        if (!wp_next_scheduled('wpmm_daily_digest_event')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'wpmm_daily_digest_event');
        }
    }

    public static function generate_weekly_report() {
        $report_id = self::generate_report(gmdate('Y-m-d 00:00:00', time() - 7 * DAY_IN_SECONDS), current_time('mysql', true), 'Weekly Security Report');
        if ($report_id) {
            self::maybe_email_report($report_id);
        }
        return $report_id;
    }

    const OPTION_DAILY_DIGEST_ENABLED = 'wpmm_daily_digest_email_enabled';

    public static function is_daily_digest_enabled() {
        return (bool) get_option(self::OPTION_DAILY_DIGEST_ENABLED, false);
    }

    public static function generate_daily_digest() {
        if (!self::is_daily_digest_enabled()) return null;
        $report_id = self::generate_report(gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS), current_time('mysql', true), 'Daily Security Digest', true);
        if ($report_id) {
            self::maybe_email_report($report_id, self::is_daily_digest_enabled());
        }
        return $report_id;
    }

    public static function handle_save_daily_digest_setting() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_daily_digest_setting');
        update_option(self::OPTION_DAILY_DIGEST_ENABLED, isset($_POST['enabled']) ? '1' : '0');
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=reports&saved=1'));
        exit;
    }

    const OPTION_EMAIL_ENABLED = 'wpmm_weekly_report_email_enabled';

    public static function is_email_enabled() {
        return (bool) get_option(self::OPTION_EMAIL_ENABLED, false);
    }

public static function maybe_email_report($report_id, $is_enabled = null) {
        $enabled = $is_enabled !== null ? $is_enabled : self::is_email_enabled();
        if (!$enabled) return;

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT title, html_content FROM %i WHERE id = %d", $wpdb->prefix . self::TABLE, $report_id), ARRAY_A);
        if (!$row) return;

        $settings = get_option('wpmm_notification_settings', []);
        $to = $settings['email_to'] ?? get_option('admin_email');
        $site_name = wp_specialchars_decode(get_bloginfo('name'));

        add_filter('wp_mail_content_type', [__CLASS__, 'set_html_content_type']);
        $wpmm_sent = WPMM_Email_Template::mail($to, '[' . $site_name . '] ' . $row['title'], $row['html_content']);
        remove_filter('wp_mail_content_type', [__CLASS__, 'set_html_content_type']);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('weekly_report_emailed', $to, $wpmm_sent
                ? "Weekly security report handed to the mail system for {$to}."
                : "Weekly security report could not be emailed to {$to} (the server's outgoing mail refused it).");
        }
    }

    public static function set_html_content_type() {
        return 'text/html';
    }

    public static function generate_report($period_start, $period_end, $title = 'Security Report', $is_daily_digest = false) {
        global $wpdb;

        $summary = WPMM_Scanner::get_summary();
        $hardening = class_exists('WPMM_Hardening') ? WPMM_Hardening::get_score() : ['on' => 0, 'total' => 0, 'percent' => 0];
        $fw_summary = class_exists('WPMM_Firewall') ? WPMM_Firewall::get_attack_summary() : null;
        $top_ips = class_exists('WPMM_Firewall') ? WPMM_Firewall::get_top_attacking_ips('7days', 10) : [];

        $login_activity = class_exists('WPMM_User_Security')
            ? $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_login_activity WHERE created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT 200",
                $period_start, $period_end
              ), ARRAY_A)
            : [];

        $activity_log = class_exists('WPMM_Activity_Log')
            ? $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_activity_log WHERE created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT 100",
                $period_start, $period_end
              ), ARRAY_A)
            : [];

        $findings = WPMM_Scanner::get_findings();

$active_issues = (int) $summary['active_issues'];
        $critical_issues = (int) $summary['critical_issues'];
        $overall_security_score = max(0, min(100, 100 - $active_issues * 5 - $critical_issues * 10));

$attack_surface_score = class_exists('WPMM_Attack_Surface') ? WPMM_Attack_Surface::get_score() : null;
        $attack_surface_findings = class_exists('WPMM_Attack_Surface') ? WPMM_Attack_Surface::get_findings('open') : [];

        $vulnerability_findings = class_exists('WPMM_Vulnerability_Scanner')
            ? array_filter(WPMM_Vulnerability_Scanner::get_findings(), function ($v) { return $v['status'] === 'outdated'; })
            : [];

        $persistence_findings = class_exists('WPMM_Persistence_Scanner') ? WPMM_Persistence_Scanner::get_findings('open') : [];

        $db_findings = class_exists('WPMM_DB_Scanner') ? WPMM_DB_Scanner::get_findings('new') : [];

        $config_findings = class_exists('WPMM_Configuration_Security') ? WPMM_Configuration_Security::get_findings('open') : [];

$secret_findings = class_exists('WPMM_Secret_Scanner') ? WPMM_Secret_Scanner::get_findings('open') : [];

        $outbound_connections = class_exists('WPMM_Outbound_Monitor')
            ? array_filter(WPMM_Outbound_Monitor::get_connections(), function ($c) { return (int) $c['risk_score'] >= 30; })
            : [];

        $incidents = class_exists('WPMM_Incident') ? WPMM_Incident::get_incidents('open', 20) : [];

        $admin_risk = [];
        if (class_exists('WPMM_User_Security')) {
            foreach (get_users(['role' => 'administrator']) as $user) {
                $risk = WPMM_User_Security::calculate_admin_risk($user->ID);
                if ($risk['level'] !== 'low') {
                    $admin_risk[] = ['login' => $user->user_login, 'level' => $risk['level'], 'reasons' => $risk['reasons']];
                }
            }
        }

        $config_drift = class_exists('WPMM_Security_Baseline') ? WPMM_Security_Baseline::get_config_drift() : null;
        $fuzzy_signature_count = class_exists('WPMM_FuzzyHash') ? count(WPMM_FuzzyHash::get_signatures()) : 0;

        $recommendations = [];
        if ($hardening['percent'] < 100 && class_exists('WPMM_Hardening')) {
            foreach (WPMM_Hardening::get_checks() as $key => $meta) {
                if (!WPMM_Hardening::is_enabled($key)) {
                    $recommendations[] = 'Enable "' . $meta['label'] . '" in the Hardening Center.';
                }
            }
        }
        if ($summary['critical_issues'] > 0) {
            $recommendations[] = 'Review and resolve ' . $summary['critical_issues'] . ' critical malware finding(s) on the Findings page.';
        }
        if (!empty($vulnerability_findings)) {
            $recommendations[] = 'Update ' . count($vulnerability_findings) . ' outdated plugin/theme(s) - outdated software is the most common way sites get compromised.';
        }
        if (!empty($incidents)) {
            $recommendations[] = count($incidents) . ' open security incident(s) need review in the Security Center.';
        }
        if (!empty($admin_risk)) {
            $recommendations[] = count($admin_risk) . ' administrator account(s) flagged with elevated risk - review under User Security.';
        }
        if ($config_drift && (!empty($config_drift['new_defines']) || !empty($config_drift['new_htaccess_rules']))) {
            $recommendations[] = 'wp-config.php or .htaccess changed since the last security baseline - review under Security Baseline.';
        }
        if (empty($recommendations)) {
            $recommendations[] = 'No specific recommendations - this site is following the checked security practices.';
        }

        $html = self::render_report_html([
            'title'            => $title,
            'is_daily_digest'  => $is_daily_digest,
            'site_url'         => $summary['site_url'],
            'period_start'     => $period_start,
            'period_end'       => $period_end,
            'summary'          => $summary,
            'hardening'        => $hardening,
            'overall_security_score' => $overall_security_score,
            'fw_summary'       => $fw_summary,
            'top_ips'          => $top_ips,
            'login_activity'   => $login_activity,
            'activity_log'     => $activity_log,
            'findings'         => $findings,
            'recommendations'  => $recommendations,
            'attack_surface_score'    => $attack_surface_score,
            'attack_surface_findings' => $attack_surface_findings,
            'vulnerability_findings'  => array_values($vulnerability_findings),
            'persistence_findings'    => $persistence_findings,
            'db_findings'             => $db_findings,
            'config_findings'         => $config_findings,
            'secret_findings'         => $secret_findings,
            'outbound_connections'    => array_values($outbound_connections),
            'incidents'               => $incidents,
            'admin_risk'              => $admin_risk,
            'config_drift'            => $config_drift,
            'fuzzy_signature_count'   => $fuzzy_signature_count,
        ]);

        $wpdb->insert($wpdb->prefix . self::TABLE, [
            'title'         => $title,
            'period_start'  => $period_start,
            'period_end'    => $period_end,
            'html_content'  => $html,
            'created_at'    => current_time('mysql', true),
        ]);

        return $wpdb->insert_id;
    }

    protected static function render_report_html($data) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?php echo esc_html($data['title']); ?></title>
        <?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- standalone HTML report for email/print; external stylesheets are not available there, inline CSS is required. ?>
        <style>
            :root {
                --wpmm-primary: #702B38; --wpmm-heading: #111318; --wpmm-text: #2A2620;
                --wpmm-text-secondary: #5E574C; --wpmm-border: #DED6C8; --wpmm-bg: #F3EEE5;
                --wpmm-card: #FBF8F3; --wpmm-critical: #9B2C3A; --wpmm-high: #B5531F;
                --wpmm-medium: #8A5A12; --wpmm-low: #2F6B4A;
            }
            * { box-sizing: border-box; }
            body { font-family: -apple-system, 'Segoe UI', sans-serif; color: #2A2620; background: #F3EEE5; margin: 0; line-height: 1.55; }
            .wpmm-report-wrap { max-width: 880px; margin: 0 auto; padding: 24px 20px 60px; }
            .wpmm-report-header { background: #FBF8F3; border-radius: 14px; padding: 24px 28px; margin-bottom: 16px; border: 1px solid #DED6C8; }
            h1 { font-size: 22px; color: #111318; margin: 0 0 6px; }
            .meta { color: #5E574C; font-size: 12.5px; margin: 0; }
            h2 { font-size: 15px; color: #111318; margin: 0 0 12px; display: flex; align-items: center; gap: 8px; }
            .wpmm-report-card { background: #FBF8F3; border: 1px solid #DED6C8; border-radius: 14px; padding: 18px 22px; margin-bottom: 14px; }
            table { width: 100%; border-collapse: collapse; margin: 8px 0 0; font-size: 12.5px; }
            th, td { border-bottom: 1px solid #DED6C8; padding: 7px 10px; text-align: left; vertical-align: top; }
            th { background: #F3EEE5; font-weight: 600; color: #5E574C; font-size: 11px; text-transform: uppercase; letter-spacing: 0.03em; }
            tr:last-child td { border-bottom: none; }
            .score { font-size: 42px; font-weight: 800; margin: 4px 0; }
            .wpmm-stat-row { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
            .wpmm-stat-box { flex: 1 1 120px; background: #F3EEE5; border-radius: 10px; padding: 10px 14px; }
            .wpmm-stat-box .n { font-size: 20px; font-weight: 700; color: #111318; }
            .wpmm-stat-box .l { font-size: 11px; color: #5E574C; }
            .pill { display: inline-block; padding: 2px 9px; border-radius: 20px; font-size: 11px; font-weight: 600; }
            .pill-critical { background: #F6E3E5; color: #9B2C3A; }
            .pill-high { background: #F8E6D6; color: #B5531F; }
            .pill-medium { background: #F7EBCF; color: #8A5A12; }
            .pill-low { background: #E1EEE4; color: #2F6B4A; }
            .pill-neutral { background: #DED6C8; color: #5E574C; }
            /* Jump-nav: sticky so it's always reachable no matter how far
               down a long report someone has scrolled - the entire point
               being addressed here is "too long to find anything in". */
            .wpmm-jumpnav { position: sticky; top: 0; z-index: 10; background: rgba(255,255,255,0.97); backdrop-filter: blur(4px); border-bottom: 1px solid #DED6C8; padding: 10px 20px; display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 16px; }
            .wpmm-jumpnav a { font-size: 11.5px; color: #2A2620; text-decoration: none; padding: 5px 11px; border-radius: 20px; background: #F3EEE5; white-space: nowrap; }
            .wpmm-jumpnav a:hover { background: #702B38; color: #fff; }
            /* Native <details>/<summary> - works with zero JavaScript,
               which matters here since this file is downloaded/emailed
               and opened standalone, not always inside a full browser
               tab with scripts enabled. */
            details > summary { cursor: pointer; font-weight: 600; color: #702B38; font-size: 12.5px; padding: 4px 0; list-style: none; }
            details > summary::-webkit-details-marker { display: none; }
            details > summary::before { content: '▸ '; }
            details[open] > summary::before { content: '▾ '; }
            .wpmm-recs li { margin-bottom: 6px; }
            /* Phones: keep the report inside the screen; wide tables scroll inside their card. */
            @media only screen and (max-width: 600px) {
                .wpmm-report-wrap { padding: 14px 10px 40px; }
                .wpmm-report-header, .wpmm-report-card { padding: 14px 14px; border-radius: 10px; }
                h1 { font-size: 19px; }
                table { display: block; width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
                th, td { padding: 6px 7px; word-break: break-word; }
                th, .pill { white-space: nowrap; word-break: normal; }
                td { min-width: 120px; }
                td:first-child { min-width: 170px; }
                .wpmm-jumpnav { overflow-x: auto; flex-wrap: nowrap; padding: 8px 10px; }
                .score { font-size: 34px; }
                code, pre { white-space: pre-wrap; word-break: break-all; }
            }
            @media print {
                body { background: #fff; }
                .wpmm-jumpnav { display: none; }
                .wpmm-report-card { border: 1px solid #ccc; break-inside: avoid; }
                details { display: block; }
                details > summary::before { content: ''; }
            }
        </style>
        </head>
        <body>
        <div style="background:#111318;padding:16px 20px;border-bottom:3px solid #B58A45;"><div style="max-width:880px;margin:0 auto;"><img src="<?php echo esc_url(WPMM_PLUGIN_URL . 'assets/brand/logo-email.png'); ?>" width="200" alt="Silent Threads" style="display:block;width:200px;max-width:60%;height:auto;border:0;color:#E8E1D5;font:700 18px Arial,sans-serif;"></div></div>
        <?php
        $score = (int) $data['overall_security_score'];
        $score_color = $score >= 80 ? '#2F6B4A' : ($score >= 50 ? '#8A5A12' : '#9B2C3A');

$has = [
            'incidents'     => !empty($data['incidents']),
            'findings'      => true, 
            'attack'        => !empty($data['attack_surface_findings']),
            'vuln'          => !empty($data['vulnerability_findings']),
            'persistence'   => !empty($data['persistence_findings']),
            'db'            => !empty($data['db_findings']),
            'config'        => !empty($data['config_findings']) || ($data['config_drift'] && (!empty($data['config_drift']['new_defines']) || !empty($data['config_drift']['new_htaccess_rules']))),
            'secrets'       => !empty($data['secret_findings']),
            'outbound'      => !empty($data['outbound_connections']),
            'admin_risk'    => !empty($data['admin_risk']),
            'firewall'      => (bool) $data['fw_summary'],
            'top_ips'       => true,
            'logins'        => true,
            'actions'       => true,
            'recs'          => true,
        ];
        $labels = [
            'incidents' => 'Incidents', 'findings' => 'Malware Findings', 'attack' => 'Attack Surface',
            'vuln' => 'Vulnerabilities', 'persistence' => 'Persistence', 'db' => 'Database',
            'config' => 'Configuration', 'secrets' => 'Secrets', 'outbound' => 'Outbound',
            'admin_risk' => 'Admin Risk', 'firewall' => 'Firewall', 'top_ips' => 'Top IPs',
            'logins' => 'Logins', 'actions' => 'Actions Taken', 'recs' => 'Recommendations',
        ];
        ?>
        <div class="wpmm-jumpnav">
            <?php foreach ($labels as $key => $label): if (empty($has[$key])) continue; ?>
                <a href="#sec-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </div>

        <div class="wpmm-report-wrap">
            <div class="wpmm-report-header">
                <h1><?php echo esc_html($data['title']); ?></h1>
                <p class="meta">Site: <?php echo esc_html($data['site_url']); ?> &nbsp;&bull;&nbsp;
                Period: <?php echo esc_html($data['period_start']); ?> to <?php echo esc_html($data['period_end']); ?> UTC &nbsp;&bull;&nbsp;
                Generated: <?php echo esc_html(current_time('mysql', true)); ?> UTC</p>
            </div>

            <?php if (!empty($data['is_daily_digest'])): ?>
                <div class="wpmm-report-card" style="background:#FBF8F3; border-left:4px solid #702B38;">
                    <h2>Executive Summary</h2>
                    <?php
                    $blocked_count = (int) ($data['fw_summary']['today']['total'] ?? 0);
                    $unique_ip_count = count($data['top_ips']);
                    $critical_incident_count = count(array_filter($data['incidents'], function ($i) { return $i['severity'] === 'critical'; }));
                    $critical_findings_count = (int) $data['summary']['critical_issues'];
                    $summary_parts = [];
                    $summary_parts[] = $blocked_count > 0
                        ? "Your site blocked {$blocked_count} malicious request(s) during the last 24 hours."
                        : 'No malicious requests were blocked by the firewall in the last 24 hours.';
                    if ($unique_ip_count > 0) {
                        $summary_parts[] = "{$unique_ip_count} unique IP(s) generated attack traffic in this period.";
                    }
                    if ($critical_incident_count > 0) {
                        $summary_parts[] = "{$critical_incident_count} critical security incident(s) " . ($critical_incident_count === 1 ? 'is' : 'are') . ' currently open and require review.';
                    }
                    $summary_parts[] = $critical_findings_count > 0
                        ? "{$critical_findings_count} confirmed critical malware finding(s) remain unresolved."
                        : 'No confirmed active malware findings remain open.';
                    ?>
                    <p style="font-size:13.5px; line-height:1.6;"><?php echo esc_html(implode(' ', $summary_parts)); ?></p>
                </div>
            <?php endif; ?>

            <div class="wpmm-report-card">
                <h2>Security Score</h2>
                <p class="score" style="color:<?php echo esc_attr($score_color); ?>;"><?php echo esc_html($score); ?>%</p>
                <?php if ((int) $data['summary']['critical_issues'] > 0): ?>
                    <p style="color:#9B2C3A; font-weight:700; font-size:13px;">&#9888; This site currently has <?php echo (int) $data['summary']['critical_issues']; ?> CRITICAL malware finding(s) open. A low score here means the site needs immediate attention regardless of how many protective features are enabled below.</p>
                <?php endif; ?>
                <p style="font-size:13px;">Hardening: <?php echo (int) $data['hardening']['on']; ?> of <?php echo (int) $data['hardening']['total']; ?> protective checks enabled <em>(a separate measure from the score above - protective features being on doesn't mean the site is currently clean)</em>.</p>

                <div class="wpmm-stat-row">
                    <div class="wpmm-stat-box"><div class="n"><?php echo (int) $data['summary']['active_issues']; ?></div><div class="l">Active Issues</div></div>
                    <div class="wpmm-stat-box"><div class="n"><?php echo (int) $data['summary']['critical_issues']; ?></div><div class="l">Critical</div></div>
                    <?php if ($data['attack_surface_score'] !== null): ?>
                    <div class="wpmm-stat-box"><div class="n"><?php echo (int) $data['attack_surface_score']; ?>%</div><div class="l">Attack Surface</div></div>
                    <?php endif; ?>
                    <?php if (!empty($data['incidents'])): ?>
                    <div class="wpmm-stat-box"><div class="n"><?php echo count($data['incidents']); ?></div><div class="l">Open Incidents</div></div>
                    <?php endif; ?>
                    <?php if ($data['fw_summary']): ?>
                    <div class="wpmm-stat-box"><div class="n"><?php echo (int) $data['fw_summary']['week']['total']; ?></div><div class="l">Firewall Blocks (Week)</div></div>
                    <?php endif; ?>
                </div>
            </div>

            <?php

$pill = function ($value) {
                $v = strtolower((string) $value);
                $class = in_array($v, ['critical', 'high', 'medium', 'low'], true) ? 'pill-' . $v : 'pill-neutral';
                return '<span class="pill ' . $class . '">' . esc_html(ucfirst($value)) . '</span>';
            };
            ?>

            <?php if ($has['incidents']): ?>
            <div class="wpmm-report-card" id="sec-incidents">
                <h2>Open Security Incidents (<?php echo count($data['incidents']); ?>)</h2>
                <table>
                    <tr><th>Title</th><th>Severity</th><th>Confidence</th><th>First Seen</th></tr>
                    <?php foreach ($data['incidents'] as $inc): ?>
                        <tr><td><?php echo esc_html($inc['title']); ?></td><td><?php echo wp_kses($pill($inc['severity']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($inc['confidence']); ?></td><td><?php echo esc_html($inc['first_seen']); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <div class="wpmm-report-card" id="sec-findings">
                <h2>Malware Findings <?php echo !empty($data['findings']) ? '(' . count($data['findings']) . ')' : ''; ?></h2>
                <?php if (empty($data['findings'])): ?>
                    <p>No findings on this site.</p>
                <?php else: ?>
                    <?php

$findings_shown = array_slice($data['findings'], 0, 15);
                    $findings_rest = array_slice($data['findings'], 15, 15);
                    ?>
                    <table>
                        <tr><th>File</th><th>Severity</th><th>Reason</th><th>Status</th></tr>
                        <?php foreach ($findings_shown as $f): ?>
                            <tr><td><?php echo esc_html($f['file_path']); ?></td><td><?php echo wp_kses($pill($f['severity']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($f['reason']); ?></td><td><?php echo esc_html($f['status']); ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                    <?php if (!empty($findings_rest)): ?>
                    <details>
                        <summary>Show <?php echo count($findings_rest); ?> more finding(s)</summary>
                        <table>
                            <?php foreach ($findings_rest as $f): ?>
                                <tr><td><?php echo esc_html($f['file_path']); ?></td><td><?php echo wp_kses($pill($f['severity']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($f['reason']); ?></td><td><?php echo esc_html($f['status']); ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                    </details>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if ($has['attack']): ?>
            <div class="wpmm-report-card" id="sec-attack">
                <h2>Attack Surface Findings (<?php echo count($data['attack_surface_findings']); ?>)</h2>
                <table>
                    <tr><th>Category</th><th>Severity</th><th>Description</th></tr>
                    <?php foreach (array_slice($data['attack_surface_findings'], 0, 20) as $f): ?>
                        <tr><td><?php echo esc_html($f['category']); ?></td><td><?php echo wp_kses($pill($f['severity']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($f['description']); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($has['vuln']): ?>
            <div class="wpmm-report-card" id="sec-vuln">
                <h2>Outdated Plugins/Themes - Vulnerability Risk (<?php echo count($data['vulnerability_findings']); ?>)</h2>
                <table>
                    <tr><th>Component</th><th>Type</th><th>Installed</th><th>Latest</th></tr>
                    <?php foreach ($data['vulnerability_findings'] as $v): ?>
                        <tr><td><?php echo esc_html($v['component_name']); ?></td><td><?php echo esc_html($v['component_type']); ?></td><td><?php echo esc_html($v['installed_version']); ?></td><td><?php echo esc_html($v['latest_version']); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($has['persistence']): ?>
            <div class="wpmm-report-card" id="sec-persistence">
                <h2>Persistence Findings (<?php echo count($data['persistence_findings']); ?>)</h2>
                <table>
                    <tr><th>Category</th><th>Item</th><th>Risk</th></tr>
                    <?php foreach (array_slice($data['persistence_findings'], 0, 20) as $p): ?>
                        <tr><td><?php echo esc_html($p['category']); ?></td><td><?php echo esc_html($p['item']); ?></td><td><?php echo wp_kses($pill($p['risk']), WPMM_Kses::allowed()); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($has['db']): ?>
            <div class="wpmm-report-card" id="sec-db">
                <h2>Database Findings (<?php echo count($data['db_findings']); ?>)</h2>
                <table>
                    <tr><th>Table</th><th>Column</th><th>Severity</th><th>Reason</th></tr>
                    <?php foreach (array_slice($data['db_findings'], 0, 20) as $d): ?>
                        <tr><td><?php echo esc_html($d['table_name']); ?></td><td><?php echo esc_html($d['column_name']); ?></td><td><?php echo wp_kses($pill($d['severity']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($d['reason']); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($has['config']): ?>
            <div class="wpmm-report-card" id="sec-config">
                <h2>Configuration</h2>
                <?php if (!empty($data['config_findings'])): ?>
                <table>
                    <tr><th>Severity</th><th>Description</th></tr>
                    <?php foreach ($data['config_findings'] as $c): ?>
                        <tr><td><?php echo wp_kses($pill($c['severity']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($c['description']); ?></td></tr>
                    <?php endforeach; ?>
                </table>
                <?php endif; ?>
                <?php if ($data['config_drift'] && (!empty($data['config_drift']['new_defines']) || !empty($data['config_drift']['new_htaccess_rules']))): ?>
                    <p style="font-size:12.5px; margin-top:10px;"><strong>Changes since baseline:</strong></p>
                    <?php if (!empty($data['config_drift']['new_defines'])): ?>
                        <p style="font-size:12.5px;">New wp-config.php constants: <?php echo esc_html(implode(', ', $data['config_drift']['new_defines'])); ?> (names only - values are never recorded)</p>
                    <?php endif; ?>
                    <?php if (!empty($data['config_drift']['new_htaccess_rules'])): ?>
                        <p style="font-size:12.5px;">New .htaccess rules: <?php echo esc_html(implode('; ', $data['config_drift']['new_htaccess_rules'])); ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($has['secrets']): ?>
            <div class="wpmm-report-card" id="sec-secrets">
                <h2>Exposed Secrets - Masked (<?php echo count($data['secret_findings']); ?>)</h2>
                <table>
                    <tr><th>File</th><th>Type</th><th>Masked Value</th></tr>
                    <?php foreach ($data['secret_findings'] as $s): ?>
                        <tr><td><?php echo esc_html($s['file_path']); ?></td><td><?php echo esc_html($s['secret_type']); ?></td><td><code><?php echo esc_html($s['masked_fingerprint']); ?></code></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($has['outbound']): ?>
            <div class="wpmm-report-card" id="sec-outbound">
                <h2>Notable Outbound Connections (<?php echo count($data['outbound_connections']); ?>)</h2>
                <table>
                    <tr><th>Domain</th><th>Source</th><th>Risk Score</th></tr>
                    <?php foreach ($data['outbound_connections'] as $o): ?>
                        <tr><td><?php echo esc_html($o['domain']); ?></td><td><?php echo esc_html($o['source'] ?: 'Unknown'); ?></td><td><?php echo (int) $o['risk_score']; ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($has['admin_risk']): ?>
            <div class="wpmm-report-card" id="sec-admin_risk">
                <h2>Administrator Risk (<?php echo count($data['admin_risk']); ?>)</h2>
                <table>
                    <tr><th>Username</th><th>Risk Level</th><th>Reasons</th></tr>
                    <?php foreach ($data['admin_risk'] as $a): ?>
                        <tr><td><?php echo esc_html($a['login']); ?></td><td><?php echo wp_kses($pill($a['level']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html(implode('; ', $a['reasons'])); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($data['fuzzy_signature_count'] > 0): ?>
                <p class="meta" style="margin: -6px 0 14px 2px;">Fuzzy-hash malware family database: <?php echo (int) $data['fuzzy_signature_count']; ?> known signature(s) active.</p>
            <?php endif; ?>

            <?php if ($has['firewall']): ?>
            <div class="wpmm-report-card" id="sec-firewall">
                <h2>Firewall Activity (This Week)</h2>
                <table>
                    <tr><th></th><th>Complex Attacks</th><th>Brute Force</th><th>XML-RPC Abuse</th><th>WAF Blocks</th><th>Rate Limited</th><th>Total</th></tr>
                    <tr><td>This Week</td><td><?php echo (int) $data['fw_summary']['week']['complex']; ?></td><td><?php echo (int) $data['fw_summary']['week']['brute_force']; ?></td><td><?php echo (int) $data['fw_summary']['week']['xmlrpc_abuse']; ?></td><td><?php echo (int) ($data['fw_summary']['week']['waf'] + $data['fw_summary']['week']['waf_suspicious']); ?></td><td><?php echo (int) $data['fw_summary']['week']['rate_limit']; ?></td><td><strong><?php echo (int) $data['fw_summary']['week']['total']; ?></strong></td></tr>
                </table>
            </div>
            <?php endif; ?>

            <div class="wpmm-report-card" id="sec-top_ips">
                <h2>Top Attacking IPs / Countries</h2>
                <?php if (empty($data['top_ips'])): ?>
                    <p>No attack attempts recorded.</p>
                <?php else: ?>
                    <table>
                        <tr><th>IP</th><th>Country</th><th>Attempts</th></tr>
                        <?php foreach ($data['top_ips'] as $ip): ?>
                            <tr><td><?php echo esc_html($ip['ip_address']); ?></td><td><?php echo esc_html($ip['country']); ?></td><td><?php echo (int) $ip['block_count']; ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </div>

            <div class="wpmm-report-card" id="sec-logins">
                <h2>Login Attempts <?php echo !empty($data['login_activity']) ? '(' . count($data['login_activity']) . ')' : ''; ?></h2>
                <?php if (empty($data['login_activity'])): ?>
                    <p>No login activity recorded.</p>
                <?php else: ?>
                    <?php $logins_shown = array_slice($data['login_activity'], 0, 15); $logins_rest = array_slice($data['login_activity'], 15, 15); ?>
                    <table>
                        <tr><th>User</th><th>IP</th><th>Country</th><th>Status</th><th>Time</th></tr>
                        <?php foreach ($logins_shown as $l): ?>
                            <tr><td><?php echo esc_html($l['user_login']); ?></td><td><?php echo esc_html($l['ip_address']); ?></td><td><?php echo esc_html($l['country']); ?></td><td><?php echo wp_kses($l['status'] === 'success' ? $pill('low') . ' Success' : $pill('high') . ' Failed', WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($l['created_at']); ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                    <?php if (!empty($logins_rest)): ?>
                    <details>
                        <summary>Show <?php echo count($logins_rest); ?> more attempt(s)</summary>
                        <table>
                            <?php foreach ($logins_rest as $l): ?>
                                <tr><td><?php echo esc_html($l['user_login']); ?></td><td><?php echo esc_html($l['ip_address']); ?></td><td><?php echo esc_html($l['country']); ?></td><td><?php echo esc_html($l['status']); ?></td><td><?php echo esc_html($l['created_at']); ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                    </details>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="wpmm-report-card" id="sec-actions">
                <h2>Actions Taken <?php echo !empty($data['activity_log']) ? '(' . count($data['activity_log']) . ')' : ''; ?></h2>
                <?php if (empty($data['activity_log'])): ?>
                    <p>No actions recorded this period.</p>
                <?php else: ?>
                    <?php $actions_shown = array_slice($data['activity_log'], 0, 15); $actions_rest = array_slice($data['activity_log'], 15, 15); ?>
                    <table>
                        <tr><th>Action</th><th>Target</th><th>Details</th><th>Time</th></tr>
                        <?php foreach ($actions_shown as $a): ?>
                            <tr><td><?php echo esc_html(str_replace('_', ' ', $a['action'])); ?></td><td><?php echo esc_html($a['target']); ?></td><td><?php echo esc_html($a['details']); ?></td><td><?php echo esc_html($a['created_at']); ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                    <?php if (!empty($actions_rest)): ?>
                    <details>
                        <summary>Show <?php echo count($actions_rest); ?> more action(s)</summary>
                        <table>
                            <?php foreach ($actions_rest as $a): ?>
                                <tr><td><?php echo esc_html(str_replace('_', ' ', $a['action'])); ?></td><td><?php echo esc_html($a['target']); ?></td><td><?php echo esc_html($a['details']); ?></td><td><?php echo esc_html($a['created_at']); ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                    </details>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="wpmm-report-card" id="sec-recs">
                <h2>Recommendations</h2>
                <ul class="wpmm-recs" style="font-size:13px; padding-left:20px;">
                    <?php foreach ($data['recommendations'] as $r): ?>
                        <li><?php echo esc_html($r); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

    public static function get_reports() {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT id, title, period_start, period_end, created_at FROM %i ORDER BY id DESC", $wpdb->prefix . self::TABLE), ARRAY_A);
    }

    public static function handle_generate_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_generate_report');

        self::generate_report(gmdate('Y-m-d 00:00:00', time() - 7 * DAY_IN_SECONDS), current_time('mysql', true), 'Security Report - ' . gmdate('M j, Y'));

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=reports&generated=1'));
        exit;
    }

    public static function handle_view_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_view_report');

        global $wpdb;
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $row = $wpdb->get_row($wpdb->prepare("SELECT html_content FROM %i WHERE id = %d", $wpdb->prefix . self::TABLE, $id), ARRAY_A);
        if (!$row) wp_die('Report not found.');

        echo $row['html_content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stored report generated by this plugin from escaped values.
        exit;
    }

    public static function handle_save_email_setting() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_weekly_report_email');

        update_option(self::OPTION_EMAIL_ENABLED, isset($_POST['email_enabled']) ? '1' : '0');

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('weekly_report_email_toggled', 'site', 'Weekly report email setting updated.');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=reports&email_settings_saved=1'));
        exit;
    }

    public static function handle_delete_report() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_delete_report');

        global $wpdb;
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $wpdb->delete($wpdb->prefix . self::TABLE, ['id' => $id]);

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=reports'));
        exit;
    }
}
