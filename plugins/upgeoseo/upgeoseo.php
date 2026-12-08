<?php
/**
 * Plugin Name:       UPGeoSEO – Indexing Monitor & AI Citation Tracking
 * Description:       Shows which posts Google has indexed (through UPGeoSEO), and tells Bing, Yandex, Naver, Seznam and Yep about new and updated posts through IndexNow. Makes no external request until you opt in.
 * Version:           0.4.2
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            UPGeoSEO
 * Author URI:        https://upgeoseo.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       upgeoseo
 *
 * @package UPGeoSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'UPGEOSEO_VERSION', '0.4.2' );
define( 'UPGEOSEO_FILE', __FILE__ );

/*
 * PSR-4 autoloader: UPGeoSEO\Foo\Bar loads src/Foo/Bar.php. Other namespaces, and names that are not plain
 * identifiers, are ignored. No Composer autoloader is loaded at runtime.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'UPGeoSEO\\';
		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relative ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'UPGeoSEO\\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'UPGeoSEO\\Lifecycle', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'UPGeoSEO\\Plugin', 'boot' ) );
