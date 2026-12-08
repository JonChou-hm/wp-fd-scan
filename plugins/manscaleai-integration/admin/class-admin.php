<?php
/**
 * ManscaleAI Admin Class (WordPress)
 * Handles WordPress admin interface for plugin settings
 */

if (!defined('ABSPATH')) {
    exit;
}

class ManscaleAI_Admin {

    public static function init(): void
    {
        add_action('admin_menu', array(__CLASS__, 'add_admin_menu'));
        add_action('admin_post_manscaleai_generate_key', array(__CLASS__, 'handle_generate_key'));
        add_action('admin_post_manscaleai_revoke_key', array(__CLASS__, 'handle_revoke_key'));
        add_action('admin_post_manscaleai_save_author_pool', array(__CLASS__, 'handle_save_author_pool'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_admin_styles'));
        add_action('admin_init', array(__CLASS__, 'activation_redirect'));
        add_action('admin_init', array(__CLASS__, 'redirect_prior_admin_menu_slug'));
    }

    /** Redirect bookmarks from admin URLs that used the pre-rename menu slug. */
    public static function redirect_prior_admin_menu_slug(): void
    {
        $prior_slug = 'reg' . 'ioscale';
        if (! is_admin() || ! isset($_GET['page']) || $_GET['page'] !== $prior_slug) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=manscaleai'));
        exit;
    }

    public static function activation_redirect(): void
    {
        if (get_transient('manscaleai_activation_redirect')) {
            delete_transient('manscaleai_activation_redirect');

            if (isset($_GET['activate-multi'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                return;
            }

            wp_safe_redirect(admin_url('admin.php?page=manscaleai'));
            exit;
        }
    }

    public static function add_admin_menu(): void
    {
        $icon_svg = self::admin_menu_icon_data_uri();

        add_menu_page(
            'ManscaleAI Integration',
            'ManscaleAI',
            'manage_options',
            'manscaleai',
            array(__CLASS__, 'render_settings_page'),
            $icon_svg,
            100
        );
    }

    /**
     * Admin sidebar icon: use plugin logo.svg (not a separate hardcoded graphic).
     */
    private static function admin_menu_icon_data_uri(): string
    {
        $path = MANSCALEAI_PLUGIN_DIR . 'logo.svg';
        if (! is_readable($path)) {
            return 'dashicons-admin-post';
        }

        $svg = file_get_contents($path);
        if ($svg === false || $svg === '') {
            return 'dashicons-admin-post';
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public static function enqueue_admin_styles($hook): void
    {
        if ($hook !== 'toplevel_page_manscaleai') {
            return;
        }

        wp_add_inline_style('wp-admin', '
            .manscaleai-card {
                background: white;
                padding: 25px;
                margin: 20px 0;
                border: 1px solid #ddd;
                border-radius: 4px;
            }
            .manscaleai-api-key-box {
                background: #f9f9f9;
                padding: 12px 15px;
                margin: 10px 0;
                border-radius: 4px;
                border: 1px solid #ddd;
                font-family: monospace;
                word-break: break-all;
                position: relative;
            }
            .manscaleai-key-item {
                background: #fafafa;
                padding: 15px;
                margin: 10px 0;
                border: 1px solid #e0e0e0;
                border-radius: 4px;
            }
            .manscaleai-footer {
                margin-top: 30px;
                padding-top: 20px;
                border-top: 1px solid #eee;
                font-size: 13px;
                color: #666;
            }
            .manscaleai-footer a {
                color: #666;
                text-decoration: none;
            }
            .manscaleai-footer a:hover {
                color: #2271b1;
            }
        ');

        wp_enqueue_script('manscaleai-admin', MANSCALEAI_PLUGIN_URL . 'admin/js/admin.js', array(), MANSCALEAI_VERSION, true);

        wp_localize_script('manscaleai-admin', 'manscaleaiL10n', array(
            'hide' => __('Hide', 'manscaleai-integration'),
            'show' => __('Show', 'manscaleai-integration'),
            'copied' => __('Copied', 'manscaleai-integration'),
        ));
    }

    public static function render_settings_page(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        require_once MANSCALEAI_PLUGIN_DIR . 'admin/views/settings-page.php';
    }

    public static function handle_generate_key(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('manscaleai_generate_key');

        $api_key = ManscaleAI_Auth::generate_api_key();

        wp_safe_redirect(add_query_arg(array(
            'page' => 'manscaleai',
            'generated' => '1',
            'key' => urlencode($api_key),
            '_wpnonce' => wp_create_nonce('manscaleai_key_generated'),
        ), admin_url('admin.php')));
        exit;
    }

    public static function handle_revoke_key(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('manscaleai_revoke_key');

        $api_key = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';

        if ($api_key) {
            ManscaleAI_Auth::revoke_api_key($api_key);
        }

        wp_safe_redirect(add_query_arg(array(
            'page' => 'manscaleai',
            'revoked' => '1',
        ), admin_url('admin.php')));
        exit;
    }

    public static function handle_save_author_pool(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('manscaleai_author_pool');

        $raw = isset($_POST['manscaleai_author_pool']) ? wp_unslash($_POST['manscaleai_author_pool']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if (! is_array($raw)) {
            $raw = array();
        }

        $candidates = array_map('intval', $raw);
        $allowed = array_flip(ManscaleAI_Authors::get_publish_capable_user_ids());
        $sanitized = array();
        foreach ($candidates as $uid) {
            if ($uid > 0 && isset($allowed[$uid])) {
                $sanitized[] = $uid;
            }
        }
        $sanitized = array_values(array_unique($sanitized));

        if ($sanitized === array()) {
            delete_option(ManscaleAI_Authors::OPTION_POOL);
        } else {
            update_option(ManscaleAI_Authors::OPTION_POOL, $sanitized, false);
        }

        wp_safe_redirect(add_query_arg(array(
            'page' => 'manscaleai',
            'authors_saved' => '1',
        ), admin_url('admin.php')));
        exit;
    }
}
