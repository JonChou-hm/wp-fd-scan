<?php
/**
 * Minimal PSR-4 fallback autoloader.
 *
 * Used only when `vendor/autoload.php` is not present (i.e. `composer
 * install` has not been run). Composer's generated autoloader always takes
 * precedence when available; see the main plugin file.
 *
 * @package WordTenance\AllInOneUtilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( $class_name ) {

		$prefix = 'WordTenance\\AllInOneUtilities\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$path     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( file_exists( $path ) ) {
			require $path;
		}
	}
);
