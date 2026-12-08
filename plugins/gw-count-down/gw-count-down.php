<?php
/**
 * Plugin Name:       GW Count Down
 * Plugin URI:        https://www.plugins.se
 * Description:       Simple live countdown timer using WordPress time. Customizable with a shortcode and admin settings.
 * Version: 1.1.1
 * Author:            greenwebsite
 * Author URI:        https://www.greenwebsite.net
 * Requires at least: 5.9
 * Tested up to:      6.8
 * Requires PHP:      7.4
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 */

defined('ABSPATH') || exit;

// Plugin constants
const GWCOUNTDOWN_VERSION = '1.1.1';
define('GWCOUNTDOWN_DIR', plugin_dir_path(__FILE__));
define('GWCOUNTDOWN_URL', plugin_dir_url(__FILE__));

// Set default options on activation
function gwcountdown_activate() {
    if (false === get_option('gwcountdown_style_settings')) {
        add_option('gwcountdown_style_settings', gwcountdown_get_default_style_settings());
    }
}
register_activation_hook(__FILE__, 'gwcountdown_activate');

// Remove saved settings on uninstall
function gwcountdown_uninstall() {
    delete_option('gwcountdown_style_settings');
}
register_uninstall_hook(__FILE__, 'gwcountdown_uninstall');

// Register JS
function gwcountdown_register_scripts() {
    wp_register_script(
        'gwcountdown-script',
        GWCOUNTDOWN_URL . 'includes/js/gwcountdown-script.js',
        [],
        filemtime(GWCOUNTDOWN_DIR . 'includes/js/gwcountdown-script.js'),
        true
    );

    wp_register_style(
        'gwcountdown-style',
        GWCOUNTDOWN_URL . 'includes/css/gwcountdown-style.css',
        [],
        filemtime(GWCOUNTDOWN_DIR . 'includes/css/gwcountdown-style.css')
    );
}
add_action('wp_enqueue_scripts', 'gwcountdown_register_scripts');

// Add settings link on Plugins page
function gwcountdown_settings_link($links) {
    $url = admin_url('tools.php?page=gw-count-down-settings');
    $settings_link = '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'gw-count-down') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'gwcountdown_settings_link');

// Include plugin files
require_once GWCOUNTDOWN_DIR . 'includes/gwcountdown-functions.php';
require_once GWCOUNTDOWN_DIR . 'admin/gwcountdown-admin.php';

// Register shortcode
add_shortcode('gwcountdown', 'gwcountdown_shortcode');

// Normalize smart quotes in shortcode
function gwcountdown_pre_do_shortcode_tag($return, $tag, $attr, $m) {
    if ($tag !== 'gwcountdown') {
        return $return;
    }

    $attr_string = $m[3];
    $attr_string = str_replace([ '“', '”', '‘', '’' ], '"', $attr_string);
    $parsed = shortcode_parse_atts($attr_string);
    if (is_array($parsed)) {
        $attr = array_merge($attr, $parsed);
    }
    return gwcountdown_shortcode($attr);
}
add_filter('pre_do_shortcode_tag', 'gwcountdown_pre_do_shortcode_tag', 10, 4);

// Admin-only hooks
if (is_admin()) {
    add_action('admin_menu', 'gwcountdown_settings_menu');
    add_action('admin_init', 'gwcountdown_admin_init');
}
// No closing PHP tag
