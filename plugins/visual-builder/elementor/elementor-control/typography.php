<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Typography Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_typography_elementor' ) ) {
function vb_typography_elementor($prefix_id='',$prefix_css='') {
	$elementor=[];
	$elementor["{$prefix_id}_font_size"]=
	[
		'label'					=> __('Font Size', 'visual-builder'),
		'size_units' 			=> ['px', 'em', 'rem'],
		'type'					=> "slider",
   		'responsive'			=> true,
		'default' 				=> ['size' => ''],
		'css'					=> "{$prefix_css}-fn-sz",
   	];	 
	
	$elementor["{$prefix_id}_line_height"]=
	[
		'label'					=> __('Line Height', 'visual-builder'),
		'size_units' 			=> ['em', 'px'],
		'type'					=> "slider",
   		'responsive'			=> true,
		'default' 				=> ['size' => ''],
		'css'					=> "{$prefix_css}-li-ht",
   	];	 
	
	$elementor["{$prefix_id}_font_weight"]=
	[
		'label'					=>  __('Font Weight', 'visual-builder'),
 		'type'					=> "select",
 		'options' 				=>  vb_font_weight_options([],'elementor'),
		'css'					=> "{$prefix_css}-fn-wt",
   	];	 
	
	$elementor["{$prefix_id}_text_transform"]=
	[
		'label'					=>  __('Text Transform', 'visual-builder'),
 		'type'					=> "select",
 		'options' 				=>  vb_text_transform_options([],'elementor'),
		'css'					=> "{$prefix_css}-txt-tf",
   	];	 
	
	$elementor["{$prefix_id}_font_style"]=
	[
		'label'					=>  __('Font Style', 'visual-builder'),
 		'type'					=> "select",
 		'options' 				=>  vb_font_style_options([],'elementor'),
		'css'					=> "{$prefix_css}-fn-st",
   	];	  
	
	$elementor["{$prefix_id}_text_decoration"]=
	[
		"label"					=> __('Text Decoration','visual-builder'),
 		"type"					=> "select",
		"options"				=>  vb_text_decoration_options([],'elementor'),
		'css'					=> "{$prefix_css}-txt-dec",
 	];	
	return $elementor;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Typography Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_typography_second_elementor' ) ) {
function vb_typography_second_elementor($prefix_id='',$prefix_css='') {
	$elementor=[];
	$elementor["{$prefix_id}_second_font_size"]=
	[
		'label'					=> __('Font Size', 'visual-builder'),
		'size_units' 			=> ['px', 'em', 'rem'],
		'type'					=> "slider",
   		'responsive'			=> true,
		'default' 				=> ['size' => ''],
   	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> "{$prefix_css}-fn-sz:{{SIZE}}{{UNIT}};",
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'					=> "{$prefix_css}-fn-sz:{{SIZE}}{{UNIT}};",
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'   => "{$prefix_css}-fn-sz:{{SIZE}}{{UNIT}};",
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'   => "{$prefix_css}-fn-sz:{{SIZE}}{{UNIT}};",
		]	
   	];	 
	
	$elementor["{$prefix_id}_second_line_height"]=
	[
		'label'					=> __('Line Height', 'visual-builder'),
		'size_units' 			=> ['em', 'px'],
		'type'					=> "slider",
   		'responsive'			=> true,
		'default' 				=> ['size' => ''],
   	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> "{$prefix_css}-li-ht:{{SIZE}}{{UNIT}};",
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'					=> "{$prefix_css}-li-ht:{{SIZE}}{{UNIT}};",
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'   => "{$prefix_css}-li-ht:{{SIZE}}{{UNIT}};",
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'   => "{$prefix_css}-li-ht:{{SIZE}}{{UNIT}};",
		]	
   	];	 
	
	$elementor["{$prefix_id}_second_font_weight"]=
	[
		'label'					=>  __('Font Weight', 'visual-builder'),
 		'type'					=> "select",
 		'options' 				=>  vb_font_weight_options([],'elementor'),
		'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> "{$prefix_css}-fn-wt:{{VALUE}};",
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'					=> "{$prefix_css}-fn-wt:{{VALUE}};",
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'   => "{$prefix_css}-fn-wt:{{VALUE}};",
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'   => "{$prefix_css}-fn-wt:{{VALUE}};",
		]		
   	];	 
	
	$elementor["{$prefix_id}_second_text_transform"]=
	[
		'label'					=>  __('Text Transform', 'visual-builder'),
 		'type'					=> "select",
 		'options' 				=>  vb_text_transform_options([],'elementor'),
		'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> "{$prefix_css}-txt-tf:{{VALUE}};",
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'					=> "{$prefix_css}-txt-tf:{{VALUE}};",
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'   => "{$prefix_css}-txt-tf:{{VALUE}};",
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'   => "{$prefix_css}-txt-tf:{{VALUE}};",
		]	
    	];	 
	
	$elementor["{$prefix_id}_second_font_style"]=
	[
		'label'					=>  __('Font Style', 'visual-builder'),
 		'type'					=> "select",
 		'options' 				=>  vb_font_style_options([],'elementor'),
 		'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> "{$prefix_css}-fn-st:{{VALUE}};",
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'					=> "{$prefix_css}-fn-st:{{VALUE}};",
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'   => "{$prefix_css}-fn-st:{{VALUE}};",
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'   => "{$prefix_css}-fn-st:{{VALUE}};",
		]	
   	];	  
	
	$elementor["{$prefix_id}_second_text_decoration"]=
	[
		"label"					=> __('Text Decoration','visual-builder'),
 		"type"					=> "select",
		"options"				=>  vb_text_decoration_options([],'elementor'),
		'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> "{$prefix_css}-txt-dec:{{VALUE}};",
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'					=> "{$prefix_css}-txt-dec:{{VALUE}};",
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'   => "{$prefix_css}-txt-dec:{{VALUE}};",
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'   => "{$prefix_css}-txt-dec:{{VALUE}};",
		]	
 	];	
	return $elementor;
}
}
