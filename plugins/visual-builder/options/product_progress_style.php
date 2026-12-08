<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_progress_style_options' ) ) {
add_filter('vb_control_options', 'vb_product_progress_style_options');
function vb_product_progress_style_options($control ) {
  
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}progress_space{$id}"]= 
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"size_picker"			=> "space_size",
			"responsive"			=> $responsive,
			"preview"				=>true,
  		];	 
	}
	$option["{{ID}}progress_layout"]= 
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "select",
  		"options"				=> [
									''				=> __('Default','visual-builder'),
									'layout_1'		=> __('Info in Top, Sold in First','visual-builder'),
									'layout_2'		=> __('Info in Top, Available in First','visual-builder'),
									'layout_3'		=> __('Info in Bottom, Sold in First','visual-builder'),
									'layout_4'		=> __('Info in Bottom, Available in First','visual-builder'),
									],
 	
 	]; 
  
	$option["{{ID}}progress_text_color"]= 
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=> true,
 	
 	]; 
	$option["{{ID}}progress_number_color"]= 
	[
		"name"					=> __('Number Color','visual-builder'),
		"type"					=> "color",
 		"color_picker"			=>true,
 		"preview"				=> true,
	]; 
 	 
	$option["{{ID}}progress_text_typography"]=
	 [
		"name"					=> __('Text Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typography',
  
   	];	 
 
	$option["{{ID}}progress_number_font_weight"]=
	 [
		"name"					=> __('Number Font Weight','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
  		"options"				=> 'font_weight',
	];	 	
	
	$option['progress_bar_heading']=
	[
		"name"					=> __('Progress Bar Style','visual-builder'),
   		"type"					=> "heading-mini",
   		"name_bold"					=>true,
		"separator"				=>'before',
  	 
	];

	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}progress_bar_space{$id}"]= 
		[
			"name"					=> __('Progress Bar Space','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"size_picker"			=> "space_size",
			"responsive"			=> $responsive,
			"preview"				=>true,
  		];	 
		
	}
	
  	$option['{{ID}}progress_bar_height']=
	[
		"name"					=> __('Height','visual-builder'),
		"type"					=> "number",
 		"unit"					=> 'px',
 		"range"					=>  true,
 		"max"					=>  '100', 
 		"step_%"				=>  1,
 		"preview"				=>true,
 		
   	];	
 	  
	
	$option["{{ID}}progress_bar_background"]=
	 [
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "color",
  		"preview"				=> true,
 		"color_picker"			=>true,		 
	];	 
	$option["{{ID}}progress_bar_fill_background"]=
	 [
		"name"					=> __('Fill Background Color','visual-builder'),
   		"type"					=> "gradient_color", 
  		"preview"				=> true,
 		"color_picker"			=>true,		
	];	 
		 	  
   	$option['{{ID}}progress_bar_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
 		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=>  'radius',
 	]; 	
	
	$control['product_progress_style']=$option;
  	 return $control; 
}
}