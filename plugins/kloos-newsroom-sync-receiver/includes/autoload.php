<?php
/**
 * Minimal autoloader (no Composer needed on the server).
 *
 * Maps `WPNewsSync\Receiver\Category_Mapper` to `includes/class-category-mapper.php`.
 *
 * @package WPNewsSync\Receiver
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WPNewsSync\\Receiver\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );

		if ( false !== strpos( $relative, '\\' ) ) {
			return;
		}

		$path = KNSRCV_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
