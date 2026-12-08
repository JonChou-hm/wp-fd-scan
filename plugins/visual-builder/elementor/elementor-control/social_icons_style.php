<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Social Icons
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_social_icons_style_elementor' ) ) {
function vb_social_icons_style_elementor() {
	$elementor=array();
	
	$elementor['social_icons_style_start']= 
	[
		"label"					=> __('Social Icons Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,

	];	
 
 
	$elementor["social_align"]=
	[
		"label"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> "--vb-scl-ag",
		
	];	
	
	$elementor['social_between']=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider",
  		"size_units"			=> ['px','em' ],
 		"responsive"			=>true,
 		"css"					=> '--vb-scl-gap',
	];	
 		 
 
	$elementor['social_size']=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider",
  		"size_units"			=> ['px','em' ],
 		"responsive"			=>true,
 		"css"					=> '--vb-scl-sz',
	];	
 		 
 
 	$elementor['social_padding']=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "slider",
  		"size_units"			=> ['px','em','%' ],
 		"responsive"			=>true,
 		"css"					=> '--vb-scl-pd',
	];	
 		 
    
	  
	
 	$elementor['social_style']=
	[
  		"label"					=>  __('Social Icons Style','visual-builder'),		
  		"type"					=> 	'select',
  		"default"				=> 	'main',
  		"options"				=> 	array(
										'main'	=>__('Main Color','visual-builder'),
										'custom'	=>__('Custom Color','visual-builder'),
 									),
  	];	
	
	
	
	 

 
 
 	$social_style=vb_prefix_style_elementor(__('Icon Style','visual-builder'),'social_','--vb-scl');
  	unset($social_style["social_icon_color"]);
	unset($social_style["social_icon_hover_color"]);
	$social_style['social_tabs_start']["condition"]= ["social_style" => "custom"];	
 	$elementor=array_replace($elementor,$social_style); 	
	
  

	
	$elementor["social_radius"]=
	[
		"label"					=> __('Social Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "--vb-scl-rd",
	];
   	$elementor['social_radius_style_end']= 
	[
 		"type"					=> "section_end",
	];	
	return $elementor;
 
}
}
 