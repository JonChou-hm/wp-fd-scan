<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	tbox_view_all Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_meta_style_elementor' ) ) {
function vb_meta_style_elementor() {
	$elementor['meta_style_start']= 
	[
		"label"					=> __('Meta Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	  
	 	 
 		 
	$elementor['meta_space']=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-meta-sp',
	];
	
	$elementor['meta_align']=
	[
		"label"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> '--vb-meta-ag',
		
	];   
	 
	$elementor['meta_between']=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-meta-gap',
	];
	
	
	 $elementor['meta_color']= 
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
 		"css"					=> '--vb-meta-cr',
 	]; 
	 $elementor['meta_icon_color']= 
	[
		"label"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
 		"css"					=> '--vb-meta-icn-cr',
 	]; 
	  
	 $elementor['meta_author_color']= 
	[
		"label"					=> __('Author Color','visual-builder'),
		"type"					=> "color",
 		"css"					=> '--vb-meta-author-cr',
 	]; 
	 
  
 
	$elementor["meta_typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_elementor("meta","--vb-meta"),
		"preview"				=> true ,
 	];


	
 	$elementor["meta_typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_second_elementor("meta","--vb-meta"),
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
		"preview"				=> true,
	];
	
  	$elementor["meta_author_font_weight"]=
	[
		"label"					=> __('Author Font Weight','visual-builder'),
		"type"					=> "select" ,
 		"options"				=>	vb_font_weight_options([],'elementor'),
		"css"					=> "--vb-meta-author-fn-wt",
 	];
 
	$elementor['meta_icon_space']=
	[
		"label"					=> __('Icon Space','visual-builder'),
 		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-meta-icn-sp',
	];	
	
	
	$elementor['meta_icon_size']=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-meta-icn-sz',
	];	
	$elementor['meta_avatar_size']=
	[
		"label"					=> __('Author Image Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-meta-avatar-sz',
	];	
 	$elementor['meta_style_end']= 
	[
 		"type"					=> "section_end",
	];	
 	return $elementor;

} 
}