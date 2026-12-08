<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																St
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

 if( ! function_exists( 'vb_register_story' ) ) {
 function vb_register_story(){
 	if(vb_option('vb_admin_general','story_post_type')==='enable'){
	$array= array(
 		'id' => 'vb_story',
 		'name' => __('Story','visual-builder'),
 		'plural' => __('Stories','visual-builder'),
 	 );
	 
	 $args=array(
		'public'				=> true,
		'publicly_queryable'	=> true,
		'show_ui'				=> true, 
		'show_in_menu'			=> true, 
		'query_var'				=> true,
		'rewrite'				=> true,
		'capability_type'		=> 'post',
		'has_archive'			=> false, 
		'hierarchical'			=> false,
		'menu_position'			=> null,
		'show_in_nav_menus'   => true,
		'supports' => array( 'title', 'thumbnail' )
		
	 );
	
	vb_register_post_type($array,[],$args);
	}else{
	
		remove_filter('vb_element_options', 'vb_story_carousel_options');
		remove_filter('vb_element_story_carousel', 'vb_story_carousel_config');
		remove_filter('vb_element_css_story_carousel', 'vb_story_carousel_css');
		remove_filter('vb_element_style_story_carousel', 'vb_story_style_carousel');
		remove_action('vb_preview_main_element','vb_preview_story_carousel');

	}
 }
 add_action( 'init', 'vb_register_story',10);
}