<?php
if (!defined('ABSPATH')) exit;

class DFUXWHLA_Helpers {
    private static $settings_cache = null;
    private static $settings_loading = false;
    
    public static function get_settings() : array {
        // Use class property cache instead of static function variable so we can clear it
        if (self::$settings_cache !== null) {
            return self::$settings_cache;
        }
        
        // Static variable for loading flag to prevent infinite recursion
        static $loading = false;
        
        // Prevent infinite recursion
        if ($loading || self::$settings_loading) {
            // Return minimal defaults to break recursion
            return [
                'after_login_role_urls' => [],
                'after_logout_role_urls' => [],
                'dashboard_role_page_ids' => [],
                'hide_admin_bar_for_roles' => [],
            ];
        }
        
        self::$settings_loading = true;
        $loading = true;
        
        $defaults = [
            // Auth UX
            'login_page_id' => 0,
            'after_login_default_url' => function_exists('home_url') ? home_url('/') : '/',
            'after_logout_default_url' => function_exists('home_url') ? home_url('/') : '/',
            'after_login_role_urls' => [
                'administrator' => '', // Will be set below to avoid recursion
            ],
            'after_logout_role_urls' => [],
            'block_wp_admin_for_non_admin' => 1,
            'hide_admin_bar_for_roles' => ['subscriber'],
            'force_custom_login_for_wp_login_get' => 0,

            // Dashboards
            'dashboard_role_page_ids' => [],
        ];
        // Safely get options - check if WordPress functions are available
        if (!function_exists('get_option') || !class_exists('DFUXWHLA_Suite')) {
            self::$settings_loading = false;
            $loading = false;
            return $defaults;
        }
        
        $opt = get_option(DFUXWHLA_Suite::OPT_SETTINGS, []);
        if (!is_array($opt)) $opt = [];
        $merged = function_exists('wp_parse_args') ? wp_parse_args($opt, $defaults) : array_merge($defaults, $opt);

        foreach (['after_login_role_urls','after_logout_role_urls','dashboard_role_page_ids'] as $k) {
            if (!is_array($merged[$k])) $merged[$k] = [];
        }
        if (!is_array($merged['hide_admin_bar_for_roles'])) $merged['hide_admin_bar_for_roles'] = [];
        
        // Set default admin URL for administrator role if not set
        if (empty($merged['after_login_role_urls']['administrator'])) {
            $merged['after_login_role_urls']['administrator'] = function_exists('admin_url') ? admin_url() : '/wp-admin/';
        }
        
        // Cache the result to prevent recursion
        $loading = false;
        self::$settings_loading = false;
        self::$settings_cache = $merged;
        return $merged;
    }

    public static function update_settings(array $settings) : void {
        if (!function_exists('update_option') || !class_exists('DFUXWHLA_Suite')) {
            return;
        }
        update_option(DFUXWHLA_Suite::OPT_SETTINGS, $settings, false);
        // Clear static cache to force reload of settings
        self::clear_settings_cache();
    }
    
    /**
     * Clear the settings cache - useful after updating settings
     */
    public static function clear_settings_cache() {
        self::$settings_cache = null;
        self::$settings_loading = false;
    }
    

    public static function is_admin_user() : bool {
        return is_user_logged_in() && current_user_can('manage_options');
    }

    public static function current_user_roles() : array {
        if (!is_user_logged_in()) return [];
        $u = wp_get_current_user();
        return is_array($u->roles) ? $u->roles : [];
    }

    public static function is_wp_admin_request() : bool {
        if (is_admin()) return true;
        $request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $p = wp_parse_url($request_uri, PHP_URL_PATH);
        if (!$p) return false;
        return (strpos($p, '/wp-admin') !== false);
    }

    public static function role_redirect_url(string $type, string $fallback) : string {
        $s = self::get_settings();
        $roles = self::current_user_roles();
        $map = ($type === 'login') ? $s['after_login_role_urls'] : $s['after_logout_role_urls'];
        
        foreach ($roles as $r) {
            if (!empty($map[$r])) return esc_url_raw($map[$r]);
        }
        return esc_url_raw($fallback);
    }

    
    public static function nonce_field($action, $name='_wpnonce') {
        wp_nonce_field($action, $name);
    }

    public static function verify_nonce($action, $name='_wpnonce') : bool {
        return isset($_POST[$name]) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$name])), $action);
    }

    public static function now_mysql() : string {
        return current_time('mysql');
    }

    public static function safe_get($arr, $key, $default=null) {
        if (!is_array($arr)) return $default;
        return array_key_exists($key, $arr) ? $arr[$key] : $default;
    }

}
