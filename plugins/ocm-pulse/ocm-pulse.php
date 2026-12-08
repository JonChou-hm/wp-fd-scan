<?php
/**
 * Plugin Name:       OCM Pulse
 * Description:       Send push notifications from the WordPress post editor via OCM Pulse.
 * Version:           1.1.1
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            OCM Digital Media
 * Author URI:        https://orangeclickmedia.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ocm-pulse
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OCM_PULSE_VERSION', '1.1.1' );
define( 'OCM_PULSE_PATH', plugin_dir_path( __FILE__ ) );
define( 'OCM_PULSE_URL', plugin_dir_url( __FILE__ ) );

// OAuth client ID registered on the OCM Pulse server for the WordPress plugin.
// Override in wp-config.php if using a non-production server with a different client ID.
if ( ! defined( 'OCM_PULSE_OAUTH_CLIENT_ID' ) ) {
	define( 'OCM_PULSE_OAUTH_CLIENT_ID', '019eb702-cbe9-7279-9f39-43c3da6dae79' );
}

// TLS verification for outbound HTTP requests. Always true in production.
// Set to false in wp-config.php ONLY for local development with self-signed certificates.
if ( ! defined( 'OCM_PULSE_SSLVERIFY' ) ) {
	define( 'OCM_PULSE_SSLVERIFY', true );
}

spl_autoload_register( function ( $class ) {
	if ( strpos( $class, 'OCMPulse\\' ) !== 0 ) {
		return;
	}

	$name = substr( $class, strlen( 'OCMPulse\\' ) );
	// Convert CamelCase class name to lowercase-hyphenated filename.
	// e.g. "RestApi" → "rest-api", "OcmApi" → "ocm-api"
	$filename = strtolower( preg_replace( '/([A-Z])/', '-$1', lcfirst( $name ) ) );
	$file     = OCM_PULSE_PATH . 'includes/class-' . $filename . '.php';

	if ( file_exists( $file ) ) {
		require_once $file;
	}
} );

add_action( 'plugins_loaded', function () {
	( new OCMPulse\Plugin() )->init();
} );

// Leave no service worker file behind at the site root once the plugin is off.
register_deactivation_hook( __FILE__, function () {
	( new OCMPulse\Sdk() )->remove_worker_file();
} );
