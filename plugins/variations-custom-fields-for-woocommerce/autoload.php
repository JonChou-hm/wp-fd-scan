<?php

if( ! function_exists( 'vcffw_autoloader' ) ) {
	function vcffw_autoloader( $class_name ) {
		$parent_namespace = 'VCffw';
		$classes_subfolder = 'includes';
		if ( false !== strpos( $class_name, $parent_namespace ) ) {
			$classes_dir = realpath( VCFFW_ABSPATH ) . DIRECTORY_SEPARATOR . $classes_subfolder . DIRECTORY_SEPARATOR;
			$project_namespace = $parent_namespace . '\\';
			$length = strlen( $project_namespace );
			$class_file = substr( $class_name, $length );
			$class_file = str_replace( '_', '-', strtolower( $class_file ) );
			$class_parts = explode( '\\', $class_file );
			$last_index = count( $class_parts ) - 1;
			$class_parts[ $last_index ] = 'class-' . $class_parts[ $last_index ];
			$class_file = implode( DIRECTORY_SEPARATOR, $class_parts ) . '.php';
			$location = $classes_dir . $class_file;
			if ( ! is_file( $location ) ) {
				return;
			}
			require_once $location;
		}
	}
	spl_autoload_register( 'vcffw_autoloader' );
}
