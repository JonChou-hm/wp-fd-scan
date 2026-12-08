<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Handles WPForms-specific Gateway settings and recommendations.
 */
class Ibs_Webmcp_Gateway_WPForms_Admin
{
    /**
     * Register WPForms hooks.
     */
    public function __construct()
    {
        add_action(
            'ibs_webmcp_gateway_register_integration_settings_fields',
            [$this, 'register_recommendation_field']
        );

        // add_action(
        //     'admin_notices',
        //     [$this, 'render_wpforms_webmcp_admin_notice']
        // );
    }

    /**
     * Register the WPForms recommendation as a separate settings row.
     */
    public function register_recommendation_field()
    {
        $status = $this->get_wpforms_webmcp_status();

        if (empty($status['wpforms_installed'])) {
            return;
        }

        $can_show = ! empty($status['addon_file'])
            ? current_user_can('activate_plugins')
            : current_user_can('install_plugins');

        if (! $can_show) {
            return;
        }

        add_settings_field(
            'ibs_webmcp_gateway_wpforms_recommendation',
            'WPForms Integration',
            [$this, 'render_wpforms_webmcp_recommendation'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION,
            [
                'addon_file' => $status['addon_file'],
            ]
        );
    }

    /**
     * Detect WPForms and its IBS WebMCP add-on.
     *
     * @return array
     */
    private function get_wpforms_webmcp_status()
    {
        if (
            ! function_exists('get_plugins')
            || ! function_exists('is_plugin_active')
        ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();

        $wpforms_installed = false;
        $addon_file        = '';
        $addon_active      = false;

        // Detect WPForms, whether active or inactive.
        foreach ($plugins as $plugin_file => $plugin_data) {
            $name = isset($plugin_data['Name'])
                ? trim(wp_strip_all_tags($plugin_data['Name']))
                : '';

            $text_domain = isset($plugin_data['TextDomain'])
                ? strtolower($plugin_data['TextDomain'])
                : '';

            if (
                in_array(
                    $plugin_file,
                    [
                        'wpforms-lite/wpforms.php',
                        'wpforms/wpforms.php',
                    ],
                    true
                )
                || in_array(
                    $text_domain,
                    ['wpforms', 'wpforms-lite'],
                    true
                )
                || preg_match('/^WPForms(?: Lite)?$/i', $name)
            ) {
                $wpforms_installed = true;
                break;
            }
        }

        // Detect the IBS WebMCP for WPForms add-on.
        foreach ($plugins as $plugin_file => $plugin_data) {
            $name = isset($plugin_data['Name'])
                ? trim(wp_strip_all_tags($plugin_data['Name']))
                : '';

            $is_addon =
                strpos($plugin_file, 'ibs-webmcp-for-wpforms/') === 0
                || strcasecmp(
                    $name,
                    'IBS WebMCP for WPForms'
                ) === 0;

            if (! $is_addon) {
                continue;
            }

            $addon_file   = $plugin_file;
            $addon_active = is_plugin_active($plugin_file);

            if (
                ! $addon_active
                && is_multisite()
                && is_plugin_active_for_network($plugin_file)
            ) {
                $addon_active = true;
            }

            break;
        }

        return [
            'wpforms_installed' => $wpforms_installed,
            'addon_file'        => $addon_file,
            'addon_active'      => $addon_active,
        ];
    }

    /**
     * Render the WPForms settings-row recommendation.
     *
     * @param array $args Settings field arguments.
     */
    public function render_wpforms_webmcp_recommendation($args)
    {

        $status = $this->get_wpforms_webmcp_status();

        if (! empty($status['addon_active'])) {
            echo '<p class="description" style="margin:-2px 0 0 !important;line-height:1.5;">';

            echo esc_html__(
                'IBS WebMCP for WPForms is active.',
                'ibs-webmcp-gateway'
            );

            echo ' ';

            echo Ibs_Webmcp_Gateway_Integration_Dashboard_Redirect::dashboard_link(
                'wpforms',
                'Open dashboard'
            );

            echo '</p>';

            return;
        }

        $addon_file = isset($args['addon_file'])
            ? sanitize_text_field($args['addon_file'])
            : '';

        echo '<p class="description" style="margin:-2px 0 0 !important;line-height:1.5;">';

        if ($addon_file !== '') {
            // The add-on is installed but inactive.
            $activate_url = wp_nonce_url(
                add_query_arg(
                    [
                        'action' => 'activate',
                        'plugin' => $addon_file,
                    ],
                    self_admin_url('plugins.php')
                ),
                'activate-plugin_' . $addon_file
            );

            echo esc_html__(
                'IBS WebMCP for WPForms is installed but inactive.',
                'ibs-webmcp-gateway'
            );

            echo ' <a href="' . esc_url($activate_url) . '">';
            echo esc_html__('Activate plugin', 'ibs-webmcp-gateway');
            echo '</a>';
        } else {
            // The add-on is missing.
            $install_url = add_query_arg(
                [
                    'tab'  => 'search',
                    'type' => 'term',
                    's'    => 'IBS WebMCP for WPForms',
                ],
                self_admin_url('plugin-install.php')
            );

            echo esc_html__(
                'WPForms is installed. Enable WebMCP support for your forms with ',
                'ibs-webmcp-gateway'
            );

            echo '<a href="' . esc_url($install_url) . '">';
            echo esc_html__(
                'IBS WebMCP for WPForms',
                'ibs-webmcp-gateway'
            );
            echo '</a>.';
        }

        echo '</p>';
    }

    /**
     * Display the dismissible WPForms admin notice.
     */
    public function render_wpforms_webmcp_admin_notice()
    {
        $page = isset($_GET['page'])
            ? sanitize_key(wp_unslash($_GET['page']))
            : '';

        if ($page !== IBS_WEBMCP_GATEWAY_SLUG) {
            return;
        }

        $status = $this->get_wpforms_webmcp_status();

        if (
            empty($status['wpforms_installed'])
            || ! empty($status['addon_active'])
        ) {
            return;
        }

        $addon_file = $status['addon_file'] ?? '';

        if ($addon_file !== '') {
            if (! current_user_can('activate_plugins')) {
                return;
            }

            $url = wp_nonce_url(
                add_query_arg(
                    [
                        'action' => 'activate',
                        'plugin' => $addon_file,
                    ],
                    self_admin_url('plugins.php')
                ),
                'activate-plugin_' . $addon_file
            );

            $message = sprintf(
                '%s <a href="%s">%s</a>.',
                esc_html__(
                    'WPForms is installed, but IBS WebMCP for WPForms is inactive.',
                    'ibs-webmcp-gateway'
                ),
                esc_url($url),
                esc_html__('Activate plugin', 'ibs-webmcp-gateway')
            );
        } else {
            if (! current_user_can('install_plugins')) {
                return;
            }

            $url = add_query_arg(
                [
                    'tab'  => 'search',
                    'type' => 'term',
                    's'    => 'IBS WebMCP for WPForms',
                ],
                self_admin_url('plugin-install.php')
            );

            $message = sprintf(
                '%s <a href="%s">%s</a>.',
                esc_html__(
                    'WPForms is installed. Enable WebMCP support for your forms with',
                    'ibs-webmcp-gateway'
                ),
                esc_url($url),
                esc_html__('IBS WebMCP for WPForms', 'ibs-webmcp-gateway')
            );
        }

        printf(
            '<div class="notice notice-info is-dismissible"><p>%s</p></div>',
            wp_kses_post($message)
        );
    }
}
