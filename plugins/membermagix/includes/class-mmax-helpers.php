<?php
/**
 * MMAX General Helpers
 *
 * Provides utility functions for the plugin.
 *
 * @package MemberMagix
 */

declare(strict_types=1);

namespace MemberMagix\Helper;

if (!defined('ABSPATH')) {
    exit;
}

class MMAX_Helpers {
    /**
     * Sanitize input based on type.
     *
     * @param mixed $input
     * @param string $type
     * @return mixed
     */
    public static function sanitize($input, string $type = 'text') {
        switch ($type) {
            case 'email':
                return sanitize_email($input);
            case 'url':
                return esc_url_raw($input);
            case 'int':
                return absint($input);
            case 'float':
                return (float) $input;
            case 'textarea':
                return sanitize_textarea_field($input);
            case 'html':
                return wp_kses_post($input);
            case 'array':
                return is_array($input) ? array_map([__CLASS__, 'sanitize'], $input) : [];
            default:
                return sanitize_text_field($input);
        }
    }

    /**
     * Validate email address.
     *
     * @param string $email
     * @return bool
     */
    public static function is_valid_email(string $email): bool {
        return is_email($email) && !empty($email);
    }

    /**
     * Generate secure random token.
     *
     * @param int $length
     * @return string
     */
    public static function generate_token(int $length = 32): string {
        return bin2hex(random_bytes($length / 2));
    }

    /**
     * Check if user has accepted terms.
     *
     * @param int $user_id
     * @return bool
     */
    public static function has_accepted_terms(int $user_id): bool {
        $terms_meta = get_user_meta($user_id, 'mmax_terms_accepted', true);
        if (empty($terms_meta)) {
            return false;
        }

        $decrypted = \MemberMagix\Helper\MMAX_Encryption::decrypt_user_meta($terms_meta);
        return !empty($decrypted);
    }

    /**
     * Get user's terms acceptance date.
     *
     * @param int $user_id
     * @return string|null
     */
    public static function get_terms_acceptance_date(int $user_id): ?string {
        $terms_meta = get_user_meta($user_id, 'mmax_terms_accepted', true);
        if (empty($terms_meta)) {
            return null;
        }

        $decrypted = \MemberMagix\Helper\MMAX_Encryption::decrypt_user_meta($terms_meta);
        return is_array($decrypted) ? ($decrypted['date'] ?? null) : null;
    }

    /**
     * Log admin action.
     *
     * @param string $action
     * @param array $data
     * @param int $user_id
     */
    public static function log_admin_action(string $action, array $data = [], int $user_id = 0): void {
        if (!$user_id) {
            $user_id = get_current_user_id();
        }

        $log_data = [
            'action' => $action,
            'data' => $data,
            'timestamp' => current_time('mysql'),
            'ip' => self::get_client_ip(),
        ];

        $encrypted_log = \MemberMagix\Helper\MMAX_Encryption::encrypt_user_meta($log_data);
        add_user_meta($user_id, 'mmax_admin_log', $encrypted_log);
    }

