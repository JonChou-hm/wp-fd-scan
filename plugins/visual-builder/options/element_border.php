<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element Border Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_element_border_options' ) ) {
 add_filter('vb_control_options', 'vb_element_border_options');
function vb_element_border_options($control ) {
	
  	$option['hover_element_border']=
	[
 		"type"					=> "hover",
		"preview"				=> 	true,
 		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  								),	
	];				
 	
  	foreach (vb_hover_array() as $id =>$hover) {
		$option["element_{$id}border"]= [
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>true,
			"side_full_width" 	 		=>true,
 			"number_set"		 	=> true,
			"or_fold"				=>	array($hover => 'hover_element_border') ,
  			"options"				=>  'border',			
		]; 	
	   
		$option["element_{$id}shadow"]=[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width" 	 		=>true,
 			"number_set"		 	=> true,
			"or_fold"				=> array($hover	=> 'hover_element_border') ,

			"options"				=>  'shadow',			
		]; 	
	}
	

	$option['element_border_transition']=
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=>true,
		"min"					=> '0',
		"max"					=>'3000',
		"unit"					=>'ms',
		
		"step"					=>'100',	
	    "or_fold"				=>	array('hover' => 'hover_element_border') ,
 	]; 	
	
 
    
  	$option['element_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"		 			=> true,
		"number_set"		 	=> true,
 		"options"				=>  'radius',
	]; 	 
	
	 
	$control['element_border']=$option;
	
  	 return $control; 
} 
}

 
 
 
 