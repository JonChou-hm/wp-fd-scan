<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	prefix Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_prefix_style_options' ) ) {
add_filter('vb_control_options', 'vb_prefix_style_options');
function vb_prefix_style_options($control ) {
 
  	$option[ "{{ID}}hover"]=
	[
 		"type"					=> "hover",
		"preview"				=> true,
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	
 
 	foreach (vb_hover_array() as $id =>$hover) {
		$option["{{ID}}{$id}color"]= 
		[
			"name"					=> "{{NAME}}",
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,
			"or_fold"				=> array($hover =>  "{{ID}}hover") ,
		]; 
	
		$option["{{ID}}icon_{$id}color"]= 
		[
			"name"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,
			"or_fold"				=> array($hover =>  "{{ID}}hover") ,
		];  
 
		$option["{{ID}}{$id}text_stroke"]=
		[
			"name"					=> __('Text Stroke','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
			"side_full_width"		=> true,
 			"options"				=> 'text_stroke',
  			"or_fold"				=>  array($hover	=>  "{{ID}}hover") ,
		]; 
		
		$option["{{ID}}{$id}text_shadow"]=
		[
			"name"					=> __('Text Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
			"side_full_width"		=> true,
 			"or_fold"				=> array($hover	=> "{{ID}}hover") ,
  			"options"				=>  'text_shadow',
		]; 
	  
  		$option["{{ID}}{$id}background"]= 
		[
			"name"					=> __('Background Color','visual-builder'),
			"type"					=> "gradient_color" ,
			"preview"		 		=>true,
			"color_picker"			=>true,
 			"or_fold"				=>	array( $hover=> "{{ID}}hover") ,
 		];			 
	  
		$option["{{ID}}{$id}border"]=
		[
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>  true,
			"number_set"		 	=> true,
			"side_full_width" 	 	=>  true,
 			"or_fold"				=>	array($hover => "{{ID}}hover") ,
			"options"				=>  'border',
		]; 	
	   
		$option["{{ID}}{$id}shadow"]=
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
 			"side_full_width"		=> true,
 			"or_fold"				=> array($hover => "{{ID}}hover") ,
   			"options"				=>  'shadow',
		]; 	
	}
 
	$option["{{ID}}transition"]= 
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=>true,
		"preview"				=>true,
		"min"					=> '0',
		"max"					=>'3000',
		"unit"					=>'ms',
		"step"					=>'100',
		"or_fold"				=>	array('hover' =>  "{{ID}}hover") ,
						
	]; 		
 
	$option["{{ID}}radius"]= 
	[
		"name"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
		"number_set"		  	=> true,
 		"options"				=> 'radius',
	]; 	
		   
	$control['prefix_style']=$option;
   	return $control; 
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	prefix Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_prefix_normal_style_options' ) ) {
add_filter('vb_control_options', 'vb_prefix_normal_style_options');
function vb_prefix_normal_style_options($control ) {
 
	
	$option["{{ID}}color"]= 
	[
		"name"					=> "{{NAME}}",
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
	]; 

	$option["{{ID}}icon_color"]= 
	[
		"name"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
	];  

	$option["{{ID}}text_stroke"]=
	[
		"name"					=> __('Text Stroke','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"number_set"			=> true,
		"side_full_width"		=> true,
		"options"				=> 'text_stroke',
  	]; 

	$option["{{ID}}text_shadow"]=
	[
		"name"					=> __('Text Shadow','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"number_set"			=> true,
 		"side_full_width"		=> true,
		"options"				=> 'text_shadow',
	]; 
  
  	$option["{{ID}}background"]= 
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "gradient_color" ,
		"preview"		 		=>true,
		"color_picker"			=>true,
 	];			 
	  
	$option["{{ID}}border"]=
	[
		"name"					=> __('Border','visual-builder'),
		"type"					=> "popover",
		"preview"				=>  true,
		"number_set"		 	=> true,
 		"side_full_width" 	 	=>  true,
		"options"				=>  'border',				
	]; 	
	   
	$option["{{ID}}shadow"]= 
	[
		"name"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"number_set"			=> true,
 		"side_full_width"		=> true,
		"options"				=> 'shadow',					
	]; 	

	$option["{{ID}}radius"]= 
	[
		"name"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
		"number_set"		 	=> true,
		"options"				=> 'radius',					
	]; 	 
		 
	$control['prefix_normal_style']=$option;
  	return  $control; 
}
}