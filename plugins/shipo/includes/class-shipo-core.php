<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Main class that initializes the plugin
 */
class Shipo_Core {
    /**
     * Singleton instance
     *
     * @var Shipo_Core
     */
    private static $instance = null;
    
    /**
     * API handler
     *
     * @var Shipo_API
     */
    private $api;
    
    /**
     * Constructor
     */
    private function __construct() {
        // Initialize plugin components
        $this->init_components();

        // Add shipping method
        add_filter('woocommerce_shipping_methods', array($this, 'add_shipping_method'));
        add_action('woocommerce_shipping_init', array($this, 'load_shipping_class'));

        // Add admin notices
        add_action('admin_notices', array($this, 'show_admin_notices'));
    }
    
    /**
     * Get singleton instance
     *
     * @return Shipo_Core
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Initialize plugin components
     */
    private function init_components() {
        // Initialize API
        // $this->api = new Shipo_API();
        
        // Initialize assets manager (CSS/JS)
        new Shipo_Assets();
        
        // Initialize checkout manager
        new Shipo_Checkout();
        
        // Initialize AJAX manager
        new Shipo_Ajax();

        if (is_admin()) {
            new Shipo_Admin_Order();
        }
    }
    
    /**
     * Kept for backwards compatibility.
     */
    public function disable_checkout_blocks() {
        return;
    }
    
    /**
     * Kept for backwards compatibility.
     */
    public function deactivate_woocommerce_blocks() {
        return;
    }
    
    /**
     * Add custom shipping method
     */
    public function add_shipping_method($methods) {
        $methods['shipo'] = 'Shipo_WC_Shipping';
        return $methods;
    }
    
    /**
     * Load shipping method class
     */
    public function load_shipping_class() {
        if (class_exists('WC_Shipping_Method')) {
            require_once SHIPO_PLUGIN_DIR . 'includes/class-shipo-wc-shipping.php';
        }
    }
    
    /**
     * Get API instance
     */
    public function get_api() {
        return $this->api;
    }


    public function show_admin_notices() {
        if ( $messages = get_transient( 'shipo_admin_notices' ) ) {
            foreach ( $messages as $message ) {
                add_settings_error(
                    $message['setting'],
                    $message['code'],
                    $message['message'],
                    $message['type']
                );
            }
            delete_transient( 'shipo_admin_notices' ); // Clear it
        }
    
        // This will render the messages in the WP admin
        settings_errors( 'shipo_notices' );
    }
}
