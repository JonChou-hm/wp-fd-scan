<?php
	/**
	 *	Includes Classes and Functions
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand Light
	 *  @since      Gourmand Light 0.0.1
	 *  @version    0.0.1
	 */

	/**
	 *	Auto load Customize
	 *
	 *	Controls Classes
	 *	Partials Classes
	 *	Manager Classes
	 */

	function gourmand_light_autoload_customize( $class_name )
	{
		$file_name	= '';
		$class_path	= '';

		if( preg_match( "/^gourmand_light([_wp_|_]+)customize_/", $class_name ) ){

			/**
			 *	Auto load Controls Classes
			 */

			if( preg_match( "/^gourmand_light_wp_customize([0-9a-z_]*)control/", $class_name ) ){
				$file_name	= str_replace( '_', '-', strtolower( $class_name ) );
				$class_path = gourmand_light::plugin_dir() . '/includes/customize/controls/' . $file_name . '.php';
			}

			/**
			 *	Auto load Partial Classes
			 */

			if( preg_match( "/^gourmand_light_customize([0-9a-z_]*)partial/", $class_name ) ){
				$file_name	= str_replace( '_', '-', strtolower( $class_name ) );
				$class_path = gourmand_light::plugin_dir() . '/includes/customize/partials/' . $file_name . '.php';
			}

			/**
			 *	Auto load Manager Classes
			 *
			 */

			if( empty( $class_path ) && preg_match( "/^gourmand_light_customize_/", $class_name ) ){
				$file_name	= str_replace( '_', '-', strtolower( $class_name ) );
				$class_path = gourmand_light::plugin_dir() . '/includes/customize/' . $file_name . '.php';
			}
		}

		/**
		 *	Gourmand Light Autoload Core Classes
		 */

		else if( preg_match( "/^gourmand_light_/", $class_name ) ){
			$file_name	= str_replace( '_', '-', strtolower( $class_name ) );
			$class_path = gourmand_light::plugin_dir() . '/includes/' . $file_name . '.php';
		}

		if( !empty( $class_path ) && is_file( $class_path ) ){
			include_once $class_path;
		}

	}

	spl_autoload_register( 'gourmand_light_autoload_customize' );
?>
