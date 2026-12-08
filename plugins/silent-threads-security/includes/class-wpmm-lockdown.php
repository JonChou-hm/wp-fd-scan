<?php
if (!defined('ABSPATH')) exit;

class WPMM_Lockdown {

    const OPTION_ACTIVE = 'wpmm_lockdown_active';
    const OPTION_SNAPSHOT = 'wpmm_lockdown_pre_state';

    public static function init() {
        add_action('admin_post_wpmm_activate_lockdown', [__CLASS__, 'handle_activate']);
        add_action('admin_post_wpmm_rollback_lockdown', [__CLASS__, 'handle_rollback']);
    }

    public static function is_active() {
        return (bool) get_option(self::OPTION_ACTIVE, false);
    }

public static function get_planned_changes() {
        $h = class_exists('WPMM_Hardening');
        return [
            'disable_xmlrpc'         => ['label' => 'Disable XML-RPC entirely', 'currently_on' => $h && WPMM_Hardening::is_enabled('disable_xmlrpc')],
            'disable_file_editor'    => ['label' => 'Disable the theme/plugin file editor', 'currently_on' => $h && WPMM_Hardening::is_enabled('disable_file_editor')],
            'disable_user_enumeration' => ['label' => 'Disable user enumeration', 'currently_on' => $h && WPMM_Hardening::is_enabled('disable_user_enumeration')],
            'protect_rest_api'       => ['label' => 'Require authentication for the REST users endpoint', 'currently_on' => $h && WPMM_Hardening::is_enabled('protect_rest_api')],
            'disable_uploads_php'    => ['label' => 'Block PHP execution in uploads/', 'currently_on' => $h && WPMM_Hardening::is_enabled('disable_uploads_php')],
            'disable_registration'   => ['label' => 'Disable new user self-registration', 'currently_on' => !get_option('users_can_register')],
            'lower_rate_limits'      => ['label' => 'Tighten login rate limiting (stricter thresholds)', 'currently_on' => (int) get_option('wpmm_login_rate_limit', 10) <= 3],
            'logout_other_sessions'  => ['label' => 'Log out every session except this one, for every user', 'currently_on' => false],
        ];
    }

    public static function activate($selected) {
        if (self::is_active()) {
            return ['ok' => false, 'error' => 'Lockdown is already active.'];
        }

        $hardening_keys = ['disable_xmlrpc', 'disable_file_editor', 'disable_user_enumeration', 'protect_rest_api', 'disable_uploads_php'];
        $previous_state = [];
        if (class_exists('WPMM_Hardening')) {
            foreach ($hardening_keys as $key) {
                $previous_state[$key] = WPMM_Hardening::is_enabled($key);
            }
        }

$snapshot = [
            'hardening'          => $previous_state,
            'users_can_register' => get_option('users_can_register'),
            'rate_limit'         => get_option('wpmm_login_rate_limit', 10),
            'activated_at'       => current_time('mysql', true),
            'activated_by'       => wp_get_current_user()->user_login,
            'selected'           => $selected,
        ];
        update_option(self::OPTION_SNAPSHOT, $snapshot);
        update_option(self::OPTION_ACTIVE, true);

        if (class_exists('WPMM_Hardening')) {
            foreach ($hardening_keys as $key) {
                if (in_array($key, $selected, true) && !WPMM_Hardening::is_enabled($key)) {
                    WPMM_Hardening::apply_fix($key);
                }
            }
        }
        if (in_array('disable_registration', $selected, true)) {
            update_option('users_can_register', 0);
        }
        if (in_array('lower_rate_limits', $selected, true)) {
            update_option('wpmm_login_rate_limit', 3);
        }
        if (in_array('logout_other_sessions', $selected, true)) {
            $current_token = wp_get_session_token();
            foreach (get_users(['fields' => ['ID']]) as $u) {
                $manager = WP_Session_Tokens::get_instance($u->ID);
                $manager->destroy_others($current_token);
            }
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('emergency_lockdown_activated', 'site', 'Emergency Lockdown activated: ' . implode(', ', $selected));
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', 'Emergency Lockdown was activated on this site by ' . wp_get_current_user()->user_login, 'critical');
        }

        return ['ok' => true];
    }

    public static function rollback() {
        if (!self::is_active()) {
            return ['ok' => false, 'error' => 'Lockdown is not currently active.'];
        }

        $snapshot = get_option(self::OPTION_SNAPSHOT, []);
        $selected = $snapshot['selected'] ?? [];
        $previous_hardening = $snapshot['hardening'] ?? [];

if (class_exists('WPMM_Hardening')) {
            foreach (['disable_xmlrpc', 'disable_file_editor', 'disable_user_enumeration', 'protect_rest_api', 'disable_uploads_php'] as $key) {
                if (in_array($key, $selected, true) && empty($previous_hardening[$key])) {
                    update_option(WPMM_Hardening::OPTION_PREFIX . $key, false);
                }
            }
        }
        if (in_array('disable_registration', $selected, true)) {
            update_option('users_can_register', $snapshot['users_can_register'] ?? 0);
        }
        if (in_array('lower_rate_limits', $selected, true)) {
            update_option('wpmm_login_rate_limit', $snapshot['rate_limit'] ?? 10);
        }

update_option(self::OPTION_ACTIVE, false);
        delete_option(self::OPTION_SNAPSHOT);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('emergency_lockdown_rolled_back', 'site', 'Emergency Lockdown rolled back - tracking flags restored to their pre-lockdown state (any physical .htaccess hardening rules that were added are left in place, since removing them would only make the site less safe)');
        }

        return ['ok' => true];
    }

    public static function handle_activate() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_activate_lockdown');

        $selected = isset($_POST['changes']) && is_array($_POST['changes']) ? array_map('sanitize_key', $_POST['changes']) : [];
        $result = self::activate($selected);

        $redirect = admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=overview');
        $redirect = $result['ok'] ? add_query_arg('lockdown_activated', '1', $redirect) : add_query_arg('wpmm_error', rawurlencode($result['error']), $redirect);
        wp_safe_redirect($redirect);
        exit;
    }

    public static function handle_rollback() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_rollback_lockdown');

        $result = self::rollback();
        $redirect = admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=overview');
        $redirect = $result['ok'] ? add_query_arg('lockdown_rolled_back', '1', $redirect) : add_query_arg('wpmm_error', rawurlencode($result['error']), $redirect);
        wp_safe_redirect($redirect);
        exit;
    }
}
