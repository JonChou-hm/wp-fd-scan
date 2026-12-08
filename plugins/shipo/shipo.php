<?php
/**
 * Plugin Name: Shipo
 * Description: Shipo connects your webshop with top couriers instantly, no contract. Ship to address or locker, pay only when parcels are delivered.
 * Version: 1.8.5
 * Author: Shipo
 * Author URI: https://shipo.ro
 * Requires Plugins: woocommerce
 * License: GPL2
 * Text Domain: shipo
 * Domain Path: /languages
 */

// Prevent direct access to this file
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SHIPO_PLUGIN_VERSION', '1.8.5');
define('SHIPO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SHIPO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SHIPO_TEST_MODE', get_option('shipo_test_mode') == 'yes' ? true : false);

// Autoload classes
spl_autoload_register(function ($class_name) {
    // Check if the class starts with 'Shipo_'
    if (strpos($class_name, 'Shipo_') === 0) {
        $class_name = str_replace('_', '-', strtolower($class_name));
        $file = SHIPO_PLUGIN_DIR . 'includes/class-' . $class_name . '.php';
        
        if (file_exists($file)) {
            require_once $file;
        }
    }
});

add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

// Initialize the plugin
function shipo_plugin_init() {
    // Check if WooCommerce is activated
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function() {
            echo '<div class="error"><p>' . esc_html__('Shipo Shipping requires WooCommerce to be installed and active.', 'shipo') . '</p></div>';
        });
        return;
    }
    
    // Initialize the main class
    Shipo_Core::get_instance();
}
add_action('plugins_loaded', 'shipo_plugin_init');

// Function to activate the plugin
function shipo_activate_plugin() {
    // Activation code
    // E.g.: creating tables in the database, setting initial options, etc.
}
register_activation_hook(__FILE__, 'shipo_activate_plugin');

// Function to deactivate the plugin
function shipo_deactivate_plugin() {
    // Deactivation code
}
register_deactivation_hook(__FILE__, 'shipo_deactivate_plugin');

// Add settings link
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'shipo_add_settings_link');
function shipo_add_settings_link($links) {
    $settings_url = admin_url('admin.php?page=wc-settings&tab=shipping&section=shipo');
    $settings_link = '<a href="' . esc_url($settings_url) . '">' . __('Settings', 'shipo') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
