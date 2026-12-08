<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	icon Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_icon_style_elementor' ) ) {
function vb_icon_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	
	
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
 
	$elementor["{$prefix_id}size"]=
	[
		"label"					=> __('Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
 		"css"					=> "{$prefix_css}-sz",
 		"responsive"			=> true,
 		'range'					=> ['px' => ['max'  => 200 ]]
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
			"label"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
 			'default'		=> '',
	 		"css"					=> "{$prefix_css}{$css}-cr",
  		];


	 	$gradient="{$prefix_css}{$css}-bg-clip:text; ";
	 	$gradient.="{$prefix_css}{$css}-txt-fl:transparent; ";
		$gradient.="{$prefix_css}{$css}-bg-img:linear-gradient({{".$prefix_id."orientation.VALUE}},{{".$prefix_id.$id."color.VALUE}},{{".$prefix_id.$id."color_second.VALUE}});";
		

		$elementor["{$prefix_id}{$id}color_second"]=
		[
			"label"					=> __('Icon Gradient Color','visual-builder'),
			"type"					=> "color",
			'selectors' 			=> [
					
					'{{WRAPPER}} [class*="vb-el-"] *' => $gradient,
			]
	
  		]; 		
		


	$elementor["{$prefix_id}{$id}orientation"]=
	[
		'label'			=> __('Gradient Orientation','visual-builder'),
		'type'			=> 'select',
 		'default'		=> '90deg',
 		'selectors' 	=> ['',''],
 		'options' 		=> [
							'90deg' => '→', 
							'180deg' => '↓', 
							'-225deg' => '↘', 
							'45deg' => '↗', 
						 
 		]
	];	  	 

	  
    	$elementor["{$prefix_id}{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["{$prefix_id}tabs_end"]=["type"=> "tabs_end"];			
 
 
	$elementor["{$prefix_id}box"]=
	[
		"label"					=> __('Box Style','visual-builder'),
 		"type"					=> "select",
  		"default"				=> '',
   		"options"				=> array(
  										""			=> __('Default','visual-builder'),
										'none'		=>__('None','visual-builder'),
										'boxed'		=>__('Boxed','visual-builder'),
  		  							)	
	];	
 
	$box_mini=vb_box_mini_style_elementor("{$prefix_id}","{$prefix_css}");			
	unset($box_mini["{$prefix_id}padding"]);
 	
	$padding["{$prefix_id}padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
 		"css"					=> "{$prefix_css}-pd",
 		"responsive"			=> true,
 		'range'					=> ['px' => ['max'  => 200 ]]
	];
	$box_mini=vb_array_insert($box_mini,0, $padding);	
	
 	$elementor["{$prefix_id}box_style"]=
	[
		"label"					=> __('Box Style','visual-builder'),
		"type"					=> "toggle",
		"icon"					=> "vb_icn_style",
		'condition'				=>["{$prefix_id}box"=>"boxed"],
 		"options"				=> $box_mini,
	];
	  ; 
 	$elementor["{$prefix_id}style_end"]= 
	[
 		"type"					=> "section_end",
	];	
	
 	return $elementor;
}
}
 