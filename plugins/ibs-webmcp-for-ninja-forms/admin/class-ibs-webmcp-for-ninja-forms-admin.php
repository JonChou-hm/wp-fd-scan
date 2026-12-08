<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.7
 *
 * @package    IBS_WebMCP_For_Ninja_Forms
 * @subpackage IBS_WebMCP_For_Ninja_Forms/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    IBS_WebMCP_For_Ninja_Forms
 * @subpackage IBS_WebMCP_For_Ninja_Forms/admin
 * @author     ibsofts
 */
class IBS_Webmcp_For_Ninja_Forms_Admin
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.7
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.7
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.7
     * @param      string    $plugin_name       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        add_action('admin_menu', array($this, 'add_admin_menu'), 99);

        add_action('admin_init', array($this, 'save_settings'));

        // Allow IBS WebMCP Gateway to render Ninja Forms dashboard.
        add_action(
            'ibs_webmcp_gateway_render_ninja_forms_dashboard',
            array($this, 'render_gateway_dashboard')
        );

        // Handle registry refresh from IBS WebMCP Gateway.
        add_action(
            'admin_post_ibs_webmcp_for_ninja_forms_refresh_gateway_cache',
            array($this, 'handle_gateway_refresh_cache')
        );
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.7
     */
    public function enqueue_styles($hook)
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in IBS_Webmcp_For_Ninja_Forms_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The IBS_Webmcp_For_Ninja_Forms_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */

        $gateway_hook = defined('IBS_WEBMCP_GATEWAY_SLUG')
            ? 'toplevel_page_' . IBS_WEBMCP_GATEWAY_SLUG
            : 'toplevel_page_ibs-webmcp-gateway';

        $allowed_hooks = array(
            'ninja-forms_page_' . IBS_WEBMCP_FOR_NINJA_FORMS_SLUG,
            $gateway_hook,
        );

        if (!in_array($hook, $allowed_hooks, true)) {
            return;
        }

        wp_enqueue_style($this->plugin_name, IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_URL . 'admin/css/ibs-webmcp-for-ninja-forms-admin.css', array(), $this->version, 'all');

    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.7
     */
    public function enqueue_scripts($hook)
    {
        $gateway_hook = defined('IBS_WEBMCP_GATEWAY_SLUG')
            ? 'toplevel_page_' . IBS_WEBMCP_GATEWAY_SLUG
            : 'toplevel_page_ibs-webmcp-gateway';

        $allowed_hooks = array(
            'ninja-forms_page_' . IBS_WEBMCP_FOR_NINJA_FORMS_SLUG,
            $gateway_hook,
        );

        if (!in_array($hook, $allowed_hooks, true)) {
            return;
        }

        wp_enqueue_script($this->plugin_name, IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_URL . 'admin/js/ibs-webmcp-for-ninja-forms-admin.js', array('jquery'), $this->version, false);

        wp_localize_script(
            $this->plugin_name,
            IBS_WEBMCP_FOR_NINJA_FORMS_JS_OBJECT,
            array(
                'nonce' => wp_create_nonce(IBS_WEBMCP_FOR_NINJA_FORMS_NONCE_ACTION),
            )
        );
    }

    public function add_admin_menu()
    {
        add_submenu_page(
            IBS_WEBMCP_FOR_NINJA_FORMS_PARENT_MENU,
            IBS_WEBMCP_FOR_NINJA_FORMS_NAME,
            IBS_WEBMCP_FOR_NINJA_FORMS_NAME,
            'manage_options',
            IBS_WEBMCP_FOR_NINJA_FORMS_SLUG,
            array($this, 'render_settings_page')
        );
    }

    /**
     * Render standalone Ninja Forms dashboard.
     */
    public function render_settings_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $this->render_dashboard(false);
    }

    /**
     * Render Ninja Forms dashboard inside IBS WebMCP Gateway.
     */
    public function render_gateway_dashboard()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $this->render_dashboard(true);
    }

    /**
     * Handle registry refresh from Gateway dashboard.
     */
    public function handle_gateway_refresh_cache()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__(
                    'You do not have permission to perform this action.',
                    'ibs-webmcp-for-ninja-forms'
                )
            );
        }

        check_admin_referer(
            'ibs_webmcp_for_ninja_forms_refresh_gateway_cache'
        );

        $api = new IBS_Webmcp_For_Ninja_Forms_API();

        // Rebuild Ninja Forms registry.
        $api->rebuild_cache();

        // Invalidate Gateway's cached tool definitions.
        delete_transient('ibs_webmcp_gateway_tools_cache');

        // Return to Gateway → Active Plugins → Ninja Forms.
        $redirect_url = add_query_arg(
            array(
                'page' => 'ibs-webmcp-gateway',
                'dashboard_tab' => 'active_plugins',
                'active_plugin' => 'ninja_forms',
                'refreshed' => '1',
            ),
            admin_url('admin.php')
        );

        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Shared Ninja Forms dashboard renderer.
     *
     * @param bool $is_gateway_dashboard Whether rendered inside Gateway.
     */
    private function render_dashboard($is_gateway_dashboard = false)
    {
        $api = new IBS_Webmcp_For_Ninja_Forms_API();

        // Preserve existing standalone refresh behavior.
        if (
            !$is_gateway_dashboard &&
            isset($_GET['refreshed'], $_GET['_wpnonce']) &&
            '1' === sanitize_text_field(wp_unslash($_GET['refreshed'])) &&
            wp_verify_nonce(
                sanitize_text_field(wp_unslash($_GET['_wpnonce'])),
                'ibs_webmcp_for_ninja_forms_refresh_cache'
            )
        ) {
            $api->refresh_cache();
        }

        $ibs_webmcp_for_ninja_forms_cache = get_transient(
            IBS_WEBMCP_FOR_NINJA_FORMS_CACHE_KEY
        );

        $ibs_webmcp_for_ninja_forms_last_refresh = get_option(
            'ibs_webmcp_for_ninja_forms_last_refresh'
        );

        $ibs_webmcp_for_ninja_forms_cache_expiry = get_option(
            '_transient_timeout_' . IBS_WEBMCP_FOR_NINJA_FORMS_CACHE_KEY
        );

        $ibs_webmcp_for_ninja_forms_cache_remaining = 0;

        if ($ibs_webmcp_for_ninja_forms_cache_expiry) {
            $ibs_webmcp_for_ninja_forms_cache_remaining = max(
                0,
                $ibs_webmcp_for_ninja_forms_cache_expiry - time()
            );
        }

        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR .
            'admin/partials/ibs-webmcp-for-ninja-forms-admin-display.php';
    }

    public function save_settings()
    {
        if (
            !isset($_POST['ibs_webmcp_for_ninja_forms_nonce'])
            || !wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash($_POST['ibs_webmcp_for_ninja_forms_nonce'])
                ),
                IBS_WEBMCP_FOR_NINJA_FORMS_NONCE_ACTION
            )
        ) {
            return;
        }

        $ibs_webmcp_for_ninja_forms_enabled_forms = array();

        if (
            isset($_POST['enabled_forms'])
            && is_array($_POST['enabled_forms'])
        ) {

            $ibs_webmcp_for_ninja_forms_enabled_forms = array_map(
                'intval',
                wp_unslash($_POST['enabled_forms'])
            );
        }

        update_option(
            IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS,
            $ibs_webmcp_for_ninja_forms_enabled_forms
        );

        add_settings_error(
            'ibs_webmcp_for_ninja_forms',
            'settings_saved',
            'Settings saved successfully.',
            'updated'
        );
    }

    public function get_ninja_forms()
    {

        if (!function_exists('Ninja_Forms')) {
            return array();
        }

        $ibs_webmcp_for_ninja_forms = Ninja_Forms()->form()->get_forms();

        if (!is_array($ibs_webmcp_for_ninja_forms)) {
            return array();
        }

        return $ibs_webmcp_for_ninja_forms;
    }

    public function get_ninja_form_id($ibs_webmcp_for_ninja_forms_form)
    {

        if (!is_object($ibs_webmcp_for_ninja_forms_form) || !method_exists($ibs_webmcp_for_ninja_forms_form, 'get_id')) {
            return 0;
        }

        return absint($ibs_webmcp_for_ninja_forms_form->get_id());
    }

    public function get_ninja_form_title($ibs_webmcp_for_ninja_forms_form)
    {

        if (!is_object($ibs_webmcp_for_ninja_forms_form) || !method_exists($ibs_webmcp_for_ninja_forms_form, 'get_setting')) {
            return '';
        }

        return (string) $ibs_webmcp_for_ninja_forms_form->get_setting('title');
    }

    public function get_ninja_form_tool_name($ibs_webmcp_for_ninja_forms_form)
    {

        $ibs_webmcp_for_ninja_forms_form_id = $this->get_ninja_form_id($ibs_webmcp_for_ninja_forms_form);
        $ibs_webmcp_for_ninja_forms_form_title = $this->get_ninja_form_title($ibs_webmcp_for_ninja_forms_form);

        if (empty($ibs_webmcp_for_ninja_forms_form_id) || empty($ibs_webmcp_for_ninja_forms_form_title)) {
            return '';
        }

        $ibs_webmcp_for_ninja_forms_tool_name = sanitize_title($ibs_webmcp_for_ninja_forms_form_title);
        $ibs_webmcp_for_ninja_forms_tool_name = str_replace('-', '_', $ibs_webmcp_for_ninja_forms_tool_name);

        return $ibs_webmcp_for_ninja_forms_tool_name . '_' . $ibs_webmcp_for_ninja_forms_form_id;
    }

    public function get_ninja_form_fields($ibs_webmcp_for_ninja_forms_form)
    {
        if (!is_object($ibs_webmcp_for_ninja_forms_form) || !method_exists($ibs_webmcp_for_ninja_forms_form, 'get_id')) {
            return array();
        }

        if (!function_exists('Ninja_Forms')) {
            return array();
        }

        $ibs_webmcp_for_ninja_forms_form_id = absint($ibs_webmcp_for_ninja_forms_form->get_id());

        if (!$ibs_webmcp_for_ninja_forms_form_id) {
            return array();
        }

        $ibs_webmcp_for_ninja_forms_fields = Ninja_Forms()
            ->form($ibs_webmcp_for_ninja_forms_form_id)
            ->get_fields();

        /*
         * Ninja Forms can return an array or iterable object.
         */
        if (is_array($ibs_webmcp_for_ninja_forms_fields)) {
            return $ibs_webmcp_for_ninja_forms_fields;
        }

        if ($ibs_webmcp_for_ninja_forms_fields instanceof Traversable) {
            return iterator_to_array($ibs_webmcp_for_ninja_forms_fields);
        }

        return array();
    }

    public function get_ninja_field_type($ibs_webmcp_for_ninja_forms_field)
    {
        if (!is_object($ibs_webmcp_for_ninja_forms_field) || !method_exists($ibs_webmcp_for_ninja_forms_field, 'get_settings')) {
            return '';
        }

        $settings = $ibs_webmcp_for_ninja_forms_field->get_settings();

        return isset($settings['type'])
            ? (string) $settings['type']
            : '';
    }

    public function get_ninja_field_label($ibs_webmcp_for_ninja_forms_field)
    {
        if (!is_object($ibs_webmcp_for_ninja_forms_field) || !method_exists($ibs_webmcp_for_ninja_forms_field, 'get_settings')) {
            return '';
        }

        $settings = $ibs_webmcp_for_ninja_forms_field->get_settings();

        if (!empty($settings['label'])) {
            return (string) $settings['label'];
        }

        if (!empty($settings['admin_label'])) {
            return (string) $settings['admin_label'];
        }

        if (!empty($settings['type'])) {
            return (string) $settings['type'];
        }

        return '';
    }

    public function is_ninja_field_required($ibs_webmcp_for_ninja_forms_field)
    {
        if (!is_object($ibs_webmcp_for_ninja_forms_field) || !method_exists($ibs_webmcp_for_ninja_forms_field, 'get_settings')) {
            return false;
        }

        $settings = $ibs_webmcp_for_ninja_forms_field->get_settings();

        return !empty($settings['required']);
    }

    public function get_ninja_supported_form_fields($ibs_webmcp_for_ninja_forms_form)
    {

        $ibs_webmcp_for_ninja_forms_fields = $this->get_ninja_form_fields($ibs_webmcp_for_ninja_forms_form);
        // $supported_fields = $this->get_ninja_supported_fields();
        $supported_fields = IBS_Webmcp_For_Ninja_Forms::get_supported_fields();
        $filtered_fields = array();

        foreach ($ibs_webmcp_for_ninja_forms_fields as $ibs_webmcp_for_ninja_forms_field) {

            $ibs_webmcp_for_ninja_forms_field_type = $this->get_ninja_field_type($ibs_webmcp_for_ninja_forms_field);

            if (in_array($ibs_webmcp_for_ninja_forms_field_type, $supported_fields, true)) {
                $filtered_fields[] = $ibs_webmcp_for_ninja_forms_field;
            }
        }

        return $filtered_fields;
    }

    public function get_ninja_supported_fields_count($ibs_webmcp_for_ninja_forms_form)
    {

        $ibs_webmcp_for_ninja_forms_fields = $this->get_ninja_supported_form_fields($ibs_webmcp_for_ninja_forms_form);

        return count($ibs_webmcp_for_ninja_forms_fields);
    }


    public function get_ninja_required_fields_count($ibs_webmcp_for_ninja_forms_form)
    {

        $ibs_webmcp_for_ninja_forms_fields = $this->get_ninja_form_fields($ibs_webmcp_for_ninja_forms_form);
        $ibs_webmcp_for_ninja_forms_required_count = 0;

        foreach ($ibs_webmcp_for_ninja_forms_fields as $ibs_webmcp_for_ninja_forms_field) {

            if ($this->is_ninja_field_required($ibs_webmcp_for_ninja_forms_field)) {
                $ibs_webmcp_for_ninja_forms_required_count++;
            }
        }

        return $ibs_webmcp_for_ninja_forms_required_count;
    }


}
