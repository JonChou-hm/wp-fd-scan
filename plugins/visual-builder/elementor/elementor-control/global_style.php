<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_global_style_elementor' ) ) {
function vb_global_style_elementor() {
	$elementor["global_style_start"]= 
	[
		"label"					=>  __('Global Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_ADVANCED,
  	];	
	 
 
/*************************************************************************************************************************************************************************
  																	Hover Tabs Start
 **************************************************************************************************************************************************************************/  
	$elementor["global_tabs_start"]=["type"=>"tabs_start"];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css=!empty($id)?"-hv":"";
		$elementor["global_{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
			
		];	
 		/*****************************************************************  Hover Tab  Start  ************************************************************************************/  	
	 
 		$elementor["global_primary_{$id}background"]=
		[
			"label"					=>__('Primary Background Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-global-primary{$css}-bg",
  		]; 
	 
		$elementor["global_primary_{$id}color"]= 
		[
			"label"					=> __('Primary Text Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "--vb-global-primary{$css}-cr",

		]; 	
		$elementor["global_link_{$id}color"]= 
		[
			"label"					=> __('Link Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "--vb-global-lk{$css}-cr",

		]; 	
  		/*****************************************************************  Hover Tab  END  ************************************************************************************/  	
    		$elementor["global_{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["global_tabs_end"]=["type"=> "tabs_end"];			
/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 **************************************************************************************************************************************************************************/  
 
  
		
	$elementor["global_title_color"]= 
	[
		"label"					=> __('Title Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"css"					=> "--vb-global-tl-cr",
 	]; 
	
	
	$elementor["global_color"]= 
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
 		"css"					=> "--vb-global-cr",
  	];  
	$elementor["global_excerpt_color"]= 
	[
		"label"					=> __('Excerpt Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"css"					=> "--vb-global-ex-cr",
  	];  
	
	 
	$elementor["global_highlight_color"]= 
	[
		"label"					=> __('Highlight Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"css"					=> "--vb-global-hl-cr",
  	];  	
	$elementor["global_grey_color"]= 
	[
		"label"					=> __('Grey Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"css"					=> "--vb-global-gry-cr",
  	]; 
		
	$elementor["global_grey_background"]= 
	[
		"label"					=> __('Grey Background Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"css"					=> "--vb-global-gry-bg",
  	]; 
		
		
	$elementor["global_border_color"]= 
	[
		"label"					=> __('Border Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"css"					=> "--vb-global-br-cr",
  	]; 
				

 
    
  
  
	$elementor["global_radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "--vb-global-rd",
	];
	
	$elementor["global_radius"]=
	[
		"label"					=> __('Button Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "--vb-global-btn-rd",
	];	
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  


	$elementor['global_box_style_heading']=
	[
		"label"					=> __('Box Style','visual-builder'),
		"type"					=> "heading",
		'name_bold'				=> true,
		'separator'				=> 'before',
	];
	$globa_box =vb_box_mini_style_elementor('global_box_','--vb-global-box');
	 unset($globa_box['global_box_radius']);
   	$elementor=array_replace($elementor,$globa_box);

 
				
 
 	$elementor["global_style_end"]= 
	[
		"type"					=> "section_end",
	];		 
	return 	$elementor;
   
}
}
  