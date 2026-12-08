<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Buttons Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_progress_style_elementor' ) ) {
function vb_product_progress_style_elementor() {
	  
	$elementor["progress_style_start"]= 
	[
		"label"					=>  __('Sales Progress Bar Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	
 	$elementor["progress_space"]=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "--vb-product-progress-sp",
	];
 
	$elementor["progress_layout"]= 
	[
		"label"					=> __('Layout','visual-builder'),
		"type"					=> "select",
  		"options"				=> [
									''				=> __('Default','visual-builder'),
									'layout_1'		=> __('Info in Top, Sold in First','visual-builder'),
									'layout_2'		=> __('Info in Top, Available in First','visual-builder'),
									'layout_3'		=> __('Info in Bottom, Sold in First','visual-builder'),
									'layout_4'		=> __('Info in Bottom, Available in First','visual-builder'),
									],
 	
 	]; 
	$elementor["progress_text_color"]= 
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"css"					=> '--vb-product-progress-txt-cr',
 	
 	]; 
	$elementor["progress_number_color"]= 
	[
		"label"					=> __('Number Color','visual-builder'),
		"type"					=> "color",
  		"preview"				=> true,
 		"css"					=> '--vb-product-progress-num-cr',
	]; 
	$elementor['progress_text_typography']=
	[
		"label"					=> __('Text Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> vb_typography_elementor('progress_text_typography','--vb-product-progress-txt'),
		"preview"				=> true,
  	];	 
	 
	$elementor["progress_number_font_weight"]=
	 [
		"label"					=> __('Number Font Weight','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
 		"options"				=> vb_font_weight_options([],true),
		"css"					=> '--vb-product-progress-num-fn-wt',
	];	  
	
 
	$elementor['product_bar_heading']=
	[
		"name"					=> __('Progress Bar Style','visual-builder'),
		"type"					=> "heading",
		'name_bold'				=> true,
		'separator'				=> 'before',
	];
	
	
	$elementor["progress_bar_space"]=
	[
		"label"					=> __('Progress Bar Space','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "--vb-product-progress-bar-sp",
	];
 	
	$elementor['progress_bar_height']=
	[
		"label"					=> __('Progress Bar Height','visual-builder'),
		"type"					=> "slider",
		"size_units"			=> ['px' ],
		"css"					=> "--vb-product-progress-bar-ht",
		'range'   				=> [
										'px' => [ 'min' => 0, 'max' => 100 ],
 									],
  	]; 	 
		
		 
	
	$elementor["progress_bar_background"]=
	 [
		"label"					=> __('Background Color','visual-builder'),
		"type"					=> "color",
  		"preview"				=> true,
		"css"					=> "--vb-product-progress-bar-bg",
	];	 
	$elementor["progress_bar_fill_background"]=
	 [
		"label"					=> __('Fill Background Color','visual-builder'),
   		"type"					=> "gradient_color", 
  		"preview"				=> true,
 		"css"					=> "--vb-product-progress-bar-fill-bg",
	];	 


	$elementor["progress_bar_radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "--vb-product-progress-bar-rd",
	]; 	 
 	$elementor["progress_style_end"]= 
	[
		"type"					=> "section_end",
	];		 
	
	
	return $elementor;
 }
}