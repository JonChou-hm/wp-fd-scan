<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Stock Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_stock_style_elementor' ) ) {
function vb_stock_style_elementor() {
	$elementor['stock_style_start']= 
	[
		"label"					=>  __('Stock Style','visual-builder'),
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
 		"type"					=> "section_start",


  	];	
	$elementor["stock_position"]=
	[
		"label"					=> __('Stock Status Position','visual-builder'),
		"type"					=> "radio",
 		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"image"				=> __('Image','visual-builder'),
  										"details"			=> __('Details','visual-builder'),
										
   			),
	];
	$elementor["stock_position_second"]=
	[
		"label"					=> __('Stock Status Position','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "radio",
 		'condition'				=> ['layout!' =>["start","top","end","center"]],		
 		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"hide"				=> __('Hide','visual-builder'),
										"image"				=> __('Image','visual-builder'),
  										"details"			=> __('Details','visual-builder'),
										
   			),
	];	
	$elementor["stock_icon_type"]=
	[
		"label"					=> __('Stock Status Icon','visual-builder'),
		"type"					=> "radio",
 
		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"none"			=> __('Hide','visual-builder'),
  										"icon"			=> __('Icon','visual-builder'),
										
   			),
	];	
	
	$elementor['stock_space']=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"condition"			=> ['stock_position'=>["details"]],

		"css"					=> '--vb-stock-sp',
	];
	
	$elementor['stock_align']=
	[
		"label"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> '--vb-stock-ag',
		
	];   
 
	/*************************************************************************************************************************************************************************
  																	Main Color
	 **************************************************************************************************************************************************************************/ 
 
	 
	 
	$elementor['stock_color']= 
	[
		"label"					=> __('Stock Color','visual-builder'),
		"type"					=> "color",
		"css"					=> '--vb-stock-cr',
 	]; 
	$elementor['instock_color']= 
	[
		"label"					=> __('in Stock Color','visual-builder'),
		"type"					=> "color",
		"css"					=> '--vb-instock-cr',
 	]; 
	$elementor['outofstock_color']=
	[
		"label"					=> __('Out of Stock Color','visual-builder'),
   		"type"					=> "color",
		"css"					=> '--vb-outofstock-cr',
  
  	];	
	$elementor['backorder_color']=
	[
		"label"					=> __('BackOrder Color','visual-builder'),
   		"type"					=> "color",
		"css"					=> '--vb-backorder-cr',
  	];	
	 
	 
  	$elementor["stock_typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_elementor("stock", "--vb-stock"),
		"preview"				=> true,
	];
	
	$elementor["stock_typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover" ,
 		"preview"				=> true,
 		"options"				=> vb_typography_second_elementor("stock", "--vb-stock"),
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
	];
	$elementor['stock_icon_space']=
	[
		"label"					=> __('Icon Space','visual-builder'),
 		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-stock-icn-sp',
 		'condition'				=> ['stock_icon_type' => "icon"],		
	];	
	
	
	$elementor['stock_icon_size']=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-stock-icn-sz',
 		'condition'				=> ['stock_icon_type' => "icon"],		
	];
  	$stock_box_style= vb_box_normal_mini_style_elementor('stock_','--vb-stock');
	unset($stock_box_style['stock_shadow']);
	unset($stock_box_style['stock_border']);
 	$elementor['stock_box_style']=
	[
		"label"					=> __('Box Style','visual-builder'),
		"type"					=> "toggle",
		"icon"					=> "vb_icn_style",
  		"options"				=> $stock_box_style,
		"condition"			=> ['stock_position'=>["image"]],
	];
	  ; 
  	  
	$elementor['stock_style_end']= 
	[
 		"type"					=> "section_end",
  		
  	];	
	 
	return $elementor;
}
}
 