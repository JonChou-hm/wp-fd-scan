<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element Overlay
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_element_overlay_options' ) ) {
add_filter('vb_control_options', 'vb_element_overlay_options');
function vb_element_overlay_options($control) {


   	$option['element_overlay_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> 	true,
		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  								),	
	];						 
 
 
 	foreach (vb_hover_array() as $id =>$hover) {
		$option["element_{$id}overlay"]=
		[ 
			"name"					=> __('Background Overlay','visual-builder'),
			"type"					=> "multi_control",
			"preview"				=> true,
			"full_width"			=> true,
			"or_fold"				=> array($hover	=> 'element_overlay_hover') ,
			"options"				=>  'background',
		]; 	
		
		$option["element_{$id}overlay_opacity"]=
		[
			"name"					=> __('Background Opacity','visual-builder'),
			"type"					=> "number" ,
			"range"					=> true,
			"min"					=> '0',
			"max"					=> '1',
			"step"					=> '0.01',
			"or_fold"				=>	array($hover => 'element_overlay_hover') ,
		]; 	
	}
 
 
	$option['element_overlay_transition']=
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"preview"				=> true,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',
     	"or_fold"					=> array('hover'	=> 'element_overlay_hover') ,
  	];
 
	 
	 
	$control['element_overlay']=$option;
	 return $control; 
}  
}
 