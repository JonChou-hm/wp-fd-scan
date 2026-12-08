<?php
/**
 * Minimal PSR-4 autoloader for the Akava\BackToTop namespace.
 *
 * @package AkavaBackToTop
 */

namespace Akava\BackToTop;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	/** @var bool */
	private static $registered = false;

	/**
	 * Register the autoloader once.
	 *
	 * @return void
	 */
	public static function register() {
		if ( self::$registered ) {
			return;
		}

		spl_autoload_register( array( __CLASS__, 'load' ) );
		self::$registered = true;
	}

	/**
	 * Load a plugin class from src/.
	 *
	 * @param string $class Fully qualified class name.
	 * @return void
	 */
	public static function load( $class ) {
		$prefix = 'Akava\\BackToTop\\';
		$length = strlen( $prefix );

		if ( 0 !== strncmp( $prefix, $class, $length ) ) {
			return;
		}

		$relative = substr( $class, $length );
		$path     = AKAVA_BTT_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
