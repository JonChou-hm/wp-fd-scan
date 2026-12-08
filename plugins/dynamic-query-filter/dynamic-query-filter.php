<?php
/*
Plugin Name: Dynamic Query Filter
Author: Adlwebsolutions
Author URI: https://adlwebsolutions.com
Description: A plugin to pull related posts and products using dynamic queries in Elementor.
Version: 1.0.1
Tested up to: 6.6
Text Domain: dynamic-query-filter
License:  GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// Prevent direct access to this file
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Include the AJAX handler file.
 * This file will handle AJAX requests for this plugin.
 */
require_once plugin_dir_path(__FILE__) . 'ajax-handler.php';

/**
 * Register and load the custom widget for Elementor.
 */
function wpdqf_register_my_custom_widget() {
    // Include the widget file that contains the custom widget class
    require_once plugin_dir_path(__FILE__) . 'widget.php';
    
    // Register the widget with Elementor's widget manager
    \Elementor\Plugin::$instance->widgets_manager->register(new WPDQF_My_Custom_Widget());
}

// Hook into Elementor's widget registration action
add_action('elementor/widgets/widgets_registered', 'wpdqf_register_my_custom_widget');

/**
 * Enqueue scripts and styles for the Elementor editor.
 */
function wpdqf_enqueue_my_custom_widget_script() {
    // Enqueue the JavaScript file for your widget with dynamic versioning
    wp_register_script(
        'my-custom-widget-script', // Unique handle for the script
        plugins_url('/js/script.js', __FILE__), // Path to the JS file
        ['jquery'], // Dependencies
        filemtime(plugin_dir_path(__FILE__) . '/js/script.js'), // Dynamic version based on file modification time
        true // Load in the footer
    );
    wp_enqueue_script('my-custom-widget-script');

    // Enqueue the CSS file for your widget with dynamic versioning
    wp_register_style(
        'my-custom-widget-style', // Unique handle for the style
        plugins_url('/assets/css/style.css', __FILE__), // Path to the CSS file
        array(), // No dependencies
        filemtime(plugin_dir_path(__FILE__) . '/assets/css/style.css') // Dynamic version based on file modification time
    );
    wp_enqueue_style('my-custom-widget-style');

    // Enqueue Font Awesome CSS file (local) with version
    wp_register_style(
        'fontawesome-style', // Unique handle for Font Awesome
        plugins_url('/assets/font-awesome/all.min.css', __FILE__), // Path to Font Awesome file in the plugin
        array(), // No dependencies
        '6.0.0-beta3' // Font Awesome version
    );
    wp_enqueue_style('fontawesome-style');

    // Enqueue Font Awesome font style
    wp_register_style(
        'fontawesome-style-font', // Unique handle for Font Awesome font
        plugins_url('/assets/font-awesome/fontawesome.css', __FILE__), // Path to Font Awesome font CSS file
        array(), // No dependencies
        '6.0.0-beta3' // Font Awesome version
    );
    wp_enqueue_style('fontawesome-style-font');
}

// Hook into Elementor's editor scripts enqueue action
add_action('elementor/editor/after_enqueue_scripts', 'wpdqf_enqueue_my_custom_widget_script');
