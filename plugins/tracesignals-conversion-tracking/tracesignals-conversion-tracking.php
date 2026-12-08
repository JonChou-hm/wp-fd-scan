<?php
/**
 * Plugin Name:       TraceSignals Conversion Tracking
 * Plugin URI:        https://wordpress.org/plugins/tracesignals-conversion-tracking/
 * Description:       Precision conversion tracking for online stores. Supports analytics, ads remarketing, and social measurement pixels with full eCommerce event tracking.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TraceSignals
 * Author URI:        https://profiles.wordpress.org/tracesignals
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tracesignals-conversion-tracking
 * Domain Path:       /languages
 *
 * @package           TraceSignals
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'TRACESIG_VERSION', '1.0.1' );
define( 'TRACESIG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TRACESIG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TRACESIG_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Require dependencies.
require_once TRACESIG_PLUGIN_DIR . 'includes/class-tracesig-activator.php';
require_once TRACESIG_PLUGIN_DIR . 'includes/class-tracesig-deactivator.php';
require_once TRACESIG_PLUGIN_DIR . 'includes/class-tracesig-options.php';
require_once TRACESIG_PLUGIN_DIR . 'admin/class-tracesig-admin.php';
require_once TRACESIG_PLUGIN_DIR . 'frontend/class-tracesig-frontend.php';

/**
 * The code that runs during plugin activation.
 *
 * @param bool $network_wide Whether the plugin is being activated network-wide.
 */
function tracesig_activate_plugin( $network_wide ) {
	Tracesig_Activator::tracesig_activate( $network_wide );
}
register_activation_hook( __FILE__, 'tracesig_activate_plugin' );

/**
 * The code that runs during plugin deactivation.
 *
 * @param bool $network_wide Whether the plugin is being deactivated network-wide.
 */
function tracesig_deactivate_plugin( $network_wide ) {
	Tracesig_Deactivator::tracesig_deactivate( $network_wide );
}
register_deactivation_hook( __FILE__, 'tracesig_deactivate_plugin' );

// Initialize plugin.
add_action( 'plugins_loaded', 'tracesig_init' );

// Register REST API endpoints for reverse validation.
add_action( 'rest_api_init', 'tracesig_register_rest_endpoints' );

/**
 * Register the custom REST API routes.
 */
function tracesig_register_rest_endpoints() {
	register_rest_route( 'tracesignals/v1', '/ping', array(
		'methods'             => 'GET',
		'callback'            => 'tracesig_rest_ping_callback',
		'permission_callback' => '__return_true', // Publicly accessible for validation
	) );
}

/**
 * Callback for the ping endpoint.
 */
function tracesig_rest_ping_callback() {
	return new WP_REST_Response( array( 
		'status' => 'active', 
		'plugin' => 'tracesignals' 
	), 200 );
}

/**
 * Begins execution of the plugin.
 */
function tracesig_init() {
	// Translation domain is automatically loaded by WordPress.org for hosted plugins.


	// Initialize admin.
	if ( is_admin() ) {
		new Tracesig_Admin();
	}

	// Initialize frontend.
	new Tracesig_Frontend();
}
