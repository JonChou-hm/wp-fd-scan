<?php
/**
 * Plugin Name:  Easy Menu Shortcode (EasyMS)
 * Plugin URI:  https://wordpress.org/plugins/easy-menu-shortcode/
 * Description:  The Easy Menu Shortcode plugin that lets users display menus anywhere using the [easyms id="123"] shortcode, where "123" is the menu ID.
 * Version:  1.1
 * Requires at least:  6.0
 * Requires PHP:  7.4
 * Author:  HariKarishan Jain
 * Author URI:  https://profiles.wordpress.org/harikarishanjain/
 * License:  GPL-2.0-or-later
 * License URI:  http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:  easy-menu-shortcode
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Register the shortcode [easyms id="123"]
function easyms_menu_shortcode_display($atts) {
    $atts = shortcode_atts(
        [
            'id' => '', // Default: no menu ID provided
        ],
        $atts,
        'easyms'
    );

    $menu_id = absint($atts['id']);

    if (!$menu_id) {
        return '<p>Please provide a valid menu ID.</p>';
    }

    // Get the menu by ID
    $menu = wp_get_nav_menu_object($menu_id);

    if (!$menu) {
        return '<p>Menu not found. Please check the menu ID.</p>';
    }

    // Display the menu
    return wp_nav_menu([
        'menu' => $menu_id,
        'container' => 'div',
        'container_class' => 'easymesh-menu-shortcode-container',
        'echo' => false, // Return instead of echoing
    ]);
}

add_shortcode('easyms', 'easyms_menu_shortcode_display');

// Add basic styles for the menu
function easyms_menu_shortcode_enqueue_styles() {
    wp_add_inline_style('menu-shortcode-style', "
        .easyms-shortcode-container {
            margin: 20px 0;
        }
        .easyms-shortcode-container ul {
            list-style: none;
            padding: 0;
        }
        .easyms-shortcode-container li {
            margin: 5px 0;
        }
        .easyms-shortcode-container a {
            text-decoration: none;
            color: #0073aa;
        }
        .easyms-shortcode-container a:hover {
            color: #005a8c;
        }
    ");
}

add_action('wp_enqueue_scripts', 'easyms_menu_shortcode_enqueue_styles');
