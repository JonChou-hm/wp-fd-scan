<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Handles Contact Form 7 Gateway settings and recommendations.
 */
class Ibs_Webmcp_Gateway_Contact_Form_7_Admin
{
    /**
     * Register Contact Form 7 integration hooks.
     */
    public function __construct()
    {
        add_action(
            'ibs_webmcp_gateway_register_integration_settings_fields',
            [$this, 'register_recommendation_field']
        );

        // add_action(
        //     'admin_notices',
        //     [$this, 'render_contact_form_7_webmcp_admin_notice']
        // );
    }

    /**
     * Register the Contact Form 7 recommendation as a separate settings row.
     */
    public function register_recommendation_field()
    {
        $status = $this->get_contact_form_7_webmcp_status();

        if (
            empty($status['contact_form_7_installed'])
        ) {
            return;
        }

        $can_show = ! empty($status['addon_file'])
            ? current_user_can('activate_plugins')
            : current_user_can('install_plugins');

        if (! $can_show) {
            return;
        }

        add_settings_field(
            'ibs_webmcp_gateway_contact_form_7_recommendation',
            'Contact Form 7 Integration',
            [$this, 'render_contact_form_7_webmcp_recommendation'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION,
            [
                'addon_file' => $status['addon_file'],
            ]
        );
    }

    /**
     * Detect Contact Form 7 and its WebMCPFY add-on.
     *
     * @return array
     */
    private function get_contact_form_7_webmcp_status()
    {
        if (
            ! function_exists('get_plugins')
            || ! function_exists('is_plugin_active')
        ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();

        $contact_form_7_installed = false;
        $addon_file               = '';
        $addon_active             = false;

        /*
         * Detect the parent Contact Form 7 plugin.
         */
        foreach ($plugins as $plugin_file => $plugin_data) {
            $name = isset($plugin_data['Name'])
                ? trim(wp_strip_all_tags($plugin_data['Name']))
                : '';

            $text_domain = isset($plugin_data['TextDomain'])
                ? strtolower($plugin_data['TextDomain'])
                : '';

            if (
                $plugin_file === 'contact-form-7/wp-contact-form-7.php'
                || $text_domain === 'contact-form-7'
                || preg_match('/^Contact Form 7$/i', $name)
            ) {
                $contact_form_7_installed = true;
                break;
            }
        }

        /*
         * Detect the WebMCPFY Contact Form 7 add-on.
         */
        foreach ($plugins as $plugin_file => $plugin_data) {
            $name = isset($plugin_data['Name'])
                ? trim(wp_strip_all_tags($plugin_data['Name']))
                : '';

            $is_addon =
                strpos(
                    $plugin_file,
                    'webmcpfy-contact-form-7/'
                ) === 0
                || strcasecmp(
                    $name,
                    'WebMCPFY Contact Form 7'
                ) === 0;

            if (! $is_addon) {
                continue;
            }

            $addon_file   = $plugin_file;
            $addon_active = is_plugin_active($plugin_file);

            // Support network-activated add-ons on multisite.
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
            'contact_form_7_installed' => $contact_form_7_installed,
            'addon_file'               => $addon_file,
            'addon_active'             => $addon_active,
        ];
    }

    /**
     * Render the Contact Form 7 settings-row recommendation.
     *
     * @param array $args Settings field arguments.
     */
    public function render_contact_form_7_webmcp_recommendation($args)
    {

        $status = $this->get_contact_form_7_webmcp_status();

        if (! empty($status['addon_active'])) {
            echo '<p class="description" style="margin:-2px 0 0 !important;line-height:1.5;">';
            echo esc_html__('WebMCPFY Contact Form 7 is active.', 'ibs-webmcp-gateway');
            echo ' ';
            echo Ibs_Webmcp_Gateway_Integration_Dashboard_Redirect::dashboard_link(
                'contact_form_7',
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
                'WebMCPFY Contact Form 7 is installed but inactive.',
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
                    's'    => 'WebMCPFY Contact Form 7',
                ],
                self_admin_url('plugin-install.php')
            );

            echo esc_html__(
                'Contact Form 7 is installed. Enable WebMCP support for your forms with ',
                'ibs-webmcp-gateway'
            );

            echo '<a href="' . esc_url($install_url) . '">';
            echo esc_html__(
                'WebMCPFY Contact Form 7',
                'ibs-webmcp-gateway'
            );
            echo '</a>.';
        }

        echo '</p>';
    }

    /**
     * Display the dismissible Contact Form 7 admin notice.
     */
    public function render_contact_form_7_webmcp_admin_notice()
    {
        $page = isset($_GET['page'])
            ? sanitize_key(wp_unslash($_GET['page']))
            : '';

        if ($page !== IBS_WEBMCP_GATEWAY_SLUG) {
            return;
        }

        $status = $this->get_contact_form_7_webmcp_status();

        if (
            empty($status['contact_form_7_installed'])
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
                    'Contact Form 7 is installed, but WebMCPFY Contact Form 7 is inactive.',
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
                    's'    => 'WebMCPFY Contact Form 7',
                ],
                self_admin_url('plugin-install.php')
            );

            $message = sprintf(
                '%s <a href="%s">%s</a>.',
                esc_html__(
                    'Contact Form 7 is installed. Enable WebMCP support for your forms with',
                    'ibs-webmcp-gateway'
                ),
                esc_url($url),
                esc_html__(
                    'WebMCPFY Contact Form 7',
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
