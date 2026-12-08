<?php
if (!defined('ABSPATH')) exit;

class WPMM_WPCLI_Guard {

    const OPTION_RECENT_LOG = 'wpmm_wpcli_recent_actions';
    const CORRELATION_WINDOW = 300;

    public static function is_wp_cli_context() {
        return defined('WP_CLI') && WP_CLI;
    }

    public static function init() {
        if (!self::is_wp_cli_context()) return;

        add_action('user_register', [__CLASS__, 'on_user_register'], 30);
        add_action('set_user_role', [__CLASS__, 'on_role_change'], 30, 3);
        add_action('activated_plugin', [__CLASS__, 'on_plugin_activated'], 30);
        add_action('deactivated_plugin', [__CLASS__, 'on_plugin_deactivated'], 30);
        add_action('switch_theme', [__CLASS__, 'on_theme_switched'], 30);
        add_action('update_option_cron', [__CLASS__, 'on_cron_changed'], 30, 2);
    }

    protected static function record($category, $description) {
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('wpcli_' . $category, 'WP-CLI', "[Made via WP-CLI, not a web request] {$description}");
        }

        $log = get_option(self::OPTION_RECENT_LOG, []);
        if (!is_array($log)) $log = [];
        $log[] = ['category' => $category, 'description' => $description, 'time' => time()];
        if (count($log) > 30) $log = array_slice($log, -30);
        update_option(self::OPTION_RECENT_LOG, $log, false);

        self::maybe_escalate();
    }

protected static function maybe_escalate() {
        $log = get_option(self::OPTION_RECENT_LOG, []);
        if (!is_array($log)) return;

        $window_start = time() - self::CORRELATION_WINDOW;
        $recent = array_filter($log, function ($entry) use ($window_start) {
            return $entry['time'] >= $window_start;
        });
        $distinct_categories = array_unique(array_column($recent, 'category'));

        if (count($distinct_categories) >= 2 && class_exists('WPMM_Notifications')) {
            $descriptions = array_column($recent, 'description');
            WPMM_Notifications::notify(
                'malware_detected',
                'Multiple distinct privileged changes were made via WP-CLI within 5 minutes (' . implode(' | ', $descriptions) . '). This pattern is worth reviewing if it was not an expected deployment/maintenance script.',
                'high'
            );
        }
    }

    public static function on_user_register($user_id) {
        $user = get_userdata($user_id);
        if (!$user) return;
        self::record('new_user', "New user created: {$user->user_login} (role: " . implode(', ', $user->roles) . ').');
    }

    public static function on_role_change($user_id, $new_role, $old_roles) {
        $user = get_userdata($user_id);
        $login = $user ? $user->user_login : "user #{$user_id}";
        self::record('role_change', "{$login}'s role changed from [" . implode(', ', $old_roles) . "] to \"{$new_role}\".");
    }

    public static function on_plugin_activated($plugin) {
        self::record('plugin_activated', "Plugin activated: {$plugin}.");
    }

    public static function on_plugin_deactivated($plugin) {
        self::record('plugin_deactivated', "Plugin deactivated: {$plugin}.");
    }

    public static function on_theme_switched($new_theme_name) {
        self::record('theme_switched', "Theme switched to: {$new_theme_name}.");
    }

    public static function on_cron_changed($old_value, $new_value) {
        $old_count = is_array($old_value) ? count($old_value) : 0;
        $new_count = is_array($new_value) ? count($new_value) : 0;
        if ($new_count === $old_count) return;
        self::record('cron_modified', "Scheduled cron jobs changed (" . ($new_count > $old_count ? 'added' : 'removed') . " entries).");
    }

    public static function get_recent_actions($limit = 20) {
        $log = get_option(self::OPTION_RECENT_LOG, []);
        if (!is_array($log)) return [];
        return array_slice(array_reverse($log), 0, $limit);
    }
}
