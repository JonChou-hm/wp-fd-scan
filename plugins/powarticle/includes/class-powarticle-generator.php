<?php
/**
 * Core plugin class
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Generator {
    
    /**
     * Plugin version
     */
    protected $version;
    
    /**
     * Plugin loader
     */
    protected $loader;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->version = POWARTICLE_VERSION;
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }
    
    /**
     * Load required dependencies
     */
    private function load_dependencies() {
        // Load admin class
        require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-plans.php';
        require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-backend.php';
        require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-admin.php';
        
        // Load API handlers
        require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-providers.php';
        require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-claude.php';
        require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-google.php';
        
        // Load AJAX handlers
        require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-ajax.php';
    }
    
    
    /**
     * Register admin hooks
     */
    private function define_admin_hooks() {
        $admin = new PowArticle_Admin();
        
        // Admin menu
        add_action('admin_menu', array($admin, 'add_admin_menu'));
        
        // Admin scripts and styles
        add_action('admin_enqueue_scripts', array($admin, 'enqueue_admin_assets'));
        
        // AJAX handlers
        $ajax = new PowArticle_Ajax();
        
        // Claude API AJAX endpoints
        add_action('wp_ajax_powarticle_generate_ideas', array($ajax, 'generate_ideas'));
        add_action('wp_ajax_powarticle_generate_article', array($ajax, 'generate_article'));
        add_action('wp_ajax_powarticle_check_seo', array($ajax, 'check_seo'));
        
        // Google API AJAX endpoints
        add_action('wp_ajax_powarticle_google_auth', array($ajax, 'google_auth'));
        add_action('wp_ajax_powarticle_google_callback', array($ajax, 'google_callback'));
        add_action('wp_ajax_powarticle_fetch_gsc_data', array($ajax, 'fetch_gsc_data'));
        add_action('wp_ajax_powarticle_get_properties', array($ajax, 'get_properties'));
        add_action('wp_ajax_powarticle_google_disconnect', array($ajax, 'google_disconnect'));
        
        // Settings AJAX endpoints
        add_action('wp_ajax_powarticle_save_settings', array($ajax, 'save_settings'));
        add_action('wp_ajax_powarticle_test_claude_api', array($ajax, 'test_claude_api'));
        
        // Publishing AJAX endpoint
        add_action('wp_ajax_powarticle_publish_article', array($ajax, 'publish_article'));
    }
    
    /**
     * Register public hooks (if needed for frontend)
     */
    private function define_public_hooks() {
        // Add any public-facing functionality here if needed
        // For now, this plugin works entirely in admin
    }
    
    /**
     * Run the plugin
     */
    public function run() {
        // Plugin is initialized and ready
    }
    
    /**
     * Get plugin version
     */
    public function get_version() {
        return $this->version;
    }
}