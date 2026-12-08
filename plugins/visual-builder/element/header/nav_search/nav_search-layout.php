<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav  - Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	
	$option['nav_margin']=
		[
			"name"					=> __('Margin','visual-builder'),
			"type"					=> "multi_options" ,
			"side_full_width"		=> true,
			"name_bottom"		 	=> true,
			"flex"			 		=> true,
			"preview"				=> true,
			"number_set"			=>true,
 			"options"				=> 'padding' ,
  			"group"					=>  __('Layout','visual-builder'),
 					  
	]; 	  
	
 
 
  	$option['nav_height_element']= 
	[
		"name"					=> __('Element Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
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
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 
 	
	$option['nav_layout']= [
		"name"					=> __('Layout Position','visual-builder'),
   		"type"					=> "radio_image",
 		"preview"				=> true,
   		"or_fold"				=> array('sub' => 'position'),
  		"default"				=>  vb_header_default('search_nav_layout'),
   		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>  'nav_layout',
	];	
 	$option['nav_item_box']=
	[
		"name"					=> __('Box Layout','visual-builder'),
 		"type"					=> "radio_image",
   		"or_fold"				=> array('sub' => 'position'),		
  		"default"				=> vb_header_default('search_nav_item_box'),
		"group"					=> __('Layout','visual-builder'),
 		"preview"				=> true,
   		"options"				=> 	'nav_box'
	
	];	

	$option['nav_icon_box']=[
		"name"					=> __('Icon Box Layout','visual-builder'),
 		"type"					=> "radio_image",
 		"preview"				=> true,
   		"and_fold"				=> array('sub' => 'position','icon' => 'icon_type'),		
  		"default"				=> vb_header_default('search_nav_icon_box'),
		"group"					=> __('Layout','visual-builder'),
  		"preview"				=> true,
   		"options"				=> 	'nav_icon_box'
	];		

/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			 Search - Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$option['search_layout']= 
	[
		"name"					=> __('Search Layout','visual-builder'),
   		"type"					=> "select",
 		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"options"				=> [
										'' =>__('Default','visual-builder'),
										'layout_1'	=> __('Category → Field → Button', 'visual-builder'),
										'layout_2'	=> __('Field → Category → Button', 'visual-builder'),
										'layout_3'	=> __('Button → Category → Field', 'visual-builder'),
										'layout_4'	=> __('Button → Field → Category', 'visual-builder'),
									],
 	]; 
	
	$option['search_width']= 
	[
		"name"					=> __('Search Width','visual-builder'),
   		"type"					=> "number",
		"unit"					=> '%',
		"range"					=> true,
		"max"					=> '100',
   		"or_fold"				=> array('desktop'=>'responsive'),
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 
 	$option['search_height']= 
	[
		"name"					=> __('Search Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"or_fold"				=> array('sub' => 'position'),
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	];  