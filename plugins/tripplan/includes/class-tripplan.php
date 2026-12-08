<?php
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * @since      1.0.0
 * @package    TripPlan
 */

class TripPlan {

    /**
     * The loader that's responsible for maintaining and registering all hooks that power
     * the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      TripPlan_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.0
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
     * @since    1.0.0
     */
    public function __construct() {
        $this->plugin_name = 'tripplan';
        $this->version = TRIPPLAN_VERSION;

        $this->load_dependencies();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - TripPlan_Loader. Orchestrates the hooks of the plugin.
     * - TripPlan_i18n. Defines internationalization functionality.
     * - TripPlan_Admin. Defines all hooks for the admin area.
     * - TripPlan_Public. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks
     * with WordPress.
     *
     * @since    1.0.0
     * @access   private
     */
    private function load_dependencies() {
        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        require_once TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan-loader.php';

        /**
         * The class responsible for defining internationalization functionality
         * of the plugin.
         */
        require_once TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan-i18n.php';

        /**
         * The class responsible for defining all actions that occur in the admin area.
         */
        require_once TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan-admin.php';

        /**
         * The class responsible for defining all actions that occur in the public-facing
         * side of the site.
         */
        require_once TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan-public.php';

        /**
         * The class responsible for defining calculator functionality
         */
        require_once TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan-calculator.php';

        $this->loader = new TripPlan_Loader();
    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * Uses the TripPlan_i18n class in order to set the domain and to register the hook
     * with WordPress.
     *
     * @since    1.0.0
     * @access   private
     */
    private function set_locale() {
        $plugin_i18n = new TripPlan_i18n();
        $plugin_i18n->set_domain($this->get_plugin_name());

        $this->loader->add_action('plugins_loaded', $plugin_i18n, 'load_plugin_textdomain');
    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_admin_hooks() {
        $plugin_admin = new TripPlan_Admin($this->get_plugin_name(), $this->get_version());

        // Add admin styles and scripts
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_styles');
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts');

        // Add admin menu items
        $this->loader->add_action('admin_menu', $plugin_admin, 'add_admin_menu');

        // Register settings
        $this->loader->add_action('admin_init', $plugin_admin, 'register_settings');

        // Add Gutenberg block
        $this->loader->add_action('init', $plugin_admin, 'register_block');
    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_public_hooks() {
        $plugin_public = new TripPlan_Public($this->get_plugin_name(), $this->get_version());

        // Add public styles and scripts
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');

        // Register shortcodes
        $this->loader->add_action('init', $plugin_public, 'register_shortcodes');
    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.0
     */
    public function run() {
        $this->loader->run();
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.0
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name() {
        return $this->plugin_name;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since     1.0.0
     * @return    TripPlan_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader() {
        return $this->loader;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.0
     * @return    string    The version number of the plugin.
     */
    public function get_version() {
        return $this->version;
    }

    public function render_block($attributes) {
        $plugin_public = new TripPlan_Public($this->plugin_name, $this->version);
        
        $shortcode_atts = array();
        
        if (!empty($attributes['type'])) {
            $shortcode_atts['type'] = $attributes['type'];
        }
        
        if (!empty($attributes['fieldA'])) {
            $shortcode_atts['fieldA'] = $attributes['fieldA'];
        }
        
        if (!empty($attributes['fieldB'])) {
            $shortcode_atts['fieldB'] = $attributes['fieldB'];
        }
        
        if (!empty($attributes['fieldC'])) {
            $shortcode_atts['fieldC'] = $attributes['fieldC'];
        }

        return $plugin_public->tripplan_calculator_shortcode($shortcode_atts);
    }
}
