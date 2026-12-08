<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_menu_box_style_options' ) ) {
add_filter('vb_control_options', 'vb_menu_box_style_options');
function vb_menu_box_style_options($control ) {
	
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option["{{ID}}box_width{$id}"]= 
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1500',
		"preview"				=> true,
		"responsive"			=> $responsive,
 	]; 
		 
	$option["{{ID}}box_padding{$id}"]=
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"preview"				 =>true,
		"side_full_width"		 =>true,
		"name_bottom"		 	=>true,
		"flex"		 		=>true,
		"number_set"				=>true,
		"responsive"			=> $responsive,
		"options"				=> 'padding' ,
		"size_picker"			=> "space_size",

	]; 	 
	}
	
	$option['{{ID}}box_background']= 
	[
		"name"					=>  __('Background Color','visual-builder'),
 		"type"					=> "color" ,
		"preview"				=>true,
		"color_picker"			=>true,
   
  	];			
	
 
  
 	$option['{{ID}}box_border']= 
	[
		"name"					=> __('Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"side_full_width" 	 		=>true,
		"options"				=>'border',
 	]; 	
  

  	
	$option['{{ID}}box_shadow']=
	[
		"name"					=> __('Box Shadow','visual-builder'),
  		"type"					=> "popover",
		"preview"		 		=>true,
		"side_full_width" 	 	=>true,
		"number_set"			=>true,
		
		"options"				=> 'shadow',
	]; 	
 
  	$option['{{ID}}box_radius']= 
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"				=>true,
		"side_full_width"		=>true,
		"name_bottom"		 	=>true,
		"number_set"			=>true,
 		"flex"		 			=>true,
		"options"				=> 'radius',
 	]; 	 
	
	
	$control['menu_box_style']=$option;
  	 return  $control; 
}
}