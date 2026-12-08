<?php
if (!defined('ABSPATH')) exit;

class WPMM_Security_Control_Watchdog {

const WATCHED_CONTROLS = [
        'wpmm_waf_engine_enabled'             => 'Web Application Firewall',
        'wpmm_2fa_enabled'                    => 'Two-Factor Authentication',
        'wpmm_incident_auto_block_critical'   => 'Automatic Critical-Incident IP Blocking',
        'wpmm_incident_containment_enabled'   => 'Automatic Attack Containment',
        'wpmm_new_user_approval_required'     => 'New-User Approval Queue',
        'wpmm_block_disposable_email_registration' => 'Disposable-Email Registration Blocking',
        'wpmm_session_fingerprint_enabled'    => 'Session Fingerprinting',
        'wpmm_email_digest_enabled'           => 'Email Digest',
    ];

    const OPTION_DISABLE_LOG = 'wpmm_security_control_disable_log';

    public static function init() {
        foreach (array_keys(self::WATCHED_CONTROLS) as $option) {
            add_action("update_option_{$option}", function ($old_value, $new_value) use ($option) {
                self::on_control_changed($option, $old_value, $new_value);
            }, 10, 2);
            add_action("add_option_{$option}", [__CLASS__, 'on_control_added'], 10, 2);
        }
    }

    public static function on_control_added($option, $value) {
        self::on_control_changed($option, null, $value);
    }

public static function on_control_changed($option, $old_value, $new_value) {
        $was_on = self::truthy($old_value);
        $is_on = self::truthy($new_value);

        if (!($was_on && !$is_on)) return; 

        $label = self::WATCHED_CONTROLS[$option] ?? $option;
        $actor = self::describe_current_actor();

        self::record_disable_event($option, $label, $actor);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('security_control_disabled', $label, "\"{$label}\" was turned OFF by {$actor}.");
        }

        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', "Security control disabled: \"{$label}\" was just turned off by {$actor}. If this wasn't you, your site may be compromised - review immediately.", 'critical');
        }

        self::maybe_consider_emergency_lockdown();
    }

    protected static function truthy($value) {
        if (is_string($value)) $value = ($value === '' || $value === '0') ? false : true;
        return (bool) $value;
    }

protected static function describe_current_actor() {
        $user_id = get_current_user_id();
        if ($user_id > 0) {
            $user = get_userdata($user_id);
            return $user ? "{$user->user_login} (user #{$user_id})" : "user #{$user_id}";
        }
        if (defined('WP_CLI') && WP_CLI) return 'WP-CLI (no web request, no logged-in user)';
        if (wp_doing_cron()) return 'a scheduled cron event (no logged-in user)';
        return 'an unknown actor with no logged-in user - this is unusual and worth investigating first';
    }

    protected static function record_disable_event($option, $label, $actor) {
        $log = get_option(self::OPTION_DISABLE_LOG, []);
        if (!is_array($log)) $log = [];
        $log[] = ['option' => $option, 'label' => $label, 'actor' => $actor, 'time' => current_time('mysql', true)];

if (count($log) > 50) $log = array_slice($log, -50);
        update_option(self::OPTION_DISABLE_LOG, $log, false);
    }

protected static function maybe_consider_emergency_lockdown() {
        $log = get_option(self::OPTION_DISABLE_LOG, []);
        if (!is_array($log)) return;

        $window_start = time() - (15 * MINUTE_IN_SECONDS);
        $recent = array_filter($log, function ($entry) use ($window_start) {
            return strtotime($entry['time'] . ' UTC') >= $window_start;
        });
        $distinct_options = array_unique(array_column($recent, 'option'));

        if (count($distinct_options) >= 2) {
            $labels = array_unique(array_column($recent, 'label'));
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('security_control_tamper_pattern', 'site', 'Multiple security controls disabled within 15 minutes (' . implode(', ', $labels) . ') - this pattern strongly suggests active tampering, not routine reconfiguration. Emergency Lockdown is recommended.');
            }
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('malware_detected', 'ALERT: ' . count($distinct_options) . ' security controls were disabled within the last 15 minutes (' . implode(', ', $labels) . '). This pattern strongly suggests an active attacker, not routine admin reconfiguration. Consider using Emergency Lockdown immediately.', 'critical');
            }
        }
    }

    public static function get_recent_disable_events($limit = 20) {
        $log = get_option(self::OPTION_DISABLE_LOG, []);
        if (!is_array($log)) return [];
        return array_slice(array_reverse($log), 0, $limit);
    }
}
