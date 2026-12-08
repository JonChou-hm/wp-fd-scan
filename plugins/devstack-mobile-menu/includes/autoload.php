<?php
/**
 * DS Mobile Menu — PSR-4 Autoloader (WordPress.org Distribution)
 *
 * This autoloader is used when the Composer vendor/ directory is not present,
 * which is the case for plugins distributed via WordPress.org. It maps the
 * DSMobileMenu\ namespace to the includes/ directory using PSR-4 conventions.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class ): void {
		// Only handle classes in our namespace.
		$prefix   = 'DSMobileMenu\\';
		$base_dir = __DIR__ . DIRECTORY_SEPARATOR;

		$len = strlen( $prefix );
		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		// Convert namespace separators to directory separators.
		$relative_class = substr( $class, $len );
		$file           = $base_dir . str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class ) . '.php';

		if ( file_exists( $file ) ) {
			require $file;
		}
	}
);