    /**
     * Get client IP address.
     * Defaults to REMOTE_ADDR only. Use the `mmax_trusted_ip_headers` filter
     * to trust proxy headers (e.g. for Cloudflare: ['HTTP_CF_CONNECTING_IP']).
     *
     * @return string
     */
    public static function get_client_ip(): string {
        // Allow sites behind proxies to opt-in to trusted headers
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook is prefixed with mmax_.
        $trusted_headers = (array) apply_filters('mmax_trusted_ip_headers', []);

        foreach ($trusted_headers as $header) {
            if (!empty($_SERVER[$header])) {
                foreach (explode(',', sanitize_text_field(wp_unslash($_SERVER[$header]))) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }

        return sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    }

    /**
     * Check if current request is AJAX.
     *
     * @return bool
     */
    public static function is_ajax(): bool {
        return wp_doing_ajax() ||
               (isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
                strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_X_REQUESTED_WITH']))) === 'xmlhttprequest');
    }

    /**
     * Get current page URL.
     *
     * @return string
     */
    public static function get_current_url(): string {
        $protocol = is_ssl() ? 'https' : 'http';
        return $protocol . '://' . sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'] ?? '')) . sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
    }

    /**
     * Format date for display.
     *
     * @param string $date
     * @param string $format
     * @return string
     */
    public static function format_date(string $date, string $format = 'F j, Y'): string {
        $timestamp = strtotime($date);
        return $timestamp ? date_i18n($format, $timestamp) : $date;
    }

    /**
     * Check if plugin is active.
     *
     * @param string $plugin
     * @return bool
     */
    public static function is_plugin_active(string $plugin): bool {
        return in_array($plugin, (array) get_option('active_plugins', []), true) ||
               is_plugin_active_for_network($plugin);
    }

    /**
     * Get plugin version.
     *
     * @return string
     */
    public static function get_plugin_version(): string {
        return defined('MMAX_VERSION') ? MMAX_VERSION : '1.0.0';
    }

    /**
     * Debug logging.
     *
     * @param mixed $message
     * @param string $level
     */
    public static function debug_log($message, string $level = 'info'): void {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $log_message = sprintf('[MMAX %s] %s: %s', 
                strtoupper($level), 
                current_time('Y-m-d H:i:s'), 
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- Debug logging function.
                is_array($message) || is_object($message) ? print_r($message, true) : $message
            );
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging function.
            error_log($log_message);
        }
    }

    /**
     * Get available overlays for select dropdown.
     *
     * @return array
     */
    public static function get_overlays_for_select(): array {
        $overlays = get_posts([
            'post_type' => 'mmax_overlay',
            'post_status' => 'publish',
            'numberposts' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        $options = ['' => __('-- Default Overlay --', 'membermagix')];
        
        foreach ($overlays as $overlay) {
            $options[$overlay->ID] = $overlay->post_title;
        }

        return $options;
    }

    /**
     * Get post types that can be protected.
     *
     * @return array
     */
    public static function get_protectable_post_types(): array {
        $post_types = get_post_types(['public' => true], 'objects');
        $protectable = [];

        foreach ($post_types as $post_type) {
            if ($post_type->name !== 'mmax_overlay') {
                $protectable[$post_type->name] = $post_type->labels->singular_name;
            }
        }

        return $protectable;
    }

    /**
     * Check if content is protected.
     *
     * @param int $post_id
     * @return bool
     */
    public static function is_content_protected(int $post_id): bool {
        return (bool) get_post_meta($post_id, 'mmax_protection_enabled', true);
    }

    /**
     * Get protection settings for a post.
     *
     * @param int $post_id
     * @return array
     */
    public static function get_protection_settings(int $post_id): array {
        $style = get_option('mmax_style_settings', []);
        $defaults = get_option('mmax_overlay_settings', [
            'blur_radius' => 5,
        ]);

        return [
            'enabled' => self::is_content_protected($post_id),
            'blur_radius' => $style['blur_radius'] ?? $defaults['blur_radius'],
        ];
    }

    /**
     * Comprehensive plugin health check.
     *
     * @return array
     */
    public static function health_check(): array {
        global $wpdb;
        
        $results = [
            'database' => [],
            'files' => [],
            'permissions' => [],
            'settings' => [],
            'overall' => 'healthy'
        ];

        // Database checks
        $tokens_table = $wpdb->prefix . 'mmax_tokens';
        $levels_table = $wpdb->prefix . 'mmax_levels';
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table existence check, table name from $wpdb->prefix.
        $results['database']['tokens_table_exists'] = $wpdb->get_var("SHOW TABLES LIKE '$tokens_table'") === $tokens_table;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table existence check, table name from $wpdb->prefix.
        $results['database']['levels_table_exists'] = $wpdb->get_var("SHOW TABLES LIKE '$levels_table'") === $levels_table;
        
        if ($results['database']['tokens_table_exists']) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INFORMATION_SCHEMA query.
            $results['database']['used_column_exists'] = $wpdb->get_results($wpdb->prepare(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'used'",
                DB_NAME,
                $tokens_table
            )) ? true : false;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INFORMATION_SCHEMA query.
            $results['database']['used_count_column_exists'] = $wpdb->get_results($wpdb->prepare(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'used_count'",
                DB_NAME,
                $tokens_table
            )) ? true : false;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, table name from $wpdb->prefix.
            $results['database']['token_count'] = $wpdb->get_var("SELECT COUNT(*) FROM $tokens_table");
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, table name from $wpdb->prefix.
            $results['database']['expired_tokens'] = $wpdb->get_var("SELECT COUNT(*) FROM $tokens_table WHERE expires_at < NOW()");
        }

        // File checks
        $required_files = [
            'membermagix.php',
            'includes/class-content-protection.php',
            'includes/class-magic-link.php',
            'includes/class-member-management.php',
            'includes/class-mmax-encryption.php',
            'includes/class-mmax-helpers.php',
            'templates/membership-form-css.php',
            'assets/js/mmax-form-utils.js'
        ];
        
        foreach ($required_files as $file) {
            $results['files'][$file] = file_exists(MMAX_PLUGIN_DIR . $file);
        }

        // Permission checks
        $results['permissions']['wp_mail'] = function_exists('wp_mail');
        $results['permissions']['openssl'] = extension_loaded('openssl');
        $results['permissions']['json'] = extension_loaded('json');

        // Settings checks
        $results['settings']['overlay_settings'] = get_option('mmax_overlay_settings') ? true : false;
        $results['settings']['from_email'] = get_option('mmax_from_email') ? true : false;
        $results['settings']['from_name'] = get_option('mmax_from_name') ? true : false;

        // Overall health assessment
        $issues = [];
        foreach ($results['database'] as $check => $status) {
            if (!$status) $issues[] = "Database: $check failed";
        }
        foreach ($results['files'] as $file => $status) {
            if (!$status) $issues[] = "File: $file missing";
        }
        foreach ($results['permissions'] as $perm => $status) {
            if (!$status) $issues[] = "Permission: $perm not available";
        }
        foreach ($results['settings'] as $setting => $status) {
            if (!$status) $issues[] = "Setting: $setting not configured";
        }

        if (!empty($issues)) {
            $results['overall'] = 'issues_detected';
            $results['issues'] = $issues;
        }

        return $results;
    }
} 