<?php
/**
 * Autoloader class for the SEO Outdated Content Detector plugin.
 *
 * Automatically loads PHP class files based on class name and namespace.
 *
 * @package SEO_OCD
 */

namespace SEO_OCD\common\autoloader;

defined( 'ABSPATH' ) || exit;

/**
 * Class Autoloader
 *
 * Handles registration and loading of classes within the SEO_OCD plugin namespace.
 */
class Autoloader {

	/**
	 * Array of directories containing class files.
	 *
	 * @var array
	 */
	private static array $class_dirs = array();

	/**
	 * Register the autoloader for one or more directories.
	 *
	 * @param string|array $class_dirs One or more directories to scan for class files.
	 * @return void
	 */
	public static function register( $class_dirs ): void {
		if ( \is_string( $class_dirs ) ) {
			$class_dirs = array( $class_dirs );
		}

		self::$class_dirs = \array_merge( self::$class_dirs, $class_dirs );

		\spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload function to load classes from registered directories.
	 *
	 * @param string $class_name The fully-qualified class name.
	 */
	private static function autoload( string $class_name ): void {
		// Define the base namespace prefix for the plugin.
		$base_prefix = 'SEO_OCD\\';

		// Ensure we're only autoloading classes from this plugin's namespace.
		if ( strncmp( $base_prefix, $class_name, strlen( $base_prefix ) ) === 0 ) {
			$relative_class = str_replace( $base_prefix, '', $class_name );
			$relative_path  = strtolower( str_replace( '\\', '/', $relative_class ) );
			$class_file     = 'class-' . strtolower( str_replace( '_', '-', basename( $relative_path ) ) ) . '.php';

			foreach ( self::$class_dirs as $dir ) {
				$file = \trailingslashit( $dir ) . $class_file;

				if ( file_exists( $file ) ) {
					require_once $file;
					return;
				}
			}
		}
	}
}
