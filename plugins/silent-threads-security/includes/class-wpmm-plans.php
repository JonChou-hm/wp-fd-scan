<?php
if (!defined('ABSPATH')) exit;

/**
 * Feature registry for the free plugin.
 *
 * On WordPress.org this plugin is fully functional and free: every feature whose
 * code ships here works for everyone, with no plan, licence, trial or usage lock.
 * allows() therefore returns true for those features regardless of licence state.
 *
 * Some advanced features are not shipped in this plugin at all; their code lives in
 * the separate Silent Threads Security Pro add-on, hosted off WordPress.org. When the
 * add-on is active it registers those features through the 'wpmm_addon_features'
 * filter and adds its own screens. Without the add-on, allows() simply returns false
 * for them because the code is absent - this plugin never locks its own features.
 */
class WPMM_Plans {

    // Features that are NOT in this plugin. Their code is provided by the Pro add-on.
    // The free plugin only needs to know their names so it can skip their scan steps
    // and (when the add-on is present) let the add-on turn them on via the filter.
    public static function addon_features() {
        return [
            'scan_deep', 'custom_scan', 'digest_custom_schedule', 'scan_secrets', 'scan_media',
            'scan_js_skimmer', 'security_baseline', 'vendor_drift', 'waf_rules_manager',
            'outbound_monitor', 'progressive_response', 'waf_sandbox', 'bundled_js_scan',
            'canary_tokens', 'forensic_bundle', 'runtime_detection', 'custom_login_url',
            'login_recaptcha', 'login_bot_detection', 'registration_guard', 'new_user_approval',
            'device_approval', 'session_fingerprinting', 'session_monitoring',
            'auto_suspend_rogue_admins', 'step_up_auth', 'multisite_hub', 'cross_site_intel',
            'soar_playbooks', 'community_blocklist', 'country_blocking', 'network_blocklist',
            'support_tickets', 'live_chat',
        ];
    }

    // True when a valid licence is present. Used only for cloud-side things (update checks
    // for the Pro add-on, feeds). It never gates a local feature in the free plugin.
    public static function is_paid() {
        return class_exists('WPMM_License') && WPMM_License::is_valid();
    }

    // The plan name reported by the licence server, or '' when unknown. Informational only.
    public static function current_plan() {
        if (!class_exists('WPMM_License') || !WPMM_License::is_valid()) return '';
        if (method_exists('WPMM_License', 'get_status_summary')) {
            $summary = WPMM_License::get_status_summary();
            if (is_array($summary) && !empty($summary['plan'])) return (string) $summary['plan'];
        }
        return '';
    }

    public static function pro_loaded() {
        return defined('WPMM_PRO_VERSION') && class_exists('WPMM_Pro') && WPMM_Pro::is_loaded();
    }

    /**
     * Is a feature available right now?
     * - Features shipped in this plugin: always true (free, fully functional).
     * - Add-on features: true only when the add-on reports it (via filter); else false
     *   because the code is not present. This is not a lock; there is nothing to unlock.
     */
    public static function allows($feature) {
        $addon = (array) apply_filters('wpmm_addon_features', []);
        if (in_array($feature, $addon, true)) return true;         // add-on is active and provides it
        if (in_array($feature, self::addon_features(), true)) return false; // not shipped here
        return true;                                               // shipped in this plugin: free for all
    }

    // Scan steps that belong to add-on-only scanners are skipped when the add-on is absent.
    public static function step_allowed($step) {
        $map = self::scan_step_features();
        if (!array_key_exists($step, $map)) return false;
        return $map[$step] === null ? true : self::allows($map[$step]);
    }

    public static function scan_step_features() {
        return [
            'malware'         => 'scan_malware',
            'js_malware'      => 'scan_js_skimmer',
            'database'        => 'scan_database',
            'attack_surface'  => 'scan_attack_surface',
            'vulnerabilities' => 'scan_vulnerabilities',
            'persistence'     => 'scan_persistence',
            'configuration'   => 'scan_configuration',
            'secrets'         => 'scan_secrets',
            'steganography'   => 'scan_media',
            'correlation'     => null,
        ];
    }

    // The full ("scan everything") run uses a deep profile only if the add-on provides it.
    public static function malware_profile_for_full_scan() {
        return self::allows('scan_deep') ? 'deep' : 'standard';
    }

