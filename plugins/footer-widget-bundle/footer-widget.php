<?php
/**
 * Plugin Name: Footer Widget Bundle
 * Plugin URI: https://wordpress.org/plugins/footer-widget-bundle
 * Description: Great solutions for footer widgets. Install Footer Widget Bundle to get About Us, Recent Posts, Latest Posts, Contact Address, Opening Hours, and more.
 * Version: 1.1.0
 * Author: Kamrul Hasan
 * Author URI: https://thezoomit.com
 * License: GPLv2 or later
 * Text Domain: footer-widget-bundle
 *
 * @package Footer_Widget_Bundle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version.
 */
define( 'FWB_VERSION', '1.1.0' );

/**
 * Plugin path.
 */
define( 'FWB_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Plugin URL.
 */
define( 'FWB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Include required files.
 */
require_once FWB_PLUGIN_PATH . 'inc/admin/activation.php';
require_once FWB_PLUGIN_PATH . 'inc/admin/widget-register.php';
require_once FWB_PLUGIN_PATH . 'inc/fwb-company-profile.php';
require_once FWB_PLUGIN_PATH . 'inc/fwb-contact-address.php';
require_once FWB_PLUGIN_PATH . 'inc/fwb-latest-post.php';
require_once FWB_PLUGIN_PATH . 'inc/fwb-opening-hour.php';
require_once FWB_PLUGIN_PATH . 'inc/fwb-recent-post.php';

/**
 * Enqueue admin scripts.
 *
 * @return void
 */
function fwb_admin_enqueue_scripts( $hook ) {

	wp_enqueue_media();

	wp_enqueue_script(
		'fwb-admin-footer-widget',
		FWB_PLUGIN_URL . 'assets/js/admin-footer-widget.js',
		array( 'jquery' ),
		'1.1.0',
		true
	);
}

/**
 * Enqueue frontend assets.
 *
 * @return void
 */
function fwb_frontend_enqueue_assets() {

	wp_enqueue_style(
		'fwb-font-awesome',
		FWB_PLUGIN_URL . 'assets/css/font-awesome.min.css',
		array(),
		FWB_VERSION
	);

	wp_enqueue_style(
		'fwb-footer-css',
		FWB_PLUGIN_URL . 'assets/css/footer.css',
		array(),
		FWB_VERSION
	);
}

/**
 * Hooks.
 */
register_activation_hook( __FILE__, 'fwb_footer_widget_bundle_activation' );

add_action( 'widgets_init', 'fwb_footer_widget_sidebar' );
add_action( 'admin_enqueue_scripts', 'fwb_admin_enqueue_scripts' );
add_action( 'wp_enqueue_scripts', 'fwb_frontend_enqueue_assets' );