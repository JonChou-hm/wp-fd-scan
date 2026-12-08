<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav Social - Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/

	$option['nav_margin']=
		[
			"name"					=> __('Margin','visual-builder'),
			"type"					=> "multi_options" ,
			"side_full_width"		=> true,
			"name_bottom"		 	=> true,
			"flex"		 			=> true,
			"preview"				=> true,
			"number_set"				=> true,

 			"options"				=> 'padding' ,
  			"group"					=>  __('Layout','visual-builder'),
 					  
	]; 	  
 
	$option['nav_layout_width']= 
	[
		"name"					=> __('Width Layout','visual-builder'),
   		"type"					=> "radio",
   		"group"					=>  __('Layout','visual-builder'),
 		"preview"				=> true,
		"options"				=> array(
										"" =>__('Auto','visual-builder'),
 										"full" =>__('Full Width','visual-builder'),
									),
 	];   	
  	$option['nav_height_element']= 
	[
		"name"					=> __('Element Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"or_fold"				=> array('sub' => 'position'),
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	];  
	
	$option['nav_sticky_height_element']= 
	[
		"name"					=> __('Sticky Element Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"or_fold"				=> array('sub' => 'position'),
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 
	

 
	$option['nav_layout']= [
		"name"					=> __('Layout Position','visual-builder'),
   		"type"					=> "radio_image",
 		"preview"				=> true,
   		"or_fold"				=> array('sub' => 'position'),
  		"default"				=>  vb_header_default('social_nav_layout'),
   		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>  'nav_layout',
	];	
 	$option['nav_item_box']=
	[
		"name"					=> __('Box Layout','visual-builder'),
 		"type"					=> "radio_image",
   		"or_fold"				=> array('sub' => 'position'),		
  		"default"				=> vb_header_default('social_nav_item_box'),
		"group"					=> __('Layout','visual-builder'),
 		"preview"				=> true,
   		"options"				=> 	'nav_box'
	
	];	

	$option['nav_icon_box']=[
		"name"					=> __('Icon Box Layout','visual-builder'),
 		"type"					=> "radio_image",
 		"preview"				=> true,
   		"and_fold"				=> array('sub' => 'position','icon' => 'icon_type'),		
  		"default"				=> vb_header_default('social_nav_icon_box'),
		"group"					=> __('Layout','visual-builder'),
  		"preview"				=> true,
   		"options"				=> 	'nav_icon_box'
	];		
	
 