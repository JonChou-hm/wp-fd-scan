<?php
if (!defined('ABSPATH')) exit;

class DFUXWHLA_Admin_Menu {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'apply_rules'], 999);
        add_action('admin_head', [__CLASS__, 'admin_brand_css']);
    }

    public static function get_rules() : array {
        $rules = get_option(DFUXWHLA_Suite::OPT_ADMIN_MENU_RULES, []);
        return is_array($rules) ? $rules : [];
    }

    public static function apply_rules() {
        if (!is_admin()) return;
        if (DFUXWHLA_Helpers::is_admin_user()) return; // never restrict admins

        $roles = DFUXWHLA_Helpers::current_user_roles();
        $rules = self::get_rules();
        if (empty($rules)) return;

        foreach ($roles as $r) {
            if (empty($rules[$r]) || !is_array($rules[$r])) continue;
            $hide = $rules[$r]['hide'] ?? [];
            if (!is_array($hide)) $hide = [];
            foreach ($hide as $slug) {
                // Never hide the plugin's own admin menu page
                if ($slug === 'dfuxwhla-suite') continue;
                remove_menu_page($slug);
            }
        }
    }

    public static function admin_brand_css() {
        if (!is_admin()) return;
        // CSS is now enqueued via admin.css file
    }
}
