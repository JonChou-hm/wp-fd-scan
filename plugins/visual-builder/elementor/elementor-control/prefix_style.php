<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Prefix Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_prefix_style_elementor' ) ) {
function vb_prefix_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
 
/*************************************************************************************************************************************************************************
  																	Hover Tabs Start
 **************************************************************************************************************************************************************************/  
	$elementor["{$prefix_id}tabs_start"]=["type"=>"tabs_start"];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css=!empty($id)?'-hv':'';
		$elementor["{$prefix_id}{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
		];	
 		/*****************************************************************  Hover Tab  Start  ************************************************************************************/  	
	 
 		$elementor["{$prefix_id}{$id}color"]=
		[
			"label"					=> "{$prefix_label}",
			"type"					=> "color",
			"css"					=> "{$prefix_css}{$css}-cr",
  		]; 
	 
		$elementor["{$prefix_id}icon_{$id}color"]= 
		[
			"label"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-icn{$css}-cr",

		]; 	
		  
		$elementor["{$prefix_id}{$id}background"]=
		[
			"label"					=> __('Background Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "{$prefix_css}{$css}-bg",
  		]; 
	
		$elementor["{$prefix_id}{$id}border"]=
		[
			"label"					=> __('Border','visual-builder'),
			"type"					=> "popover" ,
 			"options"				=>	vb_border_elementor("{$prefix_id}{$id}border","{$prefix_css}{$css}"),
			"preview"				=> true,
		];
		
		$elementor["{$prefix_id}{$id}shadow"]=
		[
			"label"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover" ,
 			"options"				=>	vb_shadow_elementor("{$prefix_id}{$id}shadow","{$prefix_css}{$css}"),
			"preview"				=> true,
		];

  		/*****************************************************************  Hover Tab  END  ************************************************************************************/  	
    	$elementor["{$prefix_id}{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["{$prefix_id}tabs_end"]=["type"=> "tabs_end"];			
/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 **************************************************************************************************************************************************************************/  

	$elementor["{$prefix_id}radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "{$prefix_css}-rd",
	];
 
   	 
	return 	$elementor;
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Prefix Normal Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_prefix_normal_style_elementor' ) ) {
function vb_prefix_normal_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
 
	$elementor["{$prefix_id}color"]=
	[
		"label"					=> "{$prefix_label}",
		"type"					=> "color",
		"css"					=> "{$prefix_css}-cr",
	]; 
	 
	$elementor["{$prefix_id}icon_color"]= 
	[
		"label"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$prefix_css}-icn-cr",
 	]; 	
		   
	$elementor["{$prefix_id}background"]=
	[
		"label"					=> __('Background Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$prefix_css}-bg",
	];  
		
	$elementor["{$prefix_id}border"]=
	[
		"label"					=> __('Border','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_border_elementor("{$prefix_id}border","{$prefix_css}"),
		"preview"				=> true ,
	];
		
	$elementor["{$prefix_id}shadow"]=
	[
		"label"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_shadow_elementor("{$prefix_id}shadow" ,"{$prefix_css}"),
		"preview"				=> true ,
	];
	

	$elementor["{$prefix_id}radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "{$prefix_css}-rd",
	];
 
	return 	$elementor;
}
}
