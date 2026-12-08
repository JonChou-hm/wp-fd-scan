<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.8
 *
 * @package    IBS_WebMCP_For_WPForms
 * @subpackage IBS_WebMCP_For_WPForms/includes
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
 * @since      1.0.8
 * @package    IBS_WebMCP_For_WPForms
 * @subpackage IBS_WebMCP_For_WPForms/includes
 * @author     ibsofts
 */
class IBS_WebMCP_For_WPForms
{
    /**
     * The loader that's responsible for maintaining and registering all hooks that power
     * the plugin.
     *
     * @since    1.0.8
     * @access   protected
     * @var      Ibs_Webmcp_For_Wpforms_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    /**
     * API instance.
     *
     * @var Ibs_Webmcp_For_Wpforms_API
     */
    private $api;
    private $form_settings;
    private $execute;

    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.8
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.8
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
     * @since    1.0.8
     */
    public function __construct()
    {
        if (defined('IBS_WEBMCP_FOR_WPFORMS_VERSION')) {
            $this->version = IBS_WEBMCP_FOR_WPFORMS_VERSION;
        } else {
            $this->version = '1.0.8';
        }
        $this->plugin_name = 'ibs-webmcp-for-wpforms';

        $this->load_dependencies();
        // Register WPForms tools with IBS WebMCP Gateway.
        add_action(
            'ibs_webmcp_gateway_register_tools',
            array($this, 'register_gateway_tools'),
            20,
            1
        );
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();


    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - Ibs_Webmcp_For_Wpforms_Loader. Orchestrates the hooks of the plugin.
     * - Ibs_Webmcp_For_Wpforms_i18n. Defines internationalization functionality.
     * - Ibs_Webmcp_For_Wpforms_Admin. Defines all hooks for the admin area.
     * - Ibs_Webmcp_For_Wpforms_Public. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks
     * with WordPress.
     *
     * @since    1.0.8
     * @access   private
     */
    private function load_dependencies()
    {

        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-loader.php';
        /**
         * The class responsible for defining internationalization functionality
         * of the plugin.
         */
        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-i18n.php';

        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-ai-form-service.php';

        /**
         * The class responsible for defining all actions that occur in the admin area.
         */
        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'admin/class-ibs-webmcp-for-wpforms-admin.php';

        /**
         * The class responsible for defining all actions that occur in the public-facing
         * side of the site.
         */
        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'public/class-ibs-webmcp-for-wpforms-public.php';

        $this->loader = new Ibs_Webmcp_For_Wpforms_Loader();

        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-api.php';

        $this->api = new Ibs_Webmcp_For_Wpforms_API();

        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'admin/class-ibs-webmcp-for-wpforms-form-settings.php';

        $this->form_settings = new Ibs_Webmcp_For_Wpforms_Form_Settings();

        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-logger.php';

        require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-execute.php';

        $this->execute = new Ibs_Webmcp_For_Wpforms_Execute();

    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * Uses the Ibs_Webmcp_For_Wpforms_i18n class in order to set the domain and to register the hook
     * with WordPress.
     *
     * @since    1.0.8
     * @access   private
     */
    private function set_locale()
    {
        // $plugin_i18n = new Ibs_Webmcp_For_Wpforms_i18n();
        // $this->loader->add_action('plugins_loaded', $plugin_i18n, 'load_plugin_textdomain');
    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.8
     * @access   private
     */
    private function define_admin_hooks()
    {
        $plugin_admin = new Ibs_Webmcp_For_Wpforms_Admin($this->get_plugin_name(), $this->get_version());

        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_styles');
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts');

    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.8
     * @access   private
     */
    private function define_public_hooks()
    {

        $plugin_public = new Ibs_Webmcp_For_Wpforms_Public($this->get_plugin_name(), $this->get_version());

        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');

    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.8
     */
    public function run()
    {
        $this->loader->run();
    }


    /**
     * Register WPForms tools inside IBS WebMCP Gateway.
     *
     * @param object $registry Gateway tool registry instance.
     */
    public function register_gateway_tools($registry)
    {
        if (
            !is_object($registry) ||
            !method_exists($registry, 'register') ||
            !function_exists('wpforms')
        ) {
            return;
        }

        if (!$this->api) {
            return;
        }

        // Retrieve tools generated by the WPForms integration.
        $response = $this->api->get_tools();

        if (
            is_wp_error($response) ||
            !($response instanceof WP_REST_Response)
        ) {
            return;
        }

        $data = $response->get_data();
        $tools = $data['tools'] ?? array();

        if (!is_array($tools)) {
            return;
        }

        foreach ($tools as $tool) {

            $tool_name = sanitize_key($tool['name'] ?? '');
            $description = sanitize_text_field(
                $tool['description'] ?? ''
            );

            if (empty($tool_name) || empty($description)) {
                continue;
            }

            $input_schema = $tool['inputSchema'] ?? array(
                'type' => 'object',
            );

            $registry->register(
                $tool_name,
                array(
                    'description' => $description,
                    // Integration source information.
                    'source_plugin' => 'wpforms',
                    'source_label' => 'WPForms',
                    'public' => true,
                    'capability' => 'manage_options',
                    'inputSchema' => $input_schema,
                    'group' => 'forms',

                    'callback' => function ($params) use ($tool_name) {

                        return $this->execute_gateway_wpforms_tool(
                            $tool_name,
                            $params
                        );

                    },
                )
            );
        }
    }

    /**
     * Execute a WPForms tool through the Gateway registry.
     */
    private function execute_gateway_wpforms_tool($tool_name, $params)
    {
        $request = new WP_REST_Request('POST');

        $request->set_param('tool_name', $tool_name);

        $request->set_header(
            'Content-Type',
            'application/json'
        );

        $request->set_body(wp_json_encode($params));

        $result = $this->api->run_tool($request);

        if (is_wp_error($result)) {
            return array(
                'success' => false,
                'error' => $result->get_error_message(),
                'code' => $result->get_error_code(),
            );
        }

        return $result;
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.8
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since     1.0.8
     * @return    Ibs_Webmcp_For_Wpforms_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader()
    {
        return $this->loader;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.8
     * @return    string    The version number of the plugin.
     */
    public function get_version()
    {
        return $this->version;
    }

}
