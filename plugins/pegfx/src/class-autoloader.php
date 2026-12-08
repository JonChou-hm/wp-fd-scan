<?php
/**
 * Class autoloader.
 *
 * @package PegFX
 */

namespace PegFX;

/**
 * Maps `PegFX\Integration\Page_Cache` to `src/integration/class-page-cache.php`.
 *
 * Namespace segments become lower-case directories; the class name becomes `class-*.php`
 * (or `interface-*.php` for interfaces), with underscores turned into hyphens.
 */
final class Autoloader {

	private const PREFIX = 'PegFX\\';

	/**
	 * Register the autoloader.
	 *
	 * @param string $src_dir Absolute path to the `src` directory.
	 * @return void
	 */
	public static function register( string $src_dir ): void {
		spl_autoload_register(
			static function ( string $class_name ) use ( $src_dir ): void {
				$path = self::path_for( $class_name, $src_dir );
				if ( null !== $path ) {
					require_once $path;
				}
			}
		);
	}

	/**
	 * Resolve the file for a class, or null when it is not ours or does not exist.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @param string $src_dir    Absolute path to the `src` directory.
	 * @return string|null
	 */
	public static function path_for( string $class_name, string $src_dir ): ?string {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return null;
		}

		$parts = explode( '\\', substr( $class_name, strlen( self::PREFIX ) ) );
		$name  = str_replace( '_', '-', strtolower( (string) array_pop( $parts ) ) );
		$dir   = rtrim( $src_dir, '/' ) . '/';
		foreach ( $parts as $part ) {
			$dir .= str_replace( '_', '-', strtolower( $part ) ) . '/';
		}

		foreach ( array( 'class-', 'interface-' ) as $kind ) {
			$file = $dir . $kind . $name . '.php';
			if ( is_readable( $file ) ) {
				return $file;
			}
		}
		return null;
	}
}
