<?php
/**
 * Plugin autoloader.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Autoloader
 */
class NXTAF_Autoloader {


	/**
	 * Autoload directories.
	 *
	 * @var string[]
	 */
	protected static $directories = array(
		'includes/bootstrap/',
		'includes/install/',
		'includes/core/',
		'includes/integrations/',
		'includes/dao/',
		'includes/services/',
		'includes/validators/',
		'includes/helpers/',
		'includes/ajax/',
		'includes/shortcodes/',
		'admin/',
		'frontend/',
	);

	/**
	 * Register the autoloader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Load a matching class file.
	 *
	 * @param  string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( 0 !== strpos( $class_name, 'NXTAF_' ) ) {
			return;
		}

		$file_name = 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';

		foreach ( self::$directories as $directory ) {
			$file_path = NXTAF_PATH . $directory . $file_name;

			if ( file_exists( $file_path ) ) {
				include_once $file_path;
				return;
			}
		}
	}
}
