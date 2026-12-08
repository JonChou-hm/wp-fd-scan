<?php
if (!defined('ABSPATH')) exit;

class WPMM_IP_Reputation {

    const OPTION_ENABLED = 'wpmm_ip_reputation_enabled';
    const CACHE_GROUP = 'wpmm_ip_reputation';
    const CACHE_TTL = 6 * HOUR_IN_SECONDS; 

    public static function is_enabled() {
        return (bool) get_option(self::OPTION_ENABLED, false) && has_filter('wpmm_ip_reputation_lookup');
    }

public static function lookup($ip) {
        if (!self::is_enabled()) return null;
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) return null;

        $cache_key = 'wpmm_ip_rep_' . md5($ip);
        $cached = get_transient($cache_key);
        if ($cached !== false) return $cached;

try {
            $result = apply_filters('wpmm_ip_reputation_lookup', null, $ip);
        } catch (Throwable $e) {
            $result = null;
        }

        if (!is_array($result) || !isset($result['score'])) {
            $result = null;
        }

        set_transient($cache_key, $result, self::CACHE_TTL);
        return $result;
    }

public static function confidence_adjustment($ip) {
        $reputation = self::lookup($ip);
        if ($reputation === null) return 0.0;

        $score = max(0, min(100, (int) $reputation['score']));

if ($score >= 80) return 0.15;
        if ($score >= 50) return 0.05;
        if ($score <= 5) return -0.05;
        return 0.0;
    }

    public static function get_status_summary() {
        return [
            'enabled' => self::is_enabled(),
            'has_provider' => has_filter('wpmm_ip_reputation_lookup'),
            'toggle_on' => (bool) get_option(self::OPTION_ENABLED, false),
        ];
    }

    public static function handle_save_settings() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_ip_reputation');

        update_option(self::OPTION_ENABLED, isset($_POST['enabled']) ? '1' : '0');

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('ip_reputation_toggled', 'site', 'External IP reputation checking ' . (isset($_POST['enabled']) ? 'enabled' : 'disabled') . '.');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=firewall&reputation_saved=1'));
        exit;
    }

    public static function init() {
        add_action('admin_post_wpmm_save_ip_reputation', [__CLASS__, 'handle_save_settings']);
    }
}
