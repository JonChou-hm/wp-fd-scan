<?php
/**
 * PSR-4 autoloader for the Hosturia\Builder namespace.
 *
 * The plugin ships its own loader so it needs no Composer on the server.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Hosturia\\Builder\\';

		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = HOSTURIA_BUILDER_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
