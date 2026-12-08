<?php
/**
 * Minimal PSR-4 autoloader.
 *
 * The plugin ships without a Composer vendor directory (no runtime
 * dependencies, see docs/ADR.md ADR-002), so it registers its own
 * autoloader. Composer's autoloader is used only in development/tests.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps a namespace prefix to a base directory, PSR-4 style.
 */
final class Autoloader {

	/**
	 * Registered prefixes mapped to base directories (with trailing slash).
	 *
	 * @var array<string, string>
	 */
	private static $prefixes = array();

	/**
	 * Whether the loader has been added to the SPL autoload stack.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register a namespace prefix and base directory.
	 *
	 * @param string $prefix   Namespace prefix, e.g. "Linkastra\\BrokenLinkScanner\\".
	 * @param string $base_dir Absolute path to the directory that holds the prefix's classes.
	 * @return void
	 */
	public static function register( $prefix, $base_dir ) {
		$prefix = trim( $prefix, '\\' ) . '\\';

		self::$prefixes[ $prefix ] = rtrim( $base_dir, '/\\' ) . '/';

		if ( ! self::$registered ) {
			spl_autoload_register( array( __CLASS__, 'load' ) );
			self::$registered = true;
		}
	}

	/**
	 * Resolve a fully qualified class name to a file path, or null if unmapped.
	 *
	 * Rejects names containing path traversal characters so a crafted class
	 * name can never be turned into an arbitrary include.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return string|null
	 */
	public static function resolve( $class_name ) {
		if ( ! is_string( $class_name ) || '' === $class_name ) {
			return null;
		}

		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $class_name ) ) {
			return null;
		}

		foreach ( self::$prefixes as $prefix => $base_dir ) {
			// PHP class names are case-insensitive, so match the prefix the same way
			// (e.g. "LINKASTRA\Plugin" must still load src/Plugin.php).
			if ( 0 !== strncasecmp( $class_name, $prefix, strlen( $prefix ) ) ) {
				continue;
			}

			$relative = substr( $class_name, strlen( $prefix ) );

			return $base_dir . str_replace( '\\', '/', $relative ) . '.php';
		}

		return null;
	}

	/**
	 * SPL autoload callback.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		$file = self::resolve( $class_name );

		if ( null !== $file && is_readable( $file ) ) {
			require_once $file;
		}
	}
}
