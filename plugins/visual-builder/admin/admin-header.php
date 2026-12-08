<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Header
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_header' ) ) {  
add_filter( 'vb_admin', 'vb_admin_header' );
function vb_admin_header($global) {
 	 	$global['vb_admin_header'] = array(
		'name'			=> 	esc_html__('Header Builder','visual-builder'),
  		'parent'			=> 	'visualbuilder',
  		'id'			=> 	'vb_admin_header',
     ); 
 	
	$option['header'] = [
		"name" 					=> __( 'Default Header', 'visual-builder' ),
    	"type" 					=> "select",
       	"group" 			=> __( 'Top Header', 'visual-builder' ),
      	"options" 			=> vb_header_post_type([],true),
		
		 
	];	 
	
 
 	$option['vb_header'] = [
		"name" 					=> __( 'Header Builder', 'visual-builder' ),
    	"type" 					=> "builder",
       	"group" 			=> __( 'Top Header', 'visual-builder' ),
	];	 
					 
 	 $global['vb_admin_header']['options']	=$option;	
 	return $global;
} 
}