<?php
/**
 * PSR-4 autoloader for the plugin's classes.
 *
 * The plugin has no runtime Composer dependencies, so it ships this instead of vendor/.
 *
 * @package WholesaleOrderRules
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WholesaleOrderRules\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$file = dirname( __DIR__ ) . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
