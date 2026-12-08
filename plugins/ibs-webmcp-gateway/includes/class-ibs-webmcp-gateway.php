<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * The file that defines the core plugin class
 *
 * @link      https://www.ibsofts.com
 * @since      2.0.1
 *
 * @package    Ibs_Webmcp_Gateway
 * @subpackage Ibs_Webmcp_Gateway/includes
 */

class Ibs_Webmcp_Gateway
{
    /**
     * Loader instance.
     *
     * @since 2.0.1
     * @var Ibs_Webmcp_Gateway_Loader
     */
    protected $loader;

    /**
     * Plugin name.
     *
     * @since 2.0.1
     * @var string
     */
    protected $plugin_name;

    /**
     * Plugin version.
     *
     * @since 2.0.1
     * @var string
     */
    protected $version;

    /**
     * Constructor.
     *
     * @since 2.0.1
     */
    public function __construct()
    {

        if (defined('IBS_WEBMCP_GATEWAY_VERSION')) {
            $this->version = IBS_WEBMCP_GATEWAY_VERSION;
        } else {
            $this->version = '2.0.1';
        }

        $this->plugin_name = IBS_WEBMCP_GATEWAY_SLUG;

        $this->load_dependencies();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();

        $this->loader->add_action('init', $this, 'ibs_webmcp_gateway_register_tools');

        $this->loader->add_action('init', $this, 'ibs_webmcp_gateway_sync_tools');

        $this->loader->add_action('init', $this, 'ibs_webmcp_gateway_permission', 1);
    }

    /**
     * Load plugin dependencies.
     *
     * @since 2.0.1
     */
    private function load_dependencies()
    {

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-loader.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-i18n.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/class-ibs-webmcp-gateway-admin.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/integrations/class-ibs-webmcp-gateway-wpforms-admin.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/integrations/class-ibs-webmcp-gateway-ninja-forms-admin.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/integrations/class-ibs-webmcp-gateway-gravity-forms-admin.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/integrations/class-ibs-webmcp-gateway-contact-form-7-admin.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/integrations/class-ibs-webmcp-gateway-integration-dashboard-redirect.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'public/class-ibs-webmcp-gateway-public.php';

        $this->loader = new Ibs_Webmcp_Gatway_Loader();

        // WebMCP Core Classes

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-logger.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-api.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-tools.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-executor.php';

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-tool-registry.php';

        //WooCommerce Integration

        require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/woocommerce/class-ibs-webmcp-gateway-products.php';
    }

    /**
     * Set plugin locale.
     *
     * @since 2.0.1
     */
    private function set_locale()
    {

        $plugin_i18n = new Ibs_Webmcp_Gateway_i18n();
    }

    /**
     * Register admin hooks.
     *
     * @since 2.0.1
     */
    private function define_admin_hooks()
    {

        $plugin_admin = new Ibs_Webmcp_Gateway_Admin(
            $this->get_plugin_name(),
            $this->get_version()
        );

        // Initialize the separate WPForms integration admin class.
        new Ibs_Webmcp_Gateway_WPForms_Admin();

        // Initialize the separate Ninja Forms integration admin class.
        new Ibs_Webmcp_Gateway_Ninja_Forms_Admin();

        new Ibs_Webmcp_Gateway_Gravity_Forms_Admin();

        new Ibs_Webmcp_Gateway_Contact_Form_7_Admin();

        Ibs_Webmcp_Gateway_Integration_Dashboard_Redirect::register_hooks();

        $this->loader->add_action('admin_menu', $plugin_admin, 'add_menu');

        $this->loader->add_action('admin_init', $plugin_admin, 'register_settings');
    }

    /**
     * Register public hooks.
     *
     * @since 2.0.1
     */
    private function define_public_hooks()
    {

        $plugin_public = new Ibs_Webmcp_Gateway_Public(
            $this->get_plugin_name(),
            $this->get_version()
        );

        $this->loader->add_action(
            'wp_enqueue_scripts',
            $plugin_public,
            'enqueue_styles'
        );

        $this->loader->add_action(
            'wp_enqueue_scripts',
            $plugin_public,
            'enqueue_scripts'
        );

        /**
         * Register REST API
         */

        $plugin_api = new Ibs_WebMCP_Gateway_API();

    }

    /**
     * Run plugin.
     *
     * @since 2.0.1
     */
    public function run()
    {
        $this->loader->run();
    }

    /**
     * Get plugin name.
     *
     * @since 2.0.1
     */
    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    /**
     * Get loader.
     *
     * @since 2.0.1
     */
    public function get_loader()
    {
        return $this->loader;
    }

    /**
     * Get plugin version.
     *
     * @since 2.0.1
     */
    public function get_version()
    {
        return $this->version;
    }

    /**
     * Register WebMCP tools.
     *
     * @since 2.0.1
     */

    public function ibs_webmcp_gateway_register_tools()
    {
        $registry = Ibs_Webmcp_Gateway_Tool_Registry::instance();

        // Register custom tools before building the tool definitions.
        do_action('ibs_webmcp_gateway_register_tools', $registry);

        Ibs_WebMCP_Gateway_Tools::register();
    }

    public function ibs_webmcp_gateway_sync_tools()
    {

        $existing = get_option('ibs_webmcp_gateway_enabled_tools', []);

        $ibs_webmcp_gateway_all_tools = Ibs_Webmcp_Gateway_Tools::register();
        $names = array_column($ibs_webmcp_gateway_all_tools, 'name');

        $updated = array_unique(array_merge($existing, $names));

        update_option('ibs_webmcp_gateway_enabled_tools', $updated);
    }

    public function ibs_webmcp_gateway_permission()
    {

        add_filter('woocommerce_rest_check_permissions', function ($permission) {
            if (function_exists('wc_load_cart')) {
                wc_load_cart();
            }
            return $permission;
        }, 10);

    }


}
