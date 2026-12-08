<?php
/**
 * Plugin Name: ZJ Dark Mode Toggle
 * Description: A lightweight dark mode plugin with toggle button and custom color options.
 * Version: 1.0
 * Author: Zaman Javed
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) exit;

// FRONTEND ASSETS
function zjdm_load_assets() {

    wp_enqueue_style(
        'zjdm-style',
        plugin_dir_url(__FILE__) . 'assets/css/style.css',
        array(),
        '1.0'
    );

    wp_enqueue_script(
        'zjdm-script',
        plugin_dir_url(__FILE__) . 'assets/js/script.js',
        array(),
        '1.0',
        true
    );

    wp_localize_script('zjdm-script', 'zjdm_settings', array(
        'enabled'  => esc_attr(get_option('zjdm_enable')),
        'position' => esc_attr(get_option('zjdm_position')),
        'mobile'   => esc_attr(get_option('zjdm_mobile'))
    ));
}
add_action('wp_enqueue_scripts', 'zjdm_load_assets');


// ADMIN COLOR PICKER
function zjdm_admin_assets($hook) {

    if ($hook !== 'toplevel_page_zjdm-settings') return;

    wp_enqueue_style('wp-color-picker');
    wp_enqueue_script('wp-color-picker');
}
add_action('admin_enqueue_scripts', 'zjdm_admin_assets');


// TOGGLE BUTTON
function zjdm_toggle() {

    if (!get_option('zjdm_enable')) return;

    echo '<div id="zjdm-toggle"></div>';
}
add_action('wp_body_open', 'zjdm_toggle');


// DYNAMIC CSS (FIXED ✅)
function zjdm_dynamic_css() {

    if (!get_option('zjdm_enable')) return;

    $bg   = get_option('zjdm_bg_color') ?: '#121212';
    $text = get_option('zjdm_text_color') ?: '#ffffff';

    $custom_css = "
        body.dark-mode {
            background: {$bg} !important;
            color: {$text} !important;
        }

        body.dark-mode * {
            background-color: {$bg} !important;
            color: {$text} !important;
        }

        body.dark-mode a {
            color: #4da6ff !important;
        }
    ";

    wp_add_inline_style('zjdm-style', $custom_css);
}
add_action('wp_enqueue_scripts', 'zjdm_dynamic_css');


// INCLUDE ADMIN
require_once __DIR__ . '/includes/admin-menu.php';
require_once __DIR__ . '/includes/settings.php';