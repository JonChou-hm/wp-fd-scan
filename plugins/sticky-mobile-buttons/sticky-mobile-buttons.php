<?php
/**
 * Plugin Name: Sticky Mobile Buttons
 * Plugin URI: https://webnbpro.com/sticky-mobile-buttons
 * Description: Adds customizable sticky buttons at the bottom of the screen on mobile devices for quick contact and cart access.
 * Version: 4.0.6
 * Author: Webnbpro
 * Author URI: https://webnbpro.com
 * Text Domain: sticky-mobile-buttons
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Tested up to: 7.0
 * Requires PHP: 7.0
 */

// We prohibit direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

// Manual loading of classes instead of autoloading
require_once plugin_dir_path(__FILE__) . 'includes/class-stmbu-admin.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-stmbu-frontend.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-stmbu-ajax.php';

// Initializing the plugin
class StickyMobileButtons {
    
    private static $instance = null;
    private $admin;
    private $frontend;
    private $ajax;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('plugins_loaded', array($this, 'init'));
    }
    
    public function init() {
        // WordPress automatically downloads translations for plugins from the official repository
        // There is no need to call load_plugin_textdomain() for plugins on WordPress.org
        
        // Initializing Components
        $this->ajax = new STMBU_Ajax();
        $this->admin = new STMBU_Admin();
        $this->frontend = new STMBU_Frontend();
        
        // Initializing Components
        $this->ajax->init();
        $this->admin->init();
        $this->frontend->init();
    }
    
    public function get_options() {
        return $this->admin->get_options();
    }
}

// Launching the plugin
StickyMobileButtons::get_instance();