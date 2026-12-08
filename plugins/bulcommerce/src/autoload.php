<?php
/**
 * PSR-4 style autoloader for the BulCommerce namespace (no Composer needed).
 *
 * BulCommerce\Pro\ (the licence and updates, the paid couriers, the paid screens) lives in pro/src/,
 * which only a paid build would ship.
 *
 * @package BulCommerce
 */

// Loaded by WordPress, or by the plugin's own command-line tests and tools (which define BULCOMMERCE_CLI).
if ( ! defined( 'ABSPATH' ) ) {
	if ( ! defined( 'BULCOMMERCE_CLI' ) ) {
		exit;
	}
}

// array_is_list() is PHP 8.1; the plugin supports 8.0, so define it when the runtime lacks it. It lives
// here, not in the main file, so it is in place before any src/ class runs on every path that loads the
// classes - WordPress, the tests and the tools alike - and an unqualified call inside a namespace still
// falls back to it. Same result as the native function.
if ( ! function_exists( 'array_is_list' ) ) {
	/**
	 * @param array<mixed> $arr
	 */
	function array_is_list( array $arr ): bool {
		return array() === $arr || array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'BulCommerce\\';
		if ( 0 !== strncmp( $class, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$path     = 0 === strncmp( $relative, 'Pro\\', 4 )
			? dirname( __DIR__ ) . '/pro/src/' . str_replace( '\\', '/', substr( $relative, 4 ) ) . '.php'
			: __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);
