<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Provides secure dashboard links for form integrations.
 */
class Ibs_Webmcp_Gateway_Integration_Dashboard_Redirect
{
    public const ACTION = 'ibs_webmcp_gateway_open_integration_dashboard';

    /**
     * Register the dashboard redirect handler.
     */
    public static function register_hooks()
    {
        add_action(
            'admin_post_' . self::ACTION,
            [__CLASS__, 'handle_redirect']
        );
    }

    /**
     * Integration configuration.
     *
     * IMPORTANT:
     * Each dashboard_page must match the actual page slug
     * registered by that add-on.
     */
    private static function integrations()
    {
        return [
            'wpforms' => [
                'plugin_folder' => 'ibs-webmcp-for-wpforms/',
                'plugin_name'   => 'IBS WebMCP for WPForms',
                'dashboard_page' => 'ibs-webmcp-for-wpforms',
            ],

            'ninja_forms' => [
                'plugin_folder' => 'ibs-webmcp-for-ninja-forms/',
                'plugin_name'   => 'IBS WebMCP for Ninja Forms',
                'dashboard_page' => 'ibs-webmcp-for-ninja-forms',
            ],

            'gravity_forms' => [
                'plugin_folder' => 'webmcpfy-gravity-forms/',
                'plugin_name'   => 'WebMCPFY Gravity Forms',
                'dashboard_page' => 'webmcpfy-gravity-forms',
            ],

            'contact_form_7' => [
                'plugin_folder' => 'webmcpfy-contact-form-7/',
                'plugin_name'   => 'WebMCPFY Contact Form 7',
                'dashboard_page' => 'webmcpfy-contact-form-7',
            ],
        ];
    }

    /**
     * Find the installed plugin file.
     *
     * @param array $config Integration configuration.
     * @return string
     */
    private static function find_plugin_file($config)
    {
        if (
            ! function_exists('get_plugins')
            || ! function_exists('is_plugin_active')
        ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach (get_plugins() as $plugin_file => $plugin_data) {
            $name = isset($plugin_data['Name'])
                ? trim(wp_strip_all_tags($plugin_data['Name']))
                : '';

            if (
                strpos($plugin_file, $config['plugin_folder']) === 0
                || strcasecmp($name, $config['plugin_name']) === 0
            ) {
                return $plugin_file;
            }
        }

        return '';
    }

    /**
     * Return a dashboard link only when the add-on is active.
     *
     * @param string $integration Integration key.
     * @param string $label Link text.
     * @return string
     */
    public static function dashboard_link(
        $integration,
        $label = 'Open dashboard'
    ) {
        $integrations = self::integrations();

        if (
            ! isset($integrations[$integration])
            || ! current_user_can('manage_options')
        ) {
            return '';
        }

        $plugin_file = self::find_plugin_file(
            $integrations[$integration]
        );

        if (
            ! $plugin_file
            || ! is_plugin_active($plugin_file)
        ) {
            return '';
        }

        $url = add_query_arg(
            [
                'action'      => self::ACTION,
                'integration' => $integration,
            ],
            admin_url('admin-post.php')
        );

        $url = wp_nonce_url(
            $url,
            self::ACTION . '_' . $integration
        );

        return sprintf(
            '<a href="%s">%s</a>',
            esc_url($url),
            esc_html($label)
        );
    }

    /**
     * Validate the request and redirect to the integration dashboard.
     */
    public static function handle_redirect()
    {
        if (! current_user_can('manage_options')) {
            wp_die(
                esc_html__('You are not allowed to access this dashboard.', 'ibs-webmcp-gateway')
            );
        }

        $integration = isset($_GET['integration'])
            ? sanitize_key(wp_unslash($_GET['integration']))
            : '';

        $integrations = self::integrations();

        if (! isset($integrations[$integration])) {
            wp_die(
                esc_html__('Invalid integration.', 'ibs-webmcp-gateway')
            );
        }

        check_admin_referer(
            self::ACTION . '_' . $integration
        );

        $config = $integrations[$integration];
        $plugin_file = self::find_plugin_file($config);

        if (
            ! $plugin_file
            || ! is_plugin_active($plugin_file)
        ) {
            wp_die(
                esc_html__('The integration add-on is not installed and active.', 'ibs-webmcp-gateway')
            );
        }

        $dashboard_url = add_query_arg(
            'page',
            $config['dashboard_page'],
            admin_url('admin.php')
        );

        wp_safe_redirect($dashboard_url);
        exit;
    }
}
