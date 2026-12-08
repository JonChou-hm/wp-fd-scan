<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element Space Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_element_space_options' ) ) {
add_filter('vb_control_options', 'vb_element_space_options');
function vb_element_space_options($control) {
 	global $element_id;
 
						 
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		
 		$option["element_margin{$id}"]= 
		[
			"name"					=> __('Margin','visual-builder'),
			"type"					=> "multi_options" ,
			"side_full_width"		=> true,
			"name_bottom"		 	=> true,
	 		"flex"		 		=> true,
 			"preview"				=> true,
 			"number_set"		 	=> true,
			"responsive"			=> $responsive,
 			"options"				=>  'padding',
		];		
		
		
		$option["element_padding{$id}"]= 
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 			=> true,
 			"number_set"		 	=> true,
			"responsive"			=> $responsive,
 			"options"				=> 'padding',

		];		
		 
	}
  
 	  $control['element_space']=$option; 
 	 return $control; 
} 
}