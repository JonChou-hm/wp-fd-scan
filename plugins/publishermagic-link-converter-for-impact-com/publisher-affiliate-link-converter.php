<?php
/**
 * Plugin Name: PublisherMagic Link Converter for Impact.com
 * Plugin URI: https://amrabdelkarem.com?ref=publishermagic-link-converter-for-impact-com
 * Description: Convert regular URLs into affiliate tracking links with single-link and bulk conversion tools for publishers.
 * Version: 1.0.1
 * Tested up to: 7.0
 * Author: Amr AbdElkarem
 * Author URI: https://amrabdelkarem.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: publishermagic-link-converter-for-impact-com
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('PBMC_VERSION', '1.0.1');
define('PBMC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PBMC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PBMC_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class.
 */
class PBMC_Publisher_Affiliate_Link_Converter {
    
    /**
     * Single instance of the class
     */
    private static $instance = null;
    
    /**
     * Get single instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }
    
    /**
     * Include required files
     */
    private function includes() {
        require_once PBMC_PLUGIN_DIR . 'includes/class-iat-api.php';
        require_once PBMC_PLUGIN_DIR . 'includes/class-iat-admin.php';
        require_once PBMC_PLUGIN_DIR . 'includes/class-iat-ajax.php';
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook) {
        // Only load on our plugin pages
        if (strpos($hook, 'publisher-affiliate') === false) {
            return;
        }
        
        wp_enqueue_style(
            'pbmc-admin-style',
            PBMC_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            PBMC_VERSION
        );
        
        wp_enqueue_script(
            'pbmc-admin-script',
            PBMC_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            PBMC_VERSION,
            true
        );
        
        wp_localize_script('pbmc-admin-script', 'pbmcAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('pbmc_nonce')
        ));
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Set default options
        if (!get_option('pbmc_settings')) {
            add_option('pbmc_settings', array(
                'account_sid' => '',
                'auth_token' => '',
                'default_program_id' => '',
                'default_media_partner_id' => ''
            ));
        }
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Cleanup if needed
    }
}

/**
 * Initialize the plugin
 */
function pbmc_plugin_init() {
    return PBMC_Publisher_Affiliate_Link_Converter::get_instance();
}

// Start the plugin
pbmc_plugin_init();

