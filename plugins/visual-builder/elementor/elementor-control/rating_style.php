<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Rating Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_rating_style_elementor' ) ) {
function vb_rating_style_elementor() {
	$elementor['rating_style_start']= 
	[
		"label"					=> __('Rating Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	 
 	$elementor["rating_position"]=
	[
		"label"					=> __('Rating Position','visual-builder'),
		"type"					=> "radio",
		"options"				=> array(
										''				=>__('Default','visual-builder'),
										'details'		=>__('Details','visual-builder'),
										'title'			=>__('Title','visual-builder'),
										'before-price'	=>__('Before Price','visual-builder'),
										'after-price'	=>__('After Price','visual-builder'),
										'before-meta'	=>__('Before Meta','visual-builder'),
										'after-meta'	=>__('After Meta','visual-builder'),
 									), 
	];
 	
	
 	$elementor["rating_layout"]=
	[
		"label"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"options"				=> [
										''				=>__('Default','visual-builder'),
										'layout_1'		=>__('5 Star and Text','visual-builder'),
										'layout_2'		=>__('1 Star and Number and Text','visual-builder'),
										'layout_3'		=>__('Only 5 Star','visual-builder'),
										'layout_4'		=>__('Only 1 Star and Number ','visual-builder'),
  									]
 
   	];	
 		 
	$elementor['rating_space']=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
  		"condition"				=> ['rating_position'=>["details"]],
 		"css"					=> '--vb-rating-sp',
	];
	$elementor['rating_align']=
	[
		"label"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> '--vb-rating-ag',
		
	];   
	 
	$elementor['rating_between']=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-rating-gap',
	];
	$rating_style['rating_star_size']=
	[
		"label"					=> __('Star Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-rating-star-sz',
	];
	  
	$rating_style['rating_star_size_second']=
	[
		"label"					=> __('Star Size','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
 		'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> "--vb-rating-star-sz:{{SIZE}}{{UNIT}};",
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'					=> "--vb-rating-star-sz:{{SIZE}}{{UNIT}};",
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'   => "--vb-rating-star-sz:{{SIZE}}{{UNIT}};",
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'   => "--vb-rating-star-sz:{{SIZE}}{{UNIT}};",
		]			
 	];
	  	  
	  
	  
	$rating_style['rating_star_color']=
	[
		"label"					=> __('Star Color','visual-builder'),
		"type"					=> "color" ,
  		"separator"				 =>  'before',
		 "css"					=> '--vb-rating-star-cr',
	];

	$rating_style['rating_star_empty_color']=
	[
		"label"					=> __('Star Empty Color','visual-builder'),
		"type"					=> "color" ,
  		"condition"				=> ['rating_layout'=>["layout_1","layout_3"]],
  		"css"					=> '--vb-rating-star-empty-cr',
	];
	   
	$elementor["rating_star_style"]= 
	[
		"label"					=> __('Rating Star Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
   		"options"				=>$rating_style,
 		
   	];	 
	$rating_test_style["rating_number_color"]= 
	[
		"label"					=> __('Rating Nubmer Color','visual-builder'),
		"type"					=> "color",
		"css"					=> '--vb-rating-num-cr',
	]; 
	$rating_test_style["rating_number_font_weight"]=
	 [
		"label"					=> __('Rating Number Font Weight','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
 		"options"				=> vb_font_weight_options([],true),
		"css"					=> '--vb-rating-num-fn-wt',
	];	 
 
	 $rating_test_style["rating_text_tabs_start"]=["type"=>"tabs_start"];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css = !empty($id) ? '-hv' : '';
		$rating_test_style["rating_text{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
		];	
	 
 		$rating_test_style["rating_text{$id}color"]=
		[
			"label"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-rating{$css}-cr",
  		]; 
	  
    	$rating_test_style["rating_text{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$rating_test_style["rating_text_tabs_end"]=["type"=> "tabs_end"];			
	
	$rating_test_style["rating_text_typography"]=
	[
		"label"					=> __('Rating Text Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_elementor("rating_text","--vb-rating"),
		"preview"				=> true,
  	];
   
   
	$rating_test_style["rating_text_typography_second"]=
	[
		"label"					=> __('Rating Text Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_second_elementor("rating_text","--vb-rating"),
		"preview"				=> true,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
  	];
 	   
	$elementor["rating_text_style"]= 
	[
		"label"					=> __('Rating Text Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
   		"options"				=>$rating_test_style,
		"condition"				=>['rating_layout'=>['layout_1','layout_2','layout_4']],
 	];	 
	 
 	$elementor['rating_style_end']= 
	[
 		"type"					=> "section_end",
	];	
	
	return $elementor;
}
}