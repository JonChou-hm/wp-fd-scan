<?php
/**
 * Class autoloader.
 *
 * Maps Webkul\SalesforceConnector\Sub_Space\Class_Name to includes/sub-space/class-class-name.php.
 *
 * @package Webkul\SalesforceConnector
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Webkul\\SalesforceConnector\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$class = array_pop( $parts );
		$dirs  = array_map(
			static function ( $part ) {
				return strtolower( str_replace( '_', '-', $part ) );
			},
			$parts
		);
		$path  = WKSFC_DIR . 'includes/' . ( $dirs ? implode( '/', $dirs ) . '/' : '' );
		$file  = $path . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