    // Local automatic features: free for everyone.
    public static function allows_scheduled_scan() { return true; }
    public static function allows_cve_alerts()     { return true; }
    public static function scan_history_days()     { return 0; } // 0 = unlimited

    // Which add-on feature (if any) a dashboard view needs. Used to hide add-on-only
    // tabs/screens when the add-on is absent. Returns null for views shipped here.
    // Where users learn about and buy Pro/Agency. A plain outbound link (allowed by
    // WordPress.org); not tied to any locked feature. Filterable so the add-on/site can change it.
    public static function pricing_url() {
        return apply_filters('wpmm_pricing_url', 'https://silenthreads.com/pricing');
    }

    // Shown on the "Silent Threads Pro" info page so users can see what the paid add-on adds.
    // This only DESCRIBES features; it never locks or ships their code here.
    public static function pro_feature_groups() {
        return [
            'Basic' => [
                'Deep and full malware scans (including WordPress core files)',
                'Custom email alert schedule',
                'Custom login URL and login reCAPTCHA',
                'Real-time malware signatures and firewall rules',
            ],
            'Pro' => [
                'Everything in Basic, for up to 3 sites',
                'Secret scanner and card-skimmer (JavaScript) scanner',
                'Media/steganography scanner and security baseline',
                'Country blocking, registration abuse protection',
                'Priority support tickets',
            ],
            'Agency' => [
                'Everything in Pro, for up to 10 sites',
                'Multi-site hub: manage and scan all client sites in one place',
                'New-device login approval and session fingerprinting',
                'Automatic suspension of rogue admin accounts',
                'Incident response playbooks and live chat support',
            ],
        ];
    }

    public static function feature_for_view($view) {
        $map = [
            'secrets' => 'scan_secrets', 'steganography' => 'scan_media', 'js-scanner' => 'scan_js_skimmer',
            'security-baseline' => 'security_baseline', 'vendor-drift' => 'vendor_drift',
            'outbound' => 'outbound_monitor', 'waf-rules' => 'waf_rules_manager', 'hub' => 'multisite_hub',
        ];
        return $map[$view] ?? null;
    }

    public static function feature_label($feature) {
        $labels = [
            'waf_rules_manager' => 'WAF Rules Manager', 'outbound_monitor' => 'Outbound Connection Monitor',
            'security_baseline' => 'Security Baseline', 'scan_secrets' => 'Secret Scanner',
            'scan_media' => 'Media / Steganography Scanner', 'scan_js_skimmer' => 'JavaScript & Card-Skimmer Scanner',
            'vendor_drift' => 'Premium Plugin Drift', 'multisite_hub' => 'Multi-Site Hub',
            'soar_playbooks' => 'Incident Response Playbooks', 'bundled_js_scan' => 'Bundled JS Dependency Scan',
            'community_blocklist' => 'Community IP Blocklist', 'device_approval' => 'New-Device Login Approval',
            'auto_suspend_rogue_admins' => 'Auto-Suspend Rogue Admins', 'session_monitoring' => 'Active Session Monitoring',
            'new_user_approval' => 'New-User Approval Queue', 'registration_guard' => 'Registration Abuse Prevention',
            'session_fingerprinting' => 'Session Fingerprinting', 'custom_login_url' => 'Custom Login URL',
            'login_recaptcha' => 'Login reCAPTCHA', 'scan_deep' => 'Deep & Full Scans', 'custom_scan' => 'Custom Scan',
            'scan_malware' => 'Malware Scanner', 'scan_vulnerabilities' => 'Vulnerability Scanner',
            'scan_database' => 'Database Scanner', 'scan_configuration' => 'Configuration Scanner',
            'scan_attack_surface' => 'Attack Surface Scanner', 'scan_persistence' => 'Persistence Scanner',
            'scan_core_integrity' => 'Core File Integrity', 'cve_correlation' => 'Live CVE Correlation',
        ];
        return $labels[$feature] ?? ucwords(str_replace('_', ' ', $feature));
    }
}

if (!function_exists('wpmm_plan_allows')) {
    function wpmm_plan_allows($feature) {
        return class_exists('WPMM_Plans') && WPMM_Plans::allows($feature);
    }
}
