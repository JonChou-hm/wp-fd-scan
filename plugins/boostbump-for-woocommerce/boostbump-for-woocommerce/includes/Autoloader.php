<?php
/**
 * Autoloader class for BoostBump for WooCommerce.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Autoloader
 */
class Autoloader {

	/**
	 * Prefix for classes.
	 *
	 * @var string
	 */
	protected static $prefix = 'SuiteWaveLabs\\BoostBump\\';

	/**
	 * Base directory for classes.
	 *
	 * @var string
	 */
	protected static $base_dir = '';

	/**
	 * Register the autoloader.
	 *
	 * @param string $base_dir Directory to search in.
	 * @return void
	 */
	public static function register( $base_dir ) {
		self::$base_dir = rtrim( $base_dir, '/\\' ) . '/';

		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload callback.
	 *
	 * @param string $class Fully-qualified class name.
	 * @return void
	 */
	public static function autoload( $class ) {
		// Check if class uses the namespace prefix.
		$len = strlen( self::$prefix );
		if ( strncmp( self::$prefix, $class, $len ) !== 0 ) {
			return;
		}

		// Get the relative class name.
		$relative_class = substr( $class, $len );

		// Replace the namespace prefix with the base directory, replace namespace
		// separators with directory separators in the relative class name, append
		// with .php.
		$file = self::$base_dir . str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class ) . '.php';

		// If the file exists, require it.
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
}
