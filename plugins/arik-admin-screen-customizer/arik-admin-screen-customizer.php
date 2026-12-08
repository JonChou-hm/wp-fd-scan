<?php
/**
 * Plugin Name:       Arik Admin Screen Customizer
 * Plugin URI:        https://wordpress.org/plugins/arik-admin-screen-customizer/
 * Description:       Customize the WordPress admin area, admin bar, dashboard, login screen, maintenance mode, and more.
 * Version:           2.0.2
 * Author:            wcblogs87
 * Author URI:        https://profiles.wordpress.org/wcblogs87/
 * Text Domain:       arik-admin-screen-customizer
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.1
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 *
 * @package Arik_Admin_Screen_Customizer
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
if ( ! defined( 'ARIKASC_VERSION' ) ) {
	define( 'ARIKASC_VERSION', '2.0.2' );
}
if ( ! defined( 'ARIKASC_PREFIX' ) ) {
	define( 'ARIKASC_PREFIX', 'arikasc' );
}
if ( ! defined( 'ARIKASC_OPTION_NAME' ) ) {
	define( 'ARIKASC_OPTION_NAME', 'arikasc_options' );
}
if ( ! defined( 'ARIKASC_PLUGIN_FILE' ) ) {
	define( 'ARIKASC_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'ARIKASC_PLUGIN_PATH' ) ) {
	define( 'ARIKASC_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'ARIKASC_PLUGIN_URL' ) ) {
	define( 'ARIKASC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'ARIKASC_PLUGIN_BASENAME' ) ) {
	define( 'ARIKASC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'ARIKASC_MIN_WP_VERSION' ) ) {
	define( 'ARIKASC_MIN_WP_VERSION', '5.8' );
}
if ( ! defined( 'ARIKASC_MIN_WC_VERSION' ) ) {
	define( 'ARIKASC_MIN_WC_VERSION', '7.0' );
}

/**
 * The code that runs during plugin activation.
 *
 * This action is documented in includes/class-arikasc-activator.php
 *
 * @since 2.0.0
 */
function arikasc_activate_plugin() {
	require_once ARIKASC_PLUGIN_PATH . 'includes/class-arikasc-fields.php';
	require_once ARIKASC_PLUGIN_PATH . 'includes/class-arikasc-activator.php';
	ArikASC_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 *
 * This action is documented in includes/class-arikasc-deactivator.php
 *
 * @since 2.0.0
 */
function arikasc_deactivate_plugin() {
	require_once ARIKASC_PLUGIN_PATH . 'includes/class-arikasc-deactivator.php';
	ArikASC_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'arikasc_activate_plugin' );
register_deactivation_hook( __FILE__, 'arikasc_deactivate_plugin' );

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    2.0.0
 */
require ARIKASC_PLUGIN_PATH . 'includes/loader.php';
