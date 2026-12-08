<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Handles Ninja Forms-specific Gateway settings and recommendations.
 */
class Ibs_Webmcp_Gateway_Ninja_Forms_Admin
{
    /**
     * Register Ninja Forms integration hooks.
     */
    public function __construct()
    {
        add_action(
            'ibs_webmcp_gateway_register_integration_settings_fields',
            [$this, 'register_recommendation_field']
        );

        // add_action(
        //     'admin_notices',
        //     [$this, 'render_ninja_forms_webmcp_admin_notice']
        // );
    }

    /**
     * Register the Ninja Forms recommendation as a separate settings row.
     */
    public function register_recommendation_field()
    {
        $status = $this->get_ninja_forms_webmcp_status();

        if (empty($status['ninja_forms_installed'])) {
            return;
        }

        $can_show = ! empty($status['addon_file'])
            ? current_user_can('activate_plugins')
            : current_user_can('install_plugins');

        if (! $can_show) {
            return;
        }

        add_settings_field(
            'ibs_webmcp_gateway_ninja_forms_recommendation',
            'Ninja Forms Integration',
            [$this, 'render_ninja_forms_webmcp_recommendation'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION,
            [
                'addon_file' => $status['addon_file'],
            ]
        );
    }

    /**
     * Detect Ninja Forms and its IBS WebMCP add-on.
     *
     * @return array Plugin detection status.
     */
    private function get_ninja_forms_webmcp_status()
    {
        if (
            ! function_exists('get_plugins')
            || ! function_exists('is_plugin_active')
        ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();

        $ninja_forms_installed = false;
        $addon_file            = '';
        $addon_active          = false;

        /*
         * Detect Ninja Forms, whether active or inactive.
         */
        foreach ($plugins as $plugin_file => $plugin_data) {
            $name = isset($plugin_data['Name'])
                ? trim(wp_strip_all_tags($plugin_data['Name']))
                : '';

            $text_domain = isset($plugin_data['TextDomain'])
                ? strtolower($plugin_data['TextDomain'])
                : '';

            if (
                $plugin_file === 'ninja-forms/ninja-forms.php'
                || $text_domain === 'ninja-forms'
                || preg_match('/^Ninja Forms$/i', $name)
            ) {
                $ninja_forms_installed = true;
                break;
            }
        }

        /*
         * Detect IBS WebMCP for Ninja Forms.
         */
        foreach ($plugins as $plugin_file => $plugin_data) {
            $name = isset($plugin_data['Name'])
                ? trim(wp_strip_all_tags($plugin_data['Name']))
                : '';

            $is_addon =
                strpos(
                    $plugin_file,
                    'ibs-webmcp-for-ninja-forms/'
                ) === 0
                || strcasecmp(
                    $name,
                    'IBS WebMCP for Ninja Forms'
                ) === 0;

            if (! $is_addon) {
                continue;
            }

            $addon_file   = $plugin_file;
            $addon_active = is_plugin_active($plugin_file);

            // Support network-activated plugins on multisite.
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
            'ninja_forms_installed' => $ninja_forms_installed,
            'addon_file'            => $addon_file,
            'addon_active'          => $addon_active,
        ];
    }

    /**
     * Render the Ninja Forms settings-row recommendation.
     *
     * @param array $args Settings field arguments.
     */
    public function render_ninja_forms_webmcp_recommendation($args)
    {

        $status = $this->get_ninja_forms_webmcp_status();

        if (! empty($status['addon_active'])) {
            echo '<p class="description" style="margin:-2px 0 0 !important;line-height:1.5;">';
            echo esc_html__('IBS WebMCP for Ninja Forms is active.', 'ibs-webmcp-gateway');
            echo ' ';
            echo Ibs_Webmcp_Gateway_Integration_Dashboard_Redirect::dashboard_link(
                'ninja_forms',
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
                'IBS WebMCP for Ninja Forms is installed but inactive.',
                'ibs-webmcp-gateway'
            );

            echo ' <a href="' . esc_url($activate_url) . '">';
            echo esc_html__(
                'Activate plugin',
                'ibs-webmcp-gateway'
            );
            echo '</a>';
        } else {
            // The add-on is missing.
            $install_url = add_query_arg(
                [
                    'tab'  => 'search',
                    'type' => 'term',
                    's'    => 'IBS WebMCP for Ninja Forms',
                ],
                self_admin_url('plugin-install.php')
            );

            echo esc_html__(
                'Ninja Forms is installed. Enable WebMCP support for your forms with ',
                'ibs-webmcp-gateway'
            );

            echo '<a href="' . esc_url($install_url) . '">';
            echo esc_html__(
                'IBS WebMCP for Ninja Forms',
                'ibs-webmcp-gateway'
            );
            echo '</a>.';
        }

        echo '</p>';
    }

    /**
     * Display the dismissible Ninja Forms admin notice.
     */
    public function render_ninja_forms_webmcp_admin_notice()
    {
        $page = isset($_GET['page'])
            ? sanitize_key(wp_unslash($_GET['page']))
            : '';

        if ($page !== IBS_WEBMCP_GATEWAY_SLUG) {
            return;
        }

        $status = $this->get_ninja_forms_webmcp_status();

        if (
            empty($status['ninja_forms_installed'])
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
                    'Ninja Forms is installed, but IBS WebMCP for Ninja Forms is inactive.',
                    'ibs-webmcp-gateway'
                ),
                esc_url($url),
                esc_html__(
                    'Activate plugin',
                    'ibs-webmcp-gateway'
                )
            );
        } else {
            if (! current_user_can('install_plugins')) {
                return;
            }

            $url = add_query_arg(
                [
                    'tab'  => 'search',
                    'type' => 'term',
                    's'    => 'IBS WebMCP for Ninja Forms',
                ],
                self_admin_url('plugin-install.php')
            );

            $message = sprintf(
                '%s <a href="%s">%s</a>.',
                esc_html__(
                    'Ninja Forms is installed. Enable WebMCP support for your forms with',
                    'ibs-webmcp-gateway'
                ),
                esc_url($url),
                esc_html__(
                    'IBS WebMCP for Ninja Forms',
                    'ibs-webmcp-gateway'
                )
            );
        }

        printf(
            '<div class="notice notice-info is-dismissible"><p>%s</p></div>',
            wp_kses_post($message)
        );
    }
}
