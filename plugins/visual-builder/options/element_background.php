<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element Background Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_element_background_options' ) ) {
 add_filter('vb_control_options', 'vb_element_background_options');
function vb_element_background_options($control) {
 
	
   	$option['hover_element_background']=
	[
 		"type"					=> "hover",
		"preview"				=> 	true,
 		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  								),	
	];						 
 
 
  	foreach (vb_hover_array() as $id =>$hover) {
 		$option["element_{$id}background"]=[
			"name"					=> __('Background','visual-builder'),
			"type"					=> "multi_control",
			"preview"				=>true,
 			"full_width"			=>true,
			"or_fold"				=>	array( $hover => 'hover_element_background') ,
 			"options"				=>  'background',
		];
  	}
	$option['element_background_transition']=
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"preview"				=> true,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',
     	"or_fold"				=>	array( 'hover'	=> 'hover_element_background' ) ,
  	];
	$option["element_background_shape"] =
	[
			'name'					=> __('Background Shape', 'visual-builder'),
			"type"					=> "popover",
 			'options'     			=> 'background_shape',
 			"preview"				=> true,
 			"side_full_width"		=> true,
 			
	];	
 
	$control['element_background']=$option;
  	 return $control; 
}  
}
 
 
 