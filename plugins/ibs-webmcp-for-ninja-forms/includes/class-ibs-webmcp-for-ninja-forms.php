<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.7
 *
 * @package    IBS_WebMCP_For_Ninja_Forms
 * @subpackage IBS_WebMCP_For_Ninja_Forms/includes
 */

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.7
 * @package    IBS_WebMCP_For_Ninja_Forms
 * @subpackage IBS_WebMCP_For_Ninja_Forms/includes
 * @author     ibsofts
 */
class IBS_WebMCP_For_Ninja_Forms
{
    /**
     * The loader that's responsible for maintaining and registering all hooks that power
     * the plugin.
     *
     * @since    1.0.7
     * @access   protected
     * @var      IBS_Webmcp_For_Ninja_Forms_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    private $api;

    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.7
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.7
     * @access   protected
     * @var      string    $version    The current version of the plugin.
     */
    protected $version;

    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since    1.0.7
     */
    public function __construct()
    {
        if (defined('IBS_WEBMCP_FOR_NINJA_FORMS_VERSION')) {
            $this->version = IBS_WEBMCP_FOR_NINJA_FORMS_VERSION;
        } else {
            $this->version = '1.0.7';
        }
        $this->plugin_name = IBS_WEBMCP_FOR_NINJA_FORMS_SLUG;


        $this->load_dependencies();
        IBS_WebMCP_For_Ninja_Forms_Logger::init();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();

    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - IBS_Webmcp_For_Ninja_Forms_Loader. Orchestrates the hooks of the plugin.
     * - IBS_Webmcp_For_Ninja_Forms_i18n. Defines internationalization functionality.
     * - IBS_Webmcp_For_Ninja_Forms_Admin. Defines all hooks for the admin area.
     * - IBS_Webmcp_For_Ninja_Forms_Public. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks
     * with WordPress.
     *
     * @since    1.0.7
     * @access   private
     */
    private function load_dependencies()
    {

        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-loader.php';
        $this->loader = new IBS_Webmcp_For_Ninja_Forms_Loader();
        /**
         * The class responsible for defining internationalization functionality
         * of the plugin.
         */
        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-i18n.php';

        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-ai-form-service.php';

        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-logger.php';

        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-api.php';

        $this->api = new IBS_Webmcp_For_Ninja_Forms_API();

        $this->loader->add_action('rest_api_init', $this->api, 'register_routes');

        // Register Ninja Forms tools with IBS WebMCP Gateway.
        $this->loader->add_action(
            'ibs_webmcp_gateway_register_tools',
            $this->api,
            'register_gateway_tools',
            20,
            1
        );

        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-execute.php';

        /**
         * The class responsible for defining all actions that occur in the admin area.
         */
        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'admin/class-ibs-webmcp-for-ninja-forms-admin.php';

        /**
         * The class responsible for defining all actions that occur in the public-facing
         * side of the site.
         */
        require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'public/class-ibs-webmcp-for-ninja-forms-public.php';

    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * Uses the IBS_Webmcp_For_Ninja_Forms_i18n class in order to set the domain and to register the hook
     * with WordPress.
     *
     * @since    1.0.7
     * @access   private
     */
    private function set_locale()
    {

        $plugin_i18n = new IBS_Webmcp_For_Ninja_Forms_i18n();

        // $this->loader->add_action('plugins_loaded', $plugin_i18n, 'load_plugin_textdomain');

    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.7
     * @access   private
     */
    private function define_admin_hooks()
    {

        $plugin_admin = new IBS_Webmcp_For_Ninja_Forms_Admin($this->get_plugin_name(), $this->get_version());

        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_styles');
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts');

    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.7
     * @access   private
     */
    private function define_public_hooks()
    {
        $plugin_public = new IBS_Webmcp_For_Ninja_Forms_Public($this->get_plugin_name(), $this->get_version());

        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.7
     */
    public function run()
    {
        $this->loader->run();
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.7
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since     1.0.7
     * @return    IBS_Webmcp_For_Ninja_Forms_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader()
    {
        return $this->loader;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.7
     * @return    string    The version number of the plugin.
     */
    public function get_version()
    {
        return $this->version;
    }

    public static function get_supported_fields()
    {
        return array(
            'firstname',
            'lastname',
            'email',
            'phone',
            'textbox',
            'textarea',
        );
    }

    /**
     * Detect CAPTCHA and anti-spam fields for WebMCP handling.
     *
     * @param string $type  Ninja Forms field type.
     * @param string $key   Ninja Forms field key.
     * @param string $label Ninja Forms field label.
     * @return bool
     */
    public static function is_captcha_or_antispam_field(
        $type,
        $key = '',
        $label = ''
    ) {
        $field_text = strtolower(
            implode(
                ' ',
                array(
                    (string) $type,
                    (string) $key,
                    (string) $label,
                )
            )
        );

        return (bool) preg_match(
            '/captcha|turnstile/i',
            $field_text
        );
    }

}
