<?php
/**
 * Minimal PSR-4 autoloader: TagDuck\Foo\Bar => includes/Foo/Bar.php.
 *
 * Plugin classes load through this autoloader. The only runtime Composer
 * dependency is Action Scheduler (vendor/, shipped in the release zip); a
 * clone without `composer install` still boots, see DependencyNotice.
 *
 * @package TagDuck
 */

namespace TagDuck;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'TagDuck\\';
		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
