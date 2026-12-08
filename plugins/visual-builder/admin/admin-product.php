<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Post
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_product' ) ) {  
add_filter( 'vb_admin', 'vb_admin_product' );
function vb_admin_product($global) {
 	 	$global['vb_admin_product'] = array(
		'name'			=> 	esc_html__('Product Builder','visual-builder'),
  		'parent'			=> 	'visualbuilder',
  		'id'			=> 	'vb_admin_product',
     ); 
 	
	$option['single_product'] = [
		"name" 					=> __( 'Default Single Product', 'visual-builder' ),
    	"type" 					=> "select",
       	"group" 			=> __( 'Single Product', 'visual-builder' ),
      	"options" 			=> vb_single_product_post_type([],true),
		
		 
	];	 
	
 
 	$option['vb_single_product'] = [
		"name" 					=> __( 'Single Product Builder', 'visual-builder' ),
    	"type" 					=> "builder",
       	"group" 			=> __( 'Single Product', 'visual-builder' ),
	];	 
					 
 	 $global['vb_admin_product']['options']	=$option;	
 	return $global;
} 
}