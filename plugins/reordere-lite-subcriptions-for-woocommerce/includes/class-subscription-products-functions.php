<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * The core plugin class for Subscription Products.
 * 
 * This class defines internationalization, admin-specific hooks, and
 * public-facing hooks, while maintaining the unique identifier and version.
 * 
 * @link       http://www.techspawn.com
 * @since      1.0.0
 * @package    subscription-products
 * @subpackage subscription-products/includes
 * @author     techspawn1 <contact@techspawn.com>  
 */
class Rorder_Subscription_Products {

    /**
     * Loader for registering all hooks that power the plugin.
     *
     * @since 1.0.0
     * @var Rorder_Subscription_Products_Loader
     */
    protected $loader;

    /**
     * Unique identifier for the plugin.
     *
     * @since 1.0.0
     * @var string $plugin_name
     */
    protected $plugin_name;

    /**
     * Current version of the plugin.
     *
     * @since 1.0.0
     * @var string $version
     */
    protected $version;

    /**
     * Initialize the core functionality of the plugin.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->plugin_name = 'reordere-lite-subcriptions-for-woocommerce';
        $this->version = '1.2.1';

        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->run(); // Ensure run is called after hooks are defined
    }

    /**
     * Load the required dependencies for the plugin.
     *
     * @since 1.0.0
     */
    private function load_dependencies() {
       require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-subscription-products-loader.php';
       require_once plugin_dir_path(dirname(__FILE__)) . 'admin/class-subscription-products-admin.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'admin/partials/class-subscription-products-inventory-fields.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-subscription-order-action-scheduler.php';
        

        // Public files
        require_once plugin_dir_path(dirname(__FILE__)) . 'public/class-subscription-products-public.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'public/partials/class-subscription-products-public-display.php';
        
        //payment files
        require_once plugin_dir_path(dirname(__FILE__)) . 'payments/ts-payment-controller.php';
		require_once plugin_dir_path(dirname(__FILE__)) . 'payments/woopayments/ts-integrate-stripe-payments.php';
		require_once plugin_dir_path(dirname(__FILE__)) . 'payments/woopayments/ts-integrate-paypal-payments.php';

        // Initialize the loader
        $this->loader = new Rorder_Subscription_Products_Loader();
    }

    /**
     * Register all admin-specific hooks for the plugin.
     *
     * @since 1.0.0
     */
    private function define_admin_hooks() {
        $plugin_admin = new Rorder_Products_Admin($this->get_plugin_name(), $this->get_version());
        $this->loader->add_action('admin_menu', $plugin_admin, 'rorder_susbscription_register_menu_pages');
    }

    /**
     * Register all public-facing hooks for the plugin.
     *
     * @since 1.0.0
     */
    private function define_public_hooks() {
        $plugin_public = new Rorder_Subscription_Products_Public($this->get_plugin_name(), $this->get_version());

        // Enqueue styles and scripts on the frontend
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');

        // Add other actions for the public-facing functionality
        $this->loader->add_action('woocommerce_single_product_summary', $plugin_public, 'subscription_products_public_display');

        // $this->loader->add_action('wp_ajax_process_subscription_action', $plugin_public, 'process_subscription_action');
        // $this->loader->add_action('wp_ajax_nopriv_process_subscription_action', $plugin_public, 'process_subscription_action');
    }

    /**
     * Run the loader to execute all registered hooks.
     *
     * @since 1.0.0
     */
    public function run() {
        $this->loader->run();
    }

    /**
     * Get the plugin name.
     *
     * @since 1.0.0
     * @return string Plugin name.
     */
    public function get_plugin_name() {
        return $this->plugin_name;
    }

    /**
     * Get the loader instance.
     *
     * @since 1.0.0
     * @return Subscription_Products_Loader The loader instance.
     */
    public function get_loader() {
        return $this->loader;
    }

    /**
     * Get the current version of the plugin.
     *
     * @since 1.0.0
     * @return string Plugin version.
     */
    public function get_version() {
        return $this->version;
    }
}

// Initialize the core plugin class
$init_subscription_products = new Rorder_Subscription_Products();
