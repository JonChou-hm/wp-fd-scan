<?php
/**
* Plugin Name: ClickScroll Content Loader
* Plugin URI: https://wordpress.org/plugins/clickscroll-content-loader/
* Description: ClickScroll Content Loader lets you load posts using a button click or infinite scroll.
* Version: 1.2
* Requires at least: 6.3
* Tested up to: 6.9
* Author: Galaxy Weblinks
* Author URI: https://www.galaxyweblinks.com/
* License: GPL2
* Text Domain: clickscroll-content-loader
*/

if (!defined('ABSPATH')) {
    exit;
}

/* Define variable for get plugin URL */
if (!defined('CSCL')) {
    define('CSCL', plugin_dir_url(__FILE__));
}

// Block activation if Pro is active
add_action('activate_clickscroll-content-loader/clickscroll-content-loader.php', function () {

    // Check if Pro plugin is active
    if ( is_plugin_active('clickscroll-content-loader-pro/clickscroll-content-loader-pro.php') ) {

        deactivate_plugins(plugin_basename(__FILE__));

        wp_die(
            esc_html__('ClickScroll Content Loader cannot be activated while the ClickScroll Content Loader Pro version is active. Please deactivate the ClickScroll Content Loader Pro version first.', 'clickscroll-content-loader'),
            esc_html__('Plugin Activation Error', 'clickscroll-content-loader'),
            ['back_link' => true]
        );
    }
}, 1);

require_once plugin_dir_path(__FILE__) . 'includes/cscl-enqueue-scripts.php';
require_once plugin_dir_path(__FILE__) . 'includes/cscl-settings-page.php';
require_once plugin_dir_path(__FILE__) . 'includes/cscl-shortcode.php';
require_once plugin_dir_path(__FILE__) . 'includes/cscl-ajax.php';
