<?php
/**
 * Plugin Name:       Optimazz – Website Optimization and Speedup
 * Plugin URI:        https://wordpress.org/plugins/optimazz/
 * Description:        All-in-one WordPress performance optimization — page caching, JS delay, and CSS optimization.
 * Version:           1.1.7
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Shipon Karmakar
 * Author URI:        https://profiles.wordpress.org/shiponkarmakar/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       optimazz
 * Domain Path:       /languages
 *
 * @package Optimazz
 */

defined( 'ABSPATH' ) || exit;

// If another copy of Optimazz is already loaded (e.g. a leftover duplicate
// plugin folder from a manual upload), do not run a second time — redeclaring
// the constants and classes would spray warnings and can fatal the site.
if ( defined( 'OPTIMAZZ_VERSION' ) ) {
	return;
}

define( 'OPTIMAZZ_VERSION', '1.1.7' );
define( 'OPTIMAZZ_FILE', __FILE__ );
define( 'OPTIMAZZ_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPTIMAZZ_URL', plugin_dir_url( __FILE__ ) );
define( 'OPTIMAZZ_BASENAME', plugin_basename( __FILE__ ) );

/**
 * PSR-4 autoloader for the Optimazz\ namespace -> includes/.
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix   = 'Optimazz\\';
		$base_dir = OPTIMAZZ_DIR . 'includes/';

		$len = strlen( $prefix );
		if ( 0 !== strncmp( $prefix, $class, $len ) ) {
			return;
		}

		$relative = substr( $class, $len );
		$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

// Activation / deactivation lifecycle (cache drop-in, scheduled events, etc.).
register_activation_hook( __FILE__, array( '\Optimazz\Core\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\Optimazz\Core\Lifecycle', 'deactivate' ) );

/**
 * Boot the plugin.
 */
add_action(
	'plugins_loaded',
	static function () {
		\Optimazz\Core\Plugin::instance()->boot();
	}
);
