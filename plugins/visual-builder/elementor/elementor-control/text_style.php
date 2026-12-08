<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Text Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_text_style_elementor' ) ) {
function vb_text_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	
	
 	$elementor["{$prefix_id}style_start"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
	];	
 	$elementor["{$prefix_id}style_heading"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "HEADING",
 	];	
  
 
	$elementor["{$prefix_id}space"]=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-sp",
	];
	$elementor["{$prefix_id}align"]=
	[ 
		"label"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
 		"responsive"			=> true,
		"options"				=>  vb_text_align_options([],'elementor'),
		"css"					=>  "{$prefix_css}-ag",
	];
				
	 
	$elementor["{$prefix_id}tabs_start"]=["type"=>"tabs_start"];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css = !empty($id) ? '-hv' : '';
		$elementor["{$prefix_id}{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
		];	
	 
 		$elementor["{$prefix_id}{$id}color"]=
		[
			"label"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "{$prefix_css}{$css}-cr",
  		]; 
	  
    	$elementor["{$prefix_id}{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["{$prefix_id}tabs_end"]=["type"=> "tabs_end"];			

  	$elementor["{$prefix_id}typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_elementor("{$prefix_id}", "{$prefix_css}"),
		"preview"				=> true,
	];
	
	
 	$elementor["{$prefix_id}typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_second_elementor("{$prefix_id}", "{$prefix_css}"),
		"preview"				=> true,
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
	];
 	$elementor["{$prefix_id}style_end"]= 
	[
 		"type"					=> "section_end",
	];	
	
 	return $elementor;
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Text Normal Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_text_normal_style_elementor' ) ) {
function vb_text_normal_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	
	
 	$elementor["{$prefix_id}style_start"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
	];	
 	$elementor["{$prefix_id}style_heading"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "HEADING",
 	];	
  
 
	$elementor["{$prefix_id}space"]=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-sp",
	];
	$elementor["{$prefix_id}align"]=
	[ 
		"label"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
 		"responsive"			=> true,
		"options"				=>  vb_text_align_options([],'elementor'),
		"css"					=>  "{$prefix_css}-ag",
	];
	 
	$elementor["{$prefix_id}color"]=
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$prefix_css}-cr",
	]; 
	  
 	$elementor["{$prefix_id}typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_elementor("{$prefix_id}", "{$prefix_css}"),
		"preview"				=> true,
	];
	
 	$elementor["{$prefix_id}typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_second_elementor("{$prefix_id}", "{$prefix_css}"),
		"preview"				=> true,
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
	];
	
	
 	$elementor["{$prefix_id}style_end"]= 
	[
 		"type"					=> "section_end",
	];	
	
 	return $elementor;
}
}
