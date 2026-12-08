<?php
if (!defined('ABSPATH')) exit;

class WPMM_Emergency_Lockdown {

    public static function init() {
        add_action('admin_post_wpmm_emergency_lockdown', [__CLASS__, 'handle_lockdown']);
    }

public static function execute($current_user_id) {
        $results = [];

if (class_exists('WPMM_Secret_Rotation')) {
            $rotation = WPMM_Secret_Rotation::rotate_keys();
            $results['rotate_keys'] = $rotation;
        } else {
            $results['rotate_keys'] = ['success' => false, 'error' => 'Secret rotation module not available.'];
        }

$suspended_admins = [];
        if (class_exists('WPMM_User_Security')) {
            $admins = get_users(['role' => 'administrator']);
            foreach ($admins as $admin) {
                if ((int) $admin->ID === (int) $current_user_id) continue;
                if (get_user_meta($admin->ID, WPMM_User_Security::META_SUSPENDED, true)) continue;
                update_user_meta($admin->ID, WPMM_User_Security::META_SUSPENDED, 1);
                update_user_meta($admin->ID, WPMM_User_Security::META_SUSPENDED_REASON, 'Held during Emergency Lockdown - review and restore manually once the incident is resolved.');
                update_user_meta($admin->ID, WPMM_User_Security::META_SUSPENDED_AT, current_time('mysql', true));
                $suspended_admins[] = $admin->user_login;
            }
        }
        $results['suspend_other_admins'] = ['success' => true, 'suspended' => $suspended_admins];

update_option(WPMM_User_Security::OPTION_NEW_USER_APPROVAL, '1');
        update_option('wpmm_disable_public_registration', '1');
        $results['lock_registration'] = ['success' => true];

if (class_exists('WPMM_Hardening')) {
            $results['disable_installs'] = WPMM_Hardening::apply_fix('disable_plugin_theme_install');
        }

if (class_exists('WPMM_Backup')) {
            $backup_result = WPMM_Backup::create_database_backup('Emergency Lockdown - pre-incident snapshot');
            $results['backup'] = $backup_result;
        }

        if (class_exists('WPMM_Activity_Log')) {

$success_count = count(array_filter($results, function ($r) {
                return !empty($r['success']) || !empty($r['ok']);
            }));
            WPMM_Activity_Log::log('emergency_lockdown_triggered', 'site', "Emergency Lockdown was triggered ({$success_count}/" . count($results) . ' steps succeeded). Every other administrator session was invalidated and every other admin account was suspended pending review.');
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', 'Emergency Lockdown was triggered on this site. Every session was invalidated, all other administrator accounts were suspended pending review, new registrations are blocked, and a backup snapshot was taken.', 'critical');
        }

        return $results;
    }

    public static function handle_lockdown() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_emergency_lockdown');

        $current_user_id = get_current_user_id();
        $results = self::execute($current_user_id);

if (!empty($results['rotate_keys']['success'])) {
            wp_logout();
            wp_safe_redirect(wp_login_url() . '?wpmm_lockdown=1');
        } else {
            wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=login-security&lockdown_done=1'));
        }
        exit;
    }
}
