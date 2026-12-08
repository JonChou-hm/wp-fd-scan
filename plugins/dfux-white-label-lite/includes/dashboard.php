<?php
if (!defined('ABSPATH')) exit;

class DFUXWHLA_Dashboard {
    public static function init() {
        add_action('admin_init', [__CLASS__, 'block_wp_admin_for_non_admins'], 1);
        add_action('init', [__CLASS__, 'frontend_access_control'], 9);
        add_action('after_setup_theme', [__CLASS__, 'maybe_hide_admin_bar']);
        add_shortcode('dfuxwhla_user_dashboard', [__CLASS__, 'shortcode_user_dashboard']);
    }

    /**
     * Block wp-admin access for non-admins (runs on admin_init hook)
     */
    public static function block_wp_admin_for_non_admins() {
        // Never block admins
        if (DFUXWHLA_Helpers::is_admin_user()) return;

        $s = DFUXWHLA_Helpers::get_settings();
        if (empty($s['block_wp_admin_for_non_admin'])) return;

        // Skip AJAX and cron requests
        if (defined('DOING_AJAX') && DOING_AJAX) return;
        if (defined('DOING_CRON') && DOING_CRON) return;

        // Skip if user is not logged in
        if (!is_user_logged_in()) return;

        // Allow admin-post.php for form submissions (but redirect after)
        $request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $is_admin_post = strpos($request_uri, '/wp-admin/admin-post.php') !== false;
        
        // Allow admin-ajax.php for AJAX requests
        $is_admin_ajax = strpos($request_uri, '/wp-admin/admin-ajax.php') !== false;
        if ($is_admin_ajax) return;

        // Get dashboard URL for current user
        $url = self::dashboard_url_for_current_user();
        if ($url) {
            // For admin-post.php, redirect after a short delay to allow processing
            if ($is_admin_post) {
                // Let the form process, but we'll redirect on next page load
                return;
            }
            
            DFUXWHLA_Logging::auth_log('wp_admin_block_redirect', get_current_user_id(), ['to'=>$url, 'uri'=>$request_uri]);
            wp_safe_redirect($url);
            exit;
        }
    }

    /**
     * Additional check on init hook for URL-based detection
     */
    public static function frontend_access_control() {
        $s = DFUXWHLA_Helpers::get_settings();
        if (empty($s['block_wp_admin_for_non_admin'])) return;

        // Never block admins
        if (DFUXWHLA_Helpers::is_admin_user()) return;

        // Skip AJAX and cron requests
        if (defined('DOING_AJAX') && DOING_AJAX) return;
        if (defined('DOING_CRON') && DOING_CRON) return;

        // Skip if user is not logged in
        if (!is_user_logged_in()) return;

        // Check if this is a wp-admin URL by checking the request URI
        $request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        if (strpos($request_uri, '/wp-admin') === false && strpos($request_uri, '/wp-login.php') === false) {
            return; // Not an admin URL
        }

        // Skip wp-login.php (handled separately)
        if (strpos($request_uri, '/wp-login.php') !== false) {
            return;
        }

        // Get dashboard URL for current user
        $url = self::dashboard_url_for_current_user();
        if ($url) {
            DFUXWHLA_Logging::auth_log('wp_admin_block_redirect_init', get_current_user_id(), ['to'=>$url, 'uri'=>$request_uri]);
            wp_safe_redirect($url);
            exit;
        }
    }

    public static function dashboard_url_for_current_user() : string {
        $s = DFUXWHLA_Helpers::get_settings();
        $roles = DFUXWHLA_Helpers::current_user_roles();
        $map = $s['dashboard_role_page_ids'] ?? [];
        if (!is_array($map)) $map = [];

        foreach ($roles as $r) {
            if (!empty($map[$r])) {
                $pid = (int)$map[$r];
                if ($pid > 0) {
                    // Verify page exists and is published
                    $page = get_post($pid);
                    if ($page && $page->post_status === 'publish' && in_array($page->post_type, ['page', 'post'], true)) {
                        $p = get_permalink($pid);
                        if ($p) return esc_url_raw($p);
                    }
                }
            }
        }
        return !empty($s['after_login_default_url']) ? esc_url_raw($s['after_login_default_url']) : home_url('/');
    }

    public static function maybe_hide_admin_bar() {
        if (!is_user_logged_in()) return;
        $s = DFUXWHLA_Helpers::get_settings();
        $hide_roles = $s['hide_admin_bar_for_roles'] ?? [];
        if (!is_array($hide_roles)) $hide_roles = [];
        $roles = DFUXWHLA_Helpers::current_user_roles();
        if (!empty(array_intersect($hide_roles, $roles))) show_admin_bar(false);
    }

    public static function shortcode_user_dashboard() {
        if (!is_user_logged_in()) {
            return '<div class="dfuxwhla-dashboard dfuxwhla-dashboard-guest">'.esc_html__('Please log in to view your dashboard.', 'dfux-white-label-lite').'</div>';
        }
        $u = wp_get_current_user();
        $logout = DFUXWHLA_Auth::logout_url('');

        ob_start();
        echo '<div class="dfuxwhla-dashboard">';
        echo '<h2>'.esc_html__('My Dashboard', 'dfux-white-label-lite').'</h2>';
        // translators: %s: User's display name
        echo '<p>'.sprintf(esc_html__('Hello %s', 'dfux-white-label-lite'), esc_html($u->display_name)).'</p>';
        echo '<p><a href="'.esc_url($logout).'">'.esc_html__('Logout', 'dfux-white-label-lite').'</a></p>';
        echo '</div>';
        return ob_get_clean();
    }
}
