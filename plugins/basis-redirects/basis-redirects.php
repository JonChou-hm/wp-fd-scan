<?php
/**
 * Plugin Name: BasisRedirects
 * Description: Manage URL redirections with bulk management, import/export, analytics, and more.
 * Version: 0.1.0
 * Author: Robin Oehler
 * Author URI: https://roehler.nrw
 * Plugin URI: https://basisredirects.com
 * Text Domain: basis-redirects
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package BasisRedirects
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants
if ( ! defined( 'BASIS_REDIRECTS_VERSION' ) ) {
	define( 'BASIS_REDIRECTS_VERSION', '0.1.0' );
}
if ( ! defined( 'BASIS_REDIRECTS_FILE' ) ) {
	define( 'BASIS_REDIRECTS_FILE', __FILE__ );
}
if ( ! defined( 'BASIS_REDIRECTS_PATH' ) ) {
	define( 'BASIS_REDIRECTS_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'BASIS_REDIRECTS_URL' ) ) {
	define( 'BASIS_REDIRECTS_URL', plugin_dir_url( __FILE__ ) );
}

// Simple autoloader
require_once BASIS_REDIRECTS_PATH . 'src/Core/Autoloader.php';
BasisRedirects\Core\Autoloader::register( 'BasisRedirects', BASIS_REDIRECTS_PATH . 'src/' );

// Bootstrap plugin
add_action(
	'plugins_loaded',
	static function () {
		// Since WP 4.6+, translations from WordPress.org are loaded automatically.
		$plugin = BasisRedirects\Core\Plugin::instance();
		$plugin->boot();
	}
);

// Activation/Deactivation
register_activation_hook(
	__FILE__,
	function ( $network_wide ) {
		BasisRedirects\Model\Migration::activate( $network_wide );
	}
);

register_deactivation_hook(
	__FILE__,
	function ( $network_wide ) {
		// For now nothing on deactivation. Keep data until uninstall.
	}
);
