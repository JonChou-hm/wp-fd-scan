<?php
/**
 * Plugin Name:       Ultimate Chat
 * Plugin URI:        https://docs.maghzewp.com/ultimate-wordpress-chat
 * Description:       WP Chat and Support Plugin to Create a Great Chat and Support and Sales System.
 * Version:           1.0
 * Author:            Milad Ranjbari
 * Author URI:        https://maghzewp.com
 * Text Domain:       ultimate-chat
 * Domain Path:       /languages
 * License:           GPLv3 or later
*  License URI:       https://www.gnu.org/licenses/gpl-3.0.en.html
 */
if (!defined('ABSPATH')) {
    exit;
}
define('UWACMZ_URL', plugin_dir_url(__FILE__));
define('UWACMZ_PATH', plugin_dir_path(__FILE__));

function uwacmz_load_admin_style() {
    wp_register_style('uwacmz-style', UWACMZ_URL . 'admin/css/admin-style.css', array(), '1.0');
    wp_enqueue_style('uwacmz-style');

    wp_register_script('uwac-tab', UWACMZ_URL . 'admin/js/tab.js', array('jquery'), '1.0', true);
    wp_enqueue_script('uwac-tab');
    
    wp_enqueue_script('jquery');
    wp_enqueue_media();
    
}
add_action('admin_enqueue_scripts', 'uwacmz_load_admin_style');

function uwacmz_load_front_style() {
    $style_handle = is_rtl() ? 'uwacmz-rtl-public-style' : 'uwacmz-ltr-public-style';
    $style_file = is_rtl() ? 'rtl-public.css' : 'ltr-public.css';

    wp_register_style($style_handle, UWACMZ_URL . 'assets/css/' . $style_file, array(), '1.0');
    wp_enqueue_style($style_handle);

    wp_register_script('uwac-widget', UWACMZ_URL . 'assets/js/widget.js', array('jquery'), '1.0', true);
    wp_enqueue_script('uwac-widget');
}
add_action('wp_enqueue_scripts', 'uwacmz_load_front_style');

function uwacmz_activate_plugin() {
    require_once UWACMZ_PATH . 'inc/uwacmz-activator.php';
}
register_activation_hook(__FILE__, 'uwacmz_activate_plugin');

require_once UWACMZ_PATH . 'inc/functions.php';

function uwacmz_lang() {
    load_plugin_textdomain('ultimate-chat', false, basename(dirname(__FILE__)) . '/languages/');
}
add_action('plugins_loaded', 'uwacmz_lang');