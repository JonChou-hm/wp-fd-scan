<?php
/**
 * Plugin Name: SVG Plus
 * Plugin URI: https://wordpress.org/plugins/svgplus/
 * Description: Enhanced SVG upload and management for WordPress with sanitization, resizing, and Gutenberg block support.
 * Version: 1.2.2
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Rizone
 * Author URI: https://rizonetech.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: svgplus
 * Domain Path: /languages
 */

// If this file is called directly, abort
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SVGPLUS_VERSION', '1.2.2');
define('SVGPLUS_FILE', __FILE__);
define('SVGPLUS_PATH', plugin_dir_path(__FILE__));
define('SVGPLUS_URL', plugin_dir_url(__FILE__));

// Load required files
require_once plugin_dir_path(__FILE__) . 'includes/class-svgplus-logger.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-svgplus-security.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-svgplus-sanitizer.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-svgplus-upload.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-svgplus-settings.php';

// Initialize plugin
add_action('plugins_loaded', 'svgplus_init');

function svgplus_init() {
    // Initialize components
    SVGPlus_Security::init();
    SVGPlus_Upload::init();
    SVGPlus_Settings::init();

    // Load translations
    load_plugin_textdomain('svgplus', false, dirname(plugin_basename(__FILE__)) . '/languages');
}

// Register block scripts and styles
function svgplus_register_block_assets() {
    $asset_file = include(SVGPLUS_PATH . 'blocks/svg-block/build/index.asset.php');
    
    wp_register_script(
        'svgplus-block-editor',
        SVGPLUS_URL . 'blocks/svg-block/build/index.js',
        $asset_file['dependencies'],
        $asset_file['version']
    );

    wp_register_style(
        'svgplus-block-style',
        SVGPLUS_URL . 'blocks/svg-block/build/style-style.css',
        array(),
        $asset_file['version']
    );
}
add_action('init', 'svgplus_register_block_assets');

// Register activation hook
register_activation_hook(__FILE__, 'svgplus_activate');

function svgplus_activate() {
    // Add default options
    $default_settings = array(
        'enable_svg_support' => 1,
        'sanitize_uploads' => 1,
        'preserve_aspect_ratio' => 1
    );
    
    if (!get_option('svgplus_settings')) {
        add_option('svgplus_settings', $default_settings);
    }
    
    // Clear rewrite rules
    flush_rewrite_rules();
}

// Register deactivation hook
register_deactivation_hook(__FILE__, 'svgplus_deactivate');

function svgplus_deactivate() {
    // Clear rewrite rules
    flush_rewrite_rules();
}

// Add settings link to plugins page
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'svgplus_add_plugin_links');

function svgplus_add_plugin_links($links) {
    $settings_link = '<a href="' . admin_url('options-general.php?page=svgplus-settings') . '">' . __('Settings', 'svgplus') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}