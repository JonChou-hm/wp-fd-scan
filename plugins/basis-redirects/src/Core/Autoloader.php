<?php
namespace BasisRedirects\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Autoloader {

	public static function register( string $prefix, string $base_dir ): void {
		spl_autoload_register(
			function ( $class_name ) use ( $prefix, $base_dir ) {
				$len = strlen( $prefix );
				if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
					return;
				}
				$relative_class = substr( $class_name, $len + 1 );
				$file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';
				if ( file_exists( $file ) ) {
					require $file;
				}
			}
		);
	}
}
