<?php
/**
 * Small PSR-4 style autoloader for the plugin namespace.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autoloader {
	/**
	 * Register the class loader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register(
			static function ( $class ) {
				$prefix = __NAMESPACE__ . '\\';
				if ( 0 !== strpos( $class, $prefix ) ) {
					return;
				}

				$relative = substr( $class, strlen( $prefix ) );
				$file     = INAISMAP_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		);
	}
}
