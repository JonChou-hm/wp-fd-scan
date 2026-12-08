<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.8
 *
 * @package    IBS_WebMCP_For_WPForms
 * @subpackage IBS_WebMCP_For_WPForms/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    IBS_WebMCP_For_WPForms
 * @subpackage IBS_WebMCP_For_WPForms/admin
 * @author     ibsofts
 */
class Ibs_Webmcp_For_Wpforms_Admin
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.8
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.8
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.8
     * @param      string    $plugin_name       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {

        $this->plugin_name = $plugin_name;
        $this->version = $version;

        add_action(
            'admin_menu',
            array($this, 'add_admin_menu')
        );

        add_action(
            'admin_bar_menu',
            array($this, 'add_admin_bar_menu'),
            9999
        );

        // Allow IBS WebMCP Gateway to render this dashboard natively.
        add_action(
            'ibs_webmcp_gateway_render_wpforms_dashboard',
            array($this, 'render_gateway_dashboard')
        );

        // Handle registry refresh from IBS WebMCP Gateway.
        add_action(
            'admin_post_ibs_webmcp_for_wpforms_refresh_gateway_cache',
            array($this, 'handle_gateway_cache_refresh')
        );

    }

    /**
     * Register the WPForms dashboard stylesheet.
     *
     * Load it on both the standalone WPForms dashboard
     * and the IBS WebMCP Gateway dashboard.
     */
    public function enqueue_styles($hook)
    {
        $allowed_pages = array(
            'wpforms_page_ibs-webmcp-for-wpforms',
            'toplevel_page_ibs-webmcp-gateway',
        );

        if (!in_array($hook, $allowed_pages, true)) {
            return;
        }

        wp_enqueue_style(
            $this->plugin_name,
            plugin_dir_url(__FILE__) . 'css/ibs-webmcp-for-wpforms-admin.css',
            array(),
            $this->version,
            'all'
        );
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.8
     */
    public function enqueue_scripts($hook)
    {

        if ($hook !== 'wpforms_page_wpforms-builder') {
            return;
        }

        wp_enqueue_script(
            $this->plugin_name,
            plugin_dir_url(__FILE__) . 'js/ibs-webmcp-for-wpforms-admin.js',
            array('jquery'),
            $this->version,
            false
        );

        wp_localize_script(
            $this->plugin_name,
            'ibs_webmcp_for_wpforms',
            array(
                'nonce' => wp_create_nonce(
                    'ibs_webmcp_for_wpforms_nonce'
                ),
            )
        );
    }

    //custom code
    public function add_admin_menu()
    {
        add_submenu_page(
            'wpforms-overview',
            'IBS WebMCP for WPForms',
            'IBS WebMCP for WPForms',
            'manage_options',
            'ibs-webmcp-for-wpforms',
            array($this, 'render_ibs_webmcp_for_wpforms_settings_page')
        );
    }

    // public function render_ibs_webmcp_for_wpforms_settings_page()
    // {
    //     $api = new Ibs_Webmcp_For_Wpforms_Api();

    //     $forms_count = $api->get_exposed_forms_count();
    //     $forms = $api->get_exposed_forms();
    //     $api->refresh_cache();

    //     $ibs_webmcp_for_wpforms_cache = get_transient('ibs_webmcp_for_wpforms_cache');

    //     require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR .
    //         'admin/partials/ibs-webmcp-for-wpforms-admin-display.php';
    // }

    /**
     * Render the standalone WPForms dashboard.
     */
    public function render_ibs_webmcp_for_wpforms_settings_page()
    {
        $this->render_dashboard(false);
    }

    /**
     * Render the WPForms dashboard inside IBS WebMCP Gateway.
     */
    public function render_gateway_dashboard()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $this->render_dashboard(true);
    }

    /**
     * Shared WPForms dashboard renderer.
     *
     * @param bool $is_gateway_dashboard Whether rendering inside Gateway.
     */
    private function render_dashboard($is_gateway_dashboard = false)
    {
        $api = new Ibs_Webmcp_For_Wpforms_Api();

        $forms_count = $api->get_exposed_forms_count();

        $forms = $api->get_exposed_forms();

        $api->refresh_cache();

        $ibs_webmcp_for_wpforms_cache = get_transient(
            'ibs_webmcp_for_wpforms_cache'
        );

        require IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR .
            'admin/partials/ibs-webmcp-for-wpforms-admin-display.php';
    }

    /**
     * Refresh WPForms registry cache from Gateway dashboard.
     */
    public function handle_gateway_cache_refresh()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to perform this action.', 'ibs-webmcp-for-wpforms')
            );
        }

        check_admin_referer(
            'ibs_webmcp_for_wpforms_refresh_gateway_cache'
        );

        $api = new Ibs_Webmcp_For_Wpforms_Api();

        $forms = $api->get_exposed_forms();

        set_transient(
            'ibs_webmcp_for_wpforms_cache',
            $forms,
            DAY_IN_SECONDS
        );

        // Return to Gateway → Active Plugins.
        $redirect_url = add_query_arg(
            array(
                'page' => 'ibs-webmcp-gateway',
                'dashboard_tab' => 'active_plugins',
            ),
            admin_url('admin.php')
        );

        wp_safe_redirect($redirect_url);
        exit;
    }

    public function add_admin_bar_menu($wp_admin_bar)
    {
        $wp_admin_bar->add_node(
            array(
                'id' => 'ibs_webmcp_for_wpforms',
                'parent' => 'wpforms-menu',
                'title' => 'IBS WebMCP for WPForms',
                'href' => admin_url(
                    'admin.php?page=ibs-webmcp-for-wpforms'
                ),
            )
        );
    }
}
