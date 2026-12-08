<?php
/**
 * B2BKit Autoloader
 *
 * @package B2BKit\Core
 */

namespace B2BKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autoloader {

	/**
	 * Register the autoloader.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload the class.
	 *
	 * @param string $class_name The name of the class to load.
	 */
	public static function autoload( $class_name ) {
		// Only autoload classes from our namespace.
		if ( 0 !== strpos( $class_name, 'B2BKit\\' ) ) {
			return;
		}

		// Remove namespace from class name.
		$relative_class = substr( $class_name, 7 );

		// Replace namespace separators with directory separators.
		$file_path = str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class );
		
		$full_path = B2BKIT_PLUGIN_DIR . 'includes' . DIRECTORY_SEPARATOR . $file_path . '.php';

		if ( file_exists( $full_path ) ) {
			require_once $full_path;
		}
	}
}
