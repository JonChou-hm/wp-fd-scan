<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Menu
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 

if( ! function_exists( 'vb_admin_menu' ) ) {
add_action( 'admin_menu', 'vb_admin_menu' );
function vb_admin_menu() {
 
 	
	 $of_page = add_menu_page( 
		esc_html__('Visual Builder','visual-builder'),
		esc_html__('Visual Builder','visual-builder'),
 		'manage_options',
		'visualbuilder',
		'vb_admin',
		'',
		60 ); 
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin init
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_admin_init' ) ) {
add_action( 'admin_menu', 'vb_admin_init' );
function vb_admin_init() { 
		
	$vb_admin = apply_filters('vb_admin', array()); 
	
	foreach($vb_admin as $id => $paramter){	 
 		    add_submenu_page(
			$paramter['parent'],  
			$paramter['name'], 
			$paramter['name'], 
			 'manage_options',
			$id ,
 			'vb_admin'
 		);
 	} 
		
		 
} 
} 
if( ! function_exists( 'vb_admin_init' ) ) {
add_action( 'admin_menu', 'vb_admin_init' );
function vb_admin_init() { 
		
 	
	//	foreach($vb_admin as $id => $paramter){	 
 		    add_submenu_page(
			'hexwp_theme',  
			'theme Options', 
			'theme Options', 
			 'manage_options',
			'hexwp_theme_option' ,
 			'vb_admin',
			51);
		//);
 	//} 
		
		 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin General
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_general' ) ) {
add_filter( 'vb_admin', 'vb_admin_general' );
function vb_admin_general($global) {
 	
 	$global['vb_admin_general'] = array(
		'name'			=> 	esc_html__('General','visual-builder'),
  		'parent'			=> 	'visualbuilder',
  		'id'			=> 	'vb_admin_general',
     ); 
 
 	$post_type=array();
 	foreach(vb_get_post_types() as $key => $name){
		$post_type[$key] = [
				"name" 			=> $name,
				"type" 			=> "radio",
				"group" 		=> __('General','visual-builder'),
				"options"		=> array(
									''					=>__('Default','visual-builder'),
									'enable'			=>__('Enable','visual-builder'),
									'disable'			=>__('Disable','visual-builder')
 								)
		 ];	 
	}
	
 	$option['post_types'] = [
				"name" 			=> __( 'Post Types', 'visual-builder' ),
				"type" 			=> "multi_control",
				"group" 		 => esc_html__('General','visual-builder'),
				"options"		=> $post_type ,
	];	 
					
 	$option['story_post_type'] = [
				"name" 			=> __( 'Stories Post Type', 'visual-builder' ),
				"type" 			=> "radio",
				"group" 		 => esc_html__('Post Types','visual-builder'),
				"options"		=> array(
									''					=>__('Default','visual-builder'),
									'enable'			=>__('Enable','visual-builder'),
									'disable'			=>__('Disable','visual-builder')
 								)
	];	 
						
 
	 $global['vb_admin_general']['options']	=$option;	
 	return $global;
} 
}