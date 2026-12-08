<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element Attributes Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_attributes_options' ) ) {
add_filter('vb_control_options', 'vb_attributes_options');
function vb_attributes_options($control) {
   		 
	$option['element_custom_id']= 
	[
		"name"					=>  __('Custom ID','visual-builder'),
 		"type"					=> "text",
 		"preview"				=> true,
  		"input_width"			=> "100%",
		"group"					=>  __('Advanced','visual-builder'),
 	];	
	 
	$option['element_custom_class']= 
	[
		"name"					=>  __('Custom Class','visual-builder'),
 		"type"					=> "text",
 		"preview"				=> true,
 		"input_width"			=> "100%",
		"group"					=>  __('Advanced','visual-builder'),
 	];		 
	 
	 
	
	$control['element_attributes']=$option;
  	 return $control; 
} 
}
 