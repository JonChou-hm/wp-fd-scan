<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Post
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_blog' ) ) {  
add_filter( 'vb_admin', 'vb_admin_blog' );
function vb_admin_blog($global) {
 	 	$global['vb_admin_blog'] = array(
		'name'			=> 	esc_html__('Blog Builder','visual-builder'),
  		'parent'			=> 	'visualbuilder',
  		'id'			=> 	'vb_admin_blog',
		
     ); 
 	
	$option['single_blog'] = [
		"name" 					=> __( 'Default Singel Blog', 'visual-builder' ),
    	"type" 					=> "select",
       	"group" 			=> __( 'Single Blog', 'visual-builder' ),
      	"options" 			=> 'vb_single_blog_post_type',
		
		 
	];	 
	
 
 	$option['vb_single_blog'] = [
		"name" 					=> __( 'Single Blog Builder', 'visual-builder' ),
    	"type" 					=> "builder",
       	"group" 			=> __( 'Single Blog', 'visual-builder' ),
	];	 
					 
 	 $global['vb_admin_blog']['options']	=$option;	
 	return $global;
} 
}