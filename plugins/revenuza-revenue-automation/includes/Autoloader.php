<?php
/**
 * PSR-4 style autoloader for the Revenuza\RevenueAutomation namespace.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation;

defined( 'ABSPATH' ) || exit;

/**
 * Class Autoloader
 */
final class Autoloader {

	/**
	 * Register the autoloader.
	 *
	 * @return void
	 */
	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload classes within the Revenuza\RevenueAutomation namespace.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function autoload( string $class_name ): void {
		if ( 0 !== strpos( $class_name, __NAMESPACE__ . '\\' ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( __NAMESPACE__ . '\\' ) );
		$relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
		$dir      = defined( 'REVENUZA_RA_PLUGIN_DIR' ) ? REVENUZA_RA_PLUGIN_DIR : dirname( __DIR__ ) . '/';
		$file     = $dir . 'includes/' . $relative . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
