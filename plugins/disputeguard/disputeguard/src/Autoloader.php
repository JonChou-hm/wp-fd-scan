<?php
/**
 * Minimal PSR-4 autoloader so the plugin ships without Composer runtime dependencies.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * PSR-4 autoloader for a single namespace prefix.
 */
final class Autoloader {

	/**
	 * Registered prefixes mapped to base directories.
	 *
	 * @var array<string, string>
	 */
	private static $prefixes = array();

	/**
	 * Whether the SPL loader has been registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register a namespace prefix.
	 *
	 * @param string $prefix   Namespace prefix, e.g. "DisputeGuard\\WooCommerce\\".
	 * @param string $base_dir Directory containing the classes for the prefix.
	 */
	public static function register( string $prefix, string $base_dir ): void {
		self::$prefixes[ trim( $prefix, '\\' ) . '\\' ] = rtrim( $base_dir, '/\\' ) . '/';

		if ( ! self::$registered ) {
			spl_autoload_register( array( __CLASS__, 'load' ) );
			self::$registered = true;
		}
	}

	/**
	 * Load a class file if it belongs to a registered prefix.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		foreach ( self::$prefixes as $prefix => $base_dir ) {
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				continue;
			}

			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';

			if ( is_readable( $file ) ) {
				require_once $file;
			}
			return;
		}
	}
}
