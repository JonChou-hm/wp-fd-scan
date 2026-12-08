<?php

	/**
	 *	Includes Scripts
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand Light
	 *  @since      Gourmand Light 0.0.1
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_scripts' ) ){

		class gourmand_light_scripts
		{
			public static function frontend( $hook )
			{
				wp_register_script( 'gourmand-light-functions', gourmand_light::plugin_uri() . '/assets/skins/default/js/functions.js', array( 'jquery' ), '0.0.1', true );
				wp_enqueue_script( 'gourmand-light-functions' );
			}

			public static function backend( $hook )
			{
				global $post;

				$post_type = isset( $_GET[ 'post_type' ] ) ? $_GET[ 'post_type' ] : null;
				$post_type = isset( $post -> post_type ) ? $post -> post_type : $post_type;

				if( $post_type == 'gourmand-food-menu' ){
					wp_register_script( 'gourmand-light-admin-dishes',				gourmand_light::plugin_uri() . '/assets/theme/js/dishes.js', array( 'gourmand-admin-uploader' ), '0.0.1', true );
					wp_localize_script( 'gourmand-light-admin-dishes', 'gourmand_dishes', gourmand_light_dishes::labels() );
					wp_enqueue_script( 'gourmand-light-admin-dishes' );

					wp_register_style( 'gourmand-light-admin-dishes', 				gourmand_light::plugin_uri() . '/assets/theme/css/dishes.min.css', null , '0.0.1' );
					wp_enqueue_style( 'gourmand-light-admin-dishes' );
				}
			}
		}
	}
?>
