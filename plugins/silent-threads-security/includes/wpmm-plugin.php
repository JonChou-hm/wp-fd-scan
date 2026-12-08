<?php
/**
 * Silent Threads Security: the plugin itself, loaded by wp-malware-monitor.php only after its start-up checks
 * passed (no other copy of Silent Threads code loaded, every core file present).
 *
 * Why a separate file (1.2.1): PHP declares a file's top-level functions when the file is compiled, before
 * its first line runs. With these declarations in the main plugin file, a site that still had the original
 * Silent Threads Security 3.x plugin active hit "Cannot redeclare wpmm_activate_for_current_site()" before
 * any check could run. The main file now declares nothing; everything is declared here.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
if (!defined('WPMM_PLUGIN_FILE')) {
    exit; // only loaded by wp-malware-monitor.php, after its start-up checks
}

$wpmm_header = file_get_contents(WPMM_PLUGIN_FILE, false, null, 0, 8192);
preg_match('/^\s*\*\s*Version:\s*(.+)$/mi', $wpmm_header, $wpmm_version_match);
define('WPMM_VERSION', isset($wpmm_version_match[1]) ? trim($wpmm_version_match[1]) : '0.0.0');
define('WPMM_PLUGIN_DIR', plugin_dir_path(WPMM_PLUGIN_FILE));
define('WPMM_PLUGIN_URL', plugin_dir_url(WPMM_PLUGIN_FILE));

define('WPMM_TABLE_FINDINGS', 'wpmm_findings');
define('WPMM_TABLE_SCANS', 'wpmm_scans');

require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-kses.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-fs.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-email-template.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-assets.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-upgrade-helper.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-detector.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-rulepack.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-scoring-engine.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-fuzzy-hash.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-honeypot.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-secret-rotation.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-emergency-lockdown.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-email-digest.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-ip-reputation.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-incident-containment.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-security-control-watchdog.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-database-write-guard.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-wpcli-guard.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-retention-policy.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-risk-engine.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-self-audit.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-cve-correlation.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-security-headers.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-upload-guard.php';
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-license.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-license.php';
}
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-plans.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-plans.php';
}
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-premium-gate.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-premium-gate.php';
}
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-integrity.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-integrity.php';
}
foreach (['class-wpmm-feed-client.php', 'class-wpmm-waf-feed.php', 'class-wpmm-network-blocklist.php'] as $wpmm_cloud_file) {
    if (file_exists(WPMM_PLUGIN_DIR . 'includes/' . $wpmm_cloud_file)) require_once WPMM_PLUGIN_DIR . 'includes/' . $wpmm_cloud_file;
}
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-signature-feed.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-signature-feed.php';
}
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-attack-map.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-attack-map.php';
}
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-notification-center.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-notification-center.php';
}
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-support.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-support.php';
}
// Updates for this plugin come from WordPress.org. The Pro add-on ships its own updater.
if (file_exists(WPMM_PLUGIN_DIR . 'includes/class-wpmm-license-admin.php')) {
    require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-license-admin.php';
}
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-privacy.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-attack-stream.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-waf-rules-data.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-waf-core.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-waf-evaluator.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-waf-cve-engine.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-waf-support.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-waf-engine.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-file-guard.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-db-anomaly.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-function-guard.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-supply-chain.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-ssrf-guard.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-wizard.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-wizard-steps.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-icons.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-v2-dashboard.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-dns-monitor.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-scanner.php';

require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-external-scanner.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-activity-log.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-geoip.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-firewall.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-remediation.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-core-integrity.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-two-factor.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-charts.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-file-integrity.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-db-scanner.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-hardening.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-user-security.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-notifications.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-email-diagnostics.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-backup-encryption.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-backup.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-reports.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-attack-surface.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-persistence.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-vulnerability-scanner.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-configuration-security.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-incident.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-lockdown.php';
require_once WPMM_PLUGIN_DIR . 'includes/class-wpmm-admin.php';

register_activation_hook(WPMM_PLUGIN_FILE, function ($network_wide) {

    if (is_multisite() && $network_wide) {
        $site_ids = get_sites(['fields' => 'ids', 'number' => 0]);
        foreach ($site_ids as $site_id) {
            switch_to_blog($site_id);
            wpmm_activate_for_current_site();
            restore_current_blog();
        }
        return;
    }

    wpmm_activate_for_current_site();
});

function wpmm_activate_for_current_site() {
    wpmm_run_all_table_migrations();
    WPMM_Scanner::on_activate();
    WPMM_Honeypot::on_activate();
    WPMM_DB_Anomaly::on_activate();
    WPMM_Function_Guard::on_activate();
    if (class_exists('WPMM_Session_Guard')) WPMM_Session_Guard::on_activate();
    if (class_exists('WPMM_Steganography_Scanner')) WPMM_Steganography_Scanner::on_activate();
    if (class_exists('WPMM_JS_Scanner')) WPMM_JS_Scanner::on_activate();
    if (class_exists('WPMM_Hub')) WPMM_Hub::on_activate();
    do_action('wpmm_activate_site');
    WPMM_Wizard::schedule_first_activation_redirect();
    if (class_exists('WPMM_License_Admin')) WPMM_License_Admin::schedule_welcome();
}

add_action('wpmu_new_blog', function ($blog_id) {
    if (!function_exists('is_plugin_active_for_network')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
    if (!is_plugin_active_for_network(plugin_basename(WPMM_PLUGIN_FILE))) return;
    switch_to_blog($blog_id);
    wpmm_activate_for_current_site();
    restore_current_blog();
});

register_deactivation_hook(WPMM_PLUGIN_FILE, ['WPMM_Scanner', 'on_deactivate']);

function wpmm_run_all_table_migrations() {
    WPMM_Activity_Log::create_table();
    WPMM_Firewall::create_table();
    WPMM_Remediation::create_table();
    WPMM_File_Integrity::create_table();
    WPMM_DB_Scanner::create_table();
    WPMM_User_Security::create_table();
    WPMM_Backup::create_table();
    WPMM_Reports::create_table();
    WPMM_Attack_Surface::create_table();
    WPMM_Persistence_Scanner::create_table();
    WPMM_Vulnerability_Scanner::create_table();
    WPMM_Configuration_Security::create_table();
    if (class_exists('WPMM_Secret_Scanner')) WPMM_Secret_Scanner::create_table();
    if (class_exists('WPMM_Outbound_Monitor')) WPMM_Outbound_Monitor::create_table();
    WPMM_Incident::create_table();
    if (class_exists('WPMM_Threat_Intel')) WPMM_Threat_Intel::create_table();
    WPMM_Honeypot::create_table();
    WPMM_WAF_Event_Logger::create_table();
    WPMM_Email_Digest::create_table();
    WPMM_DB_Anomaly::create_table();
    WPMM_Database_Write_Guard::create_table();
    WPMM_CVE_Correlation::create_table();
    if (class_exists('WPMM_Bundled_Dependency_Scanner')) WPMM_Bundled_Dependency_Scanner::create_table();
    if (class_exists('WPMM_Community_Blocklist')) WPMM_Community_Blocklist::create_table();
    WPMM_Function_Guard::create_table();
    if (class_exists('WPMM_Session_Guard')) WPMM_Session_Guard::create_table();
    if (class_exists('WPMM_Steganography_Scanner')) WPMM_Steganography_Scanner::create_table();
    if (class_exists('WPMM_Hub')) WPMM_Hub::create_table();
    if (class_exists('WPMM_Network_Blocklist')) WPMM_Network_Blocklist::create_table();
    // Lets the optional Pro add-on create/upgrade the tables of the features it provides.
    do_action('wpmm_run_table_migrations');
    update_option('wpmm_db_version', WPMM_VERSION);
}

add_action('init', function () {
    if (get_option('wpmm_db_version') === WPMM_VERSION) return;
    if (get_transient('wpmm_migration_lock')) return;
    set_transient('wpmm_migration_lock', 1, 5 * MINUTE_IN_SECONDS);
    wpmm_run_all_table_migrations();
    delete_transient('wpmm_migration_lock');
}, 1);

add_action('admin_init', function () {
    if (get_option('wpmm_db_version') !== WPMM_VERSION) {
        wpmm_run_all_table_migrations();
    }

if (get_option('wpmm_scan_schedule_interval', false) === false && !get_option('wpmm_7hour_migration_done', false)) {
        if (class_exists('WPMM_Scanner')) {
            WPMM_Scanner::set_scan_schedule('wpmm_7hours');
        }
        update_option('wpmm_7hour_migration_done', '1');
    }
});

add_filter('cron_schedules', function ($schedules) {
    if (!isset($schedules['wpmm_weekly'])) {
        $schedules['wpmm_weekly'] = [
            'interval' => 7 * DAY_IN_SECONDS,
            'display'  => 'Once Weekly (Silent Threads Security)',
        ];
    }
    if (!isset($schedules['wpmm_daily'])) {
        $schedules['wpmm_daily'] = [
            'interval' => DAY_IN_SECONDS,
            'display'  => 'Once Daily (Silent Threads Security)',
        ];
    }
    if (!isset($schedules['wpmm_3days'])) {
        $schedules['wpmm_3days'] = [
            'interval' => 3 * DAY_IN_SECONDS,
            'display'  => 'Every 3 Days (Silent Threads Security)',
        ];
    }
    if (!isset($schedules['wpmm_7hours'])) {
        $schedules['wpmm_7hours'] = [
            'interval' => 7 * HOUR_IN_SECONDS,
            'display'  => 'Every 7 Hours (Silent Threads Security)',
        ];
    }
    if (!isset($schedules['wpmm_email_digest_interval'])) {
        $interval_hours = class_exists('WPMM_Email_Digest') ? WPMM_Email_Digest::get_interval_hours() : 4;
        $schedules['wpmm_email_digest_interval'] = [
            'interval' => $interval_hours * HOUR_IN_SECONDS,
            'display'  => sprintf('Every %d Hours (Silent Threads Security Email Digest)', $interval_hours),
        ];
    }
    if (!isset($schedules['wpmm_hub_queue_interval'])) {
        $schedules['wpmm_hub_queue_interval'] = [
            'interval' => 60,
            'display'  => 'Every Minute (Silent Threads Security - Hub Scan Queue)',
        ];
    }
    if (!isset($schedules['wpmm_15min'])) {
        $schedules['wpmm_15min'] = [
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display'  => 'Every 15 Minutes (Silent Threads Security - File Integrity)',
        ];
    }
    return $schedules;
});

add_action('plugins_loaded', function () {
    if (!class_exists('WPMM_License') || !class_exists('WPMM_License_Admin')) {
        add_action('admin_notices', function () {
            if (!current_user_can('manage_options')) return;
            echo '<div class="notice notice-error"><p><strong>Silent Threads Security is not active.</strong> A core file this plugin requires is missing or has been altered - please reinstall the plugin from a trusted source. No protection is running.</p></div>';
        });
        return;
    }

    WPMM_License::init();
    WPMM_License_Admin::init();
    WPMM_Privacy::init();
    WPMM_Upgrade_Helper::init();
    WPMM_Assets::init();
    if (class_exists('WPMM_Email_Diagnostics')) WPMM_Email_Diagnostics::init();
    if (class_exists('WPMM_Integrity')) WPMM_Integrity::init();

    // Without a license: the basic firewall (WPMM_Firewall), login protection and 2FA run.
    // With an active license (Free included): also the full firewall rule engine
    // (WPMM_WAF_Engine), malware scans (WPMM_Scanner::run_scan) and the signed cloud feeds;
    // those check the license themselves.
    WPMM_Scanner::init();
    if (class_exists('WPMM_Signature_Feed')) WPMM_Signature_Feed::init();
    if (class_exists('WPMM_WAF_Feed')) WPMM_WAF_Feed::init();
    if (class_exists('WPMM_Network_Blocklist')) WPMM_Network_Blocklist::init();
    if (class_exists('WPMM_Support')) WPMM_Support::init();
    if (class_exists('WPMM_Notification_Center')) WPMM_Notification_Center::init();
    if (class_exists('WPMM_Attack_Map')) WPMM_Attack_Map::init();

WPMM_Firewall::init();
    WPMM_Remediation::init();
    WPMM_Core_Integrity::init();
    WPMM_Two_Factor::init();
    if (class_exists('WPMM_Login_URL')) WPMM_Login_URL::init();
    WPMM_File_Integrity::init();
    WPMM_DB_Scanner::init();
    WPMM_Hardening::init();
    WPMM_User_Security::init();
    WPMM_Notifications::init();
    WPMM_Backup::init();
    WPMM_Reports::init();
    WPMM_Attack_Surface::init();
    WPMM_Persistence_Scanner::init();
    WPMM_Vulnerability_Scanner::init();
    if (class_exists('WPMM_Security_Baseline')) WPMM_Security_Baseline::init();
    WPMM_Configuration_Security::init();
    if (class_exists('WPMM_Secret_Scanner')) WPMM_Secret_Scanner::init();
    WPMM_FuzzyHash::init();
    WPMM_Honeypot::init();
    if (class_exists('WPMM_Honeytoken')) WPMM_Honeytoken::init();
    WPMM_Secret_Rotation::init();
    if (class_exists('WPMM_Registration_Guard')) WPMM_Registration_Guard::init();
    WPMM_Emergency_Lockdown::init();
    WPMM_Email_Digest::init();
    if (class_exists('WPMM_Session_Fingerprint')) WPMM_Session_Fingerprint::init();
    WPMM_IP_Reputation::init();
    WPMM_Incident_Containment::init();
    WPMM_Security_Control_Watchdog::init();
    if (class_exists('WPMM_Step_Up_Auth')) WPMM_Step_Up_Auth::init();
    WPMM_Database_Write_Guard::init();
    WPMM_WPCLI_Guard::init();
    WPMM_Retention_Policy::init();
    if (class_exists('WPMM_Progressive_Response')) WPMM_Progressive_Response::init();
    WPMM_Self_Audit::init();
    WPMM_CVE_Correlation::init();
    if (class_exists('WPMM_Bundled_Dependency_Scanner')) WPMM_Bundled_Dependency_Scanner::init();
    if (class_exists('WPMM_Canary_Tokens')) WPMM_Canary_Tokens::init();
    if (class_exists('WPMM_Login_Timing')) WPMM_Login_Timing::init();
    if (class_exists('WPMM_Community_Blocklist')) WPMM_Community_Blocklist::init();
    WPMM_Security_Headers::init();
    WPMM_Upload_Guard::init();
    WPMM_WAF_Engine::init();
    WPMM_File_Guard::init();
    WPMM_DB_Anomaly::init();
    WPMM_Function_Guard::init();
    if (class_exists('WPMM_Session_Guard')) WPMM_Session_Guard::init();
    WPMM_Supply_Chain_Guard::init();
    if (class_exists('WPMM_Child')) WPMM_Child::init();
    if (class_exists('WPMM_Child')) add_action('wpmm_child_remote_triggered_scan', ['WPMM_Child', 'on_remote_triggered_scan']);
    add_action('wpmm_wizard_triggered_scan', function () {
        WPMM_Scanner::run_scan(get_option('wpmm_default_scan_profile', 'standard'));
    });
    if (class_exists('WPMM_Hub')) WPMM_Hub::init();
    WPMM_Wizard::init();
    if (class_exists('WPMM_Recaptcha')) WPMM_Recaptcha::init();
    WPMM_V2_Dashboard::init();
    WPMM_DNS_Monitor::init();
    if (class_exists('WPMM_Outbound_Monitor')) WPMM_Outbound_Monitor::init();
    WPMM_Incident::init();
    if (class_exists('WPMM_Threat_Intel')) WPMM_Threat_Intel::init();
    WPMM_Lockdown::init();
    WPMM_Admin::init();
});
