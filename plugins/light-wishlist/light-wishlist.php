<?php

/*
 * Plugin Name: Light Wishlist
 * Description: Add wishlist functionality to your WordPress site.
 * Version: 1.0.2
 * Author: codebyza
 * Text Domain: light-wishlist
 * Domain Path: /languages
 * Requires Plugins:  woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once 'includes/class-wishlist-settings.php';
require_once 'includes/php/light-wishlist-functions.php';
include 'oxygen/oxygen-elements.php';
include 'elementor/elementor-widget.php';
include 'bricks/briks-element.php';

define('LIGHT_WISHLIST_VERSION', '1.0.2');

// Init wishlist settings
$wishlist_settings = new Wishlist_Settings();
$wishlist_settings->wishlist_load_hooks();

// Load plugin translations
add_action('plugins_loaded', 'light_wishlist_load_textdomain');
function light_wishlist_load_textdomain() {
    load_plugin_textdomain('light-wishlist', false, dirname(plugin_basename(__FILE__)) . '/languages/');
}

// Handle AJAX
add_action('wp_ajax_wishlist_add_item', 'wishlist_add_item');

// Frontend scripts
function wishlist_enqueue_scripts() {
    if (is_user_logged_in()) {
        wp_enqueue_script(
            'wishlist-js',
            plugin_dir_url(__FILE__) . '/includes/js/wishlist.js',
            array(),
            LIGHT_WISHLIST_VERSION,
            true
        );

        wp_localize_script('wishlist-js', 'wishlistAjax', array(
            'ajax_url' => admin_url('admin-ajax.php')
        ));
    }
}
add_action('wp_enqueue_scripts', 'wishlist_enqueue_scripts');

// Shortcode
add_shortcode('light-wishlist-add-item', 'wishlist_add_item_button');

// Database table creation
register_activation_hook(__FILE__, 'wishlist_create_table');

// Rewrite endpoint
add_action('init', function() {
    add_rewrite_endpoint('wishlist', EP_ROOT | EP_PAGES);
});

// Add "My Wishlist" to WooCommerce menu
add_filter('woocommerce_account_menu_items', function($items) {
    $new = array();

    foreach ($items as $key => $item) {
        if ($key === 'customer-logout') {
            $new['wishlist'] = __('My Wishlist', 'light-wishlist');
        }
        $new[$key] = $item;
    }

    return $new;
});

// Wishlist user table shortcode
add_shortcode('wishlist-user-table', 'wishlist_user_table');

// WooCommerce endpoint content
add_action('woocommerce_account_wishlist_endpoint', function() {
    echo '<h3>' . esc_html__('My Wishlist', 'light-wishlist') . '</h3>';
    echo '<p>' . esc_html__('Here you can see your saved products.', 'light-wishlist') . '</p>';
    echo wp_kses_post( wishlist_user_table() );
});

// Dynamic styles
add_action('wp_enqueue_scripts', 'wishlist_enqueue_dynamic_styles');

// Font Awesome
add_action('wp_enqueue_scripts', function() {
    wp_enqueue_style(
        'font-awesome',
        plugin_dir_url(__FILE__) . 'assets/css/all.min.css',
        array(),
        '6.5.0'
    );
});
add_action('admin_enqueue_scripts', function() {
    wp_enqueue_style(
        'font-awesome',
        plugin_dir_url(__FILE__) . 'assets/css/all.min.css',
        array(),
        '6.5.0'
    );
});

// Wishlist button styles
add_action('wp_enqueue_scripts', function() {
    wp_enqueue_style(
        'add-wishlist-button',
        plugin_dir_url(__FILE__) . '/includes/css/add-wishlist-button.css',
        array(),
        LIGHT_WISHLIST_VERSION
    );
});
add_action('admin_enqueue_scripts', function() {
    wp_enqueue_style(
        'add-wishlist-button',
        plugin_dir_url(__FILE__) . '/includes/css/add-wishlist-button.css',
        array(),
        LIGHT_WISHLIST_VERSION
    );
});

// Wishlist table styles
add_action('wp_enqueue_scripts', function() {
    wp_enqueue_style(
        'wishlist-table',
        plugin_dir_url(__FILE__) . '/includes/css/wishlist-table.css',
        array(),
        LIGHT_WISHLIST_VERSION
    );
});

// Settings
$options = get_option('wishlist_settings');

/*
 * Wishlist auto-insert settings
 */
$wishlist_auto_insert_on_woocommerce_template = isset($options['wishlist_auto_insert_on_woocommerce_template']) ? $options['wishlist_auto_insert_on_woocommerce_template'] : false;
if ($wishlist_auto_insert_on_woocommerce_template) {
    $wishlist_icon_position = isset($options['wishlist_icon_position']) ? $options['wishlist_icon_position'] : 'end_of_loop';

    if ($wishlist_icon_position === 'on_image') {
        add_action('woocommerce_before_shop_loop_item_title', 'wishlist_add_item_button_autoinject_custom_position', 10);
    } elseif ($wishlist_icon_position === 'before_price') {
        add_action('woocommerce_after_shop_loop_item_title', 'wishlist_add_item_button_after_price', 15);
    } else {
        add_action('woocommerce_after_shop_loop_item', 'wishlist_add_item_button_autoinject', 5);
    }

    add_action('woocommerce_after_add_to_cart_button', 'wishlist_add_item_button_autoinject', 5);
}

/*
 * Builder settings
 */
$wishlist_oxygen_builder_element = isset($options['wishlist_enable_oxygen']) ? $options['wishlist_enable_oxygen'] : false;
$wishlist_elementor_builder_element = isset($options['wishlist_enable_elementor']) ? $options['wishlist_enable_elementor'] : false;
$wishlist_bricks_builder_element = isset($options['wishlist_enable_bricks']) ? $options['wishlist_enable_bricks'] : false;

// Oxygen elements
if ($wishlist_oxygen_builder_element) {
    add_action('plugins_loaded', 'oxygen_elements_init');
}

// Elementor widget
if ($wishlist_elementor_builder_element) {
    add_action('elementor/widgets/register', 'elementor_widget_init');
}