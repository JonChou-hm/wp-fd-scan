<?php
if (!defined('ABSPATH')) exit;

class WPMM_Incident_Containment {

    const OPTION_ENABLED = 'wpmm_incident_containment_enabled';
    const OPTION_POLICY = 'wpmm_incident_containment_policy'; 

    public static function is_enabled() {
        return (bool) get_option(self::OPTION_ENABLED, false);
    }

    public static function get_policy() {
        $policy = get_option(self::OPTION_POLICY, 'standard');
        return in_array($policy, ['log_only', 'standard', 'aggressive'], true) ? $policy : 'standard';
    }

    public static function init() {
        add_action('admin_post_wpmm_save_containment_policy', [__CLASS__, 'handle_save_policy']);
    }

    public static function handle_save_policy() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_containment_policy');

        $is_currently_enabled = self::is_enabled();
        $will_be_enabled = isset($_POST['enabled']);
        if ($is_currently_enabled && !$will_be_enabled && class_exists('WPMM_Step_Up_Auth')) {
            WPMM_Step_Up_Auth::guard('wpmm_save_containment_policy_disable');
        }

        update_option(self::OPTION_ENABLED, isset($_POST['enabled']) ? '1' : '0');
        $policy = sanitize_text_field(wp_unslash($_POST['policy'] ?? 'standard'));
        update_option(self::OPTION_POLICY, in_array($policy, ['log_only', 'standard', 'aggressive'], true) ? $policy : 'standard');

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('containment_policy_saved', 'site', 'Automatic incident containment settings updated.');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=overview&containment_saved=1'));
        exit;
    }

public static function contain($incident_id, $severity) {
        if (!self::is_enabled()) return ['skipped' => true, 'reason' => 'disabled'];
        if (self::get_policy() === 'log_only') return ['skipped' => true, 'reason' => 'log_only_policy'];
        if (!in_array($severity, ['high', 'critical'], true)) return ['skipped' => true, 'reason' => 'severity_below_threshold'];

        global $wpdb;
        $incident = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}wpmm_incidents WHERE id = %d", $incident_id
        ), ARRAY_A);
        if (!$incident) return ['skipped' => true, 'reason' => 'incident_not_found'];

        $ips = json_decode($incident['source_ips'], true) ?: [];
        $user_ids = json_decode($incident['users'], true) ?: [];
        $results = [];

$blocked_ips = [];
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) continue;
            if (class_exists('WPMM_Firewall') && !WPMM_Firewall::is_blocked($ip)) {
                WPMM_Firewall::block_ip($ip, "Automatic containment: Incident #{$incident_id} ({$severity})", 'auto', 'incident_response');
                $blocked_ips[] = $ip;
            }
        }
        $results['block_ips'] = ['ok' => true, 'blocked' => $blocked_ips];

if (in_array($severity, ['high', 'critical'], true)) {
            $revoked_sessions = [];
            foreach ($user_ids as $user_id) {
                $user_id = (int) $user_id;
                if ($user_id <= 0) continue;
                if (class_exists('WP_Session_Tokens')) {
                    WP_Session_Tokens::get_instance($user_id)->destroy_all();
                    $revoked_sessions[] = $user_id;
                }
            }
            $results['revoke_sessions'] = ['ok' => true, 'revoked' => $revoked_sessions];

            if (class_exists('WPMM_Scanner')) {
                WPMM_Scanner::run_full_scan('deep');
                $results['trigger_scan'] = ['ok' => true];
            }
        }

if ($severity === 'critical') {
            $suspended_users = [];
            foreach ($user_ids as $user_id) {
                $user_id = (int) $user_id;
                if ($user_id <= 0) continue;
                if (class_exists('WPMM_User_Security') && !get_user_meta($user_id, WPMM_User_Security::META_SUSPENDED, true)) {
                    update_user_meta($user_id, WPMM_User_Security::META_SUSPENDED, 1);
                    update_user_meta($user_id, WPMM_User_Security::META_SUSPENDED_REASON, "Automatic containment: involved in Critical Incident #{$incident_id} - review and restore manually once resolved.");
                    update_user_meta($user_id, WPMM_User_Security::META_SUSPENDED_AT, current_time('mysql', true));
                    $suspended_users[] = $user_id;
                }
            }
            $results['suspend_users'] = ['ok' => true, 'suspended' => $suspended_users];

            if (class_exists('WPMM_Core_Integrity')) {
                WPMM_Core_Integrity::check();
                $results['integrity_scan'] = ['ok' => true];
            }

            if (class_exists('WPMM_Notifications')) {
                $summary = "Automatic containment executed for Critical Incident #{$incident_id}: " . count($blocked_ips) . ' IP(s) blocked, ' . count($suspended_users) . ' account(s) suspended.';
                WPMM_Notifications::notify('malware_detected', $summary, 'critical');
            }
        }

        if (class_exists('WPMM_Activity_Log')) {
            $action_count = count($results);
            WPMM_Activity_Log::log('incident_auto_contained', "Incident #{$incident_id}", "Automatic containment ({$severity}) executed {$action_count} action group(s): " . implode(', ', array_keys($results)));
        }

        return $results;
    }
}
