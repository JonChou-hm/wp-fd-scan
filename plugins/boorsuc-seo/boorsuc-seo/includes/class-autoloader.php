<?php
/**
 * PSR-4 style autoloader for Boorsuc SEO.
 *
 * @package BoorsucSEO
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'BoorsucSEO\\';

		if ( ! str_starts_with( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = BOORSUC_SEO_PATH . 'includes/class-' . strtolower( str_replace( '_', '-', str_replace( '\\', '/', $relative ) ) ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
