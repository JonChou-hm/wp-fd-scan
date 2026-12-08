<?php
/**
 * Plugin Name:       LSS - Long Story Short
 * Plugin URI:        https://wordpress.org/plugins/gtlss/
 * Description:       Generates an "AI Summary" box (max 5 points) for your articles using OpenAI API.
 * Version:           1.0.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Tested up to:      7.1
 * Author:            Giuseppe Tavera
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gtlss
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GTLSS_VERSION', '1.0.3' );
define( 'GTLSS_FILE', __FILE__ );
define( 'GTLSS_PATH', plugin_dir_path( __FILE__ ) );
define( 'GTLSS_URL', plugin_dir_url( __FILE__ ) );

/**
 * Simple PSR-4 style autoloader.
 */
spl_autoload_register(
	function ( $class ) {

		if ( 0 !== strpos( $class, 'GTLSS\\' ) ) {
			return;
		}

		$relative_class = str_replace( 'GTLSS\\', '', $class );
		$relative_class = str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class );

		$file = GTLSS_PATH . 'includes/' . $relative_class . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Activation: ensure API key is stored without autoloading (security + performance).
 */
register_activation_hook(
	__FILE__,
	static function () {
		if ( false === get_option( 'gtlss_api_key' ) ) {
			add_option( 'gtlss_api_key', '', '', 'no' );
		} else {
			// Re-save with autoload=no to correct any previous install.
			$value = get_option( 'gtlss_api_key', '' );
			delete_option( 'gtlss_api_key' );
			add_option( 'gtlss_api_key', $value, '', 'no' );
		}
	}
);

/**
 * Boot plugin.
 */
function gtlss_init() {
	$plugin = new GTLSS\Core\Plugin();
	$plugin->init();
}
add_action( 'plugins_loaded', 'gtlss_init' );
