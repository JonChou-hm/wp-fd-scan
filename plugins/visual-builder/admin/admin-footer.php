<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin footer
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_footer' ) ) {  
add_filter( 'vb_admin', 'vb_admin_footer' );
function vb_admin_footer($global) {
 	 	$global['vb_admin_footer'] = array(
		'name'			=> 	esc_html__('Footer Builder','visual-builder'),
  		'parent'			=> 	'visualbuilder',
  		'id'			=> 	'vb_admin_footer',
     ); 
 	
	$option['footer'] = [
		"name" 					=> __( 'Default Footer', 'visual-builder' ),
    	"type" 					=> "select",
       	"group" 			=> __( 'Footer', 'visual-builder' ),
      	"options" 			=> vb_footer_post_type([],true),
		
		 
	];	 
	
 
 	$option['vb_footer'] = [
		"name" 					=> __( 'Footer Builder', 'visual-builder' ),
    	"type" 					=> "builder",
    	"elementor" 					=> true,
       	"group" 			=> __( 'Footer', 'visual-builder' ),
	];	 
					 
 	 $global['vb_admin_footer']['options']	=$option;	
 	return $global;
} 
}