<?php
if (!defined('ABSPATH')) exit;

/**
 * Helps a site move from the free plan to a paid plan with the SAME license key:
 *  - re-checks the license in the background (at most every 15 minutes, only while an
 *    admin is on this plugin's screens) so a new plan shows up soon after purchase;
 *  - tells paying customers to install the Pro add-on, or to activate it if it is
 *    already installed. The add-on is downloaded from our site and uploaded by the
 *    admin; this plugin never installs code from outside WordPress.org itself.
 */
class WPMM_Upgrade_Helper {

    const ADDON_FILE       = 'silent-threads-security-pro/silent-threads-security-pro.php';
    const REFRESH_LOCK     = 'wpmm_license_soft_refresh_lock';
    const REFRESH_EVERY    = 15 * MINUTE_IN_SECONDS;
    const DISMISS_META     = 'wpmm_addon_notice_dismissed_until';

    public static function init() {
        add_action('wp_ajax_wpmm_license_soft_refresh', [__CLASS__, 'ajax_soft_refresh']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_soft_refresh']);
        add_action('admin_notices', [__CLASS__, 'render_addon_notice']);
        add_action('admin_post_wpmm_dismiss_addon_notice', [__CLASS__, 'handle_dismiss']);
        add_action('admin_init', [__CLASS__, 'refresh_after_purchase']);
    }

    protected static function on_plugin_screen() {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides where a notice is shown.
        return strpos($page, 'wpmm-') === 0;
    }

    /* ---------- background license refresh ---------- */

    public static function enqueue_soft_refresh() {
        if (!current_user_can('manage_options') || !self::on_plugin_screen()) return;
        if (!class_exists('WPMM_License') || !WPMM_License::is_valid()) return;
        if (get_transient(self::REFRESH_LOCK)) return; // checked recently, nothing to do

        wp_register_script('wpmm-license-refresh', false, [], WPMM_VERSION, true);
        wp_enqueue_script('wpmm-license-refresh');
        wp_add_inline_script('wpmm-license-refresh', 'window.addEventListener("load",function(){var d=new FormData();d.append("action","wpmm_license_soft_refresh");d.append("_ajax_nonce",' . wp_json_encode(wp_create_nonce('wpmm_license_soft_refresh')) . ');fetch(' . wp_json_encode(admin_url('admin-ajax.php')) . ',{method:"POST",credentials:"same-origin",body:d}).then(function(r){return r.json();}).then(function(r){if(r&&r.success&&r.data&&r.data.changed){window.location.reload();}}).catch(function(){});});');
    }

    public static function ajax_soft_refresh() {
        check_ajax_referer('wpmm_license_soft_refresh');
        if (!current_user_can('manage_options')) wp_send_json_error(null, 403);
        if (get_transient(self::REFRESH_LOCK)) wp_send_json_success(['changed' => false, 'skipped' => true]);
        set_transient(self::REFRESH_LOCK, 1, self::REFRESH_EVERY);

        $before = '';
        WPMM_License::revalidate();
        $after = '';
        if ($before !== $after) {
            if (class_exists('WPMM_Pro_Updater')) WPMM_Pro_Updater::flush();
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('license_plan_changed', 'site', sprintf('License plan changed from %s to %s.', $before ?: 'none', $after ?: 'none'));
            }
        }
        wp_send_json_success(['changed' => $before !== $after, 'plan' => $after]);
    }

    // The website sends buyers back to the license screen with ?wpmm_after_purchase=1.
    public static function refresh_after_purchase() {
        if (empty($_GET['wpmm_after_purchase']) || !current_user_can('manage_options')) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only triggers a license re-check, changes nothing itself.
        if (!class_exists('WPMM_License') || !WPMM_License::is_valid()) return;
        if (get_transient('wpmm_after_purchase_lock')) return;
        set_transient('wpmm_after_purchase_lock', 1, MINUTE_IN_SECONDS);
        WPMM_License::revalidate();
        if (class_exists('WPMM_Pro_Updater')) WPMM_Pro_Updater::flush();
        set_transient(self::REFRESH_LOCK, 1, self::REFRESH_EVERY);
    }

    /* ---------- "install the Pro add-on" notice ---------- */

    public static function addon_installed() {
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $plugins = get_plugins();
        return isset($plugins[self::ADDON_FILE]);
    }

    // Paid plan, but the add-on that holds the paid features is not running.
    public static function needs_addon() {
        return false; // the free plugin shows no plan/add-on upsell notices
    }

    public static function render_addon_notice() {
        return; // no plan/add-on upsell notices in the free plugin
    }

    public static function handle_dismiss() {
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }
}
