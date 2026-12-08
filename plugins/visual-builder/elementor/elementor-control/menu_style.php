<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Text Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_menu_style_elementor' ) ) {
function vb_menu_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	
	$elementor["{$prefix_id}style_start"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
	];	
 
	$elementor["{$prefix_id}between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
 		"css"					=> "{$prefix_css}-gap",
	];
 
	$elementor["{$prefix_id}between_border"]=
	[
 		"label"					=>  __('Between Border','visual-builder'),
  		"type"					=> "popover",
		"options"				=>  vb_between_border_elementor("{$prefix_id}between_border","{$prefix_css}-bw"),
	];	
 	
	$elementor["{$prefix_id}padding"]=
	[
		"label"					=> __('Item Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
		"block"					=>	true,
		"size_units"			=> ['px','em' ,'%'],		
		"css"					=> "{$prefix_css}-item-pd",
	];

	 
/*************************************************************************************************************************************************************************
  																	Hover Tabs Start
 **************************************************************************************************************************************************************************/  
	$elementor["{$prefix_id}tabs_start"]=["type"=>"tabs_start"];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css=!empty($id)?"-hv":"";
		$elementor["{$prefix_id}{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
		];	
 		/*****************************************************************  Hover Tab  Start  ************************************************************************************/  	
	 


	 	 
		$elementor["{$prefix_id}icon_{$id}color"]= 
		[
			"label"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-icn{$css}-cr",

		]; 	
		
		$elementor["{$prefix_id}label_{$id}color"]= 
		[
			"label"					=> __('Label Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-lab{$css}-cr",

		]; 	
		
			
		$elementor["{$prefix_id}description_{$id}color"]= 
		[
			"label"					=> __('Description Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-des{$css}-cr",

		]; 		
		$elementor["{$prefix_id}pointer_{$id}color"]= 
		[
			"label"					=> __('Pointer Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-pot{$css}-cr",

		]; 		
		$elementor["{$prefix_id}primary_{$id}background"]= 
		[
			"label"					=> __('Tag Background Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-primary{$css}-bg",

		]; 		
			
		$elementor["{$prefix_id}primary_{$id}color"]= 
		[
			"label"					=> __('Tag Text Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-primary{$css}-cr",

		]; 	 
			
		

  		/*****************************************************************  Hover Tab  END  ************************************************************************************/  	
    		$elementor["{$prefix_id}{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["{$prefix_id}tabs_end"]=["type"=> "tabs_end"];			
/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 **************************************************************************************************************************************************************************/  

	$elementor["{$prefix_id}typography_heading"]= 
	[
		"label"					=>  __('Typography','visual-builder'),
		"type"					=> "heading",
		'name_bold'				=> true,
		'separator'				=> 'before',
 	];	
  
 
	$elementor["{$prefix_id}icon_size"]=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['em', 'px'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sz",
	];	
	


	$elementor["{$prefix_id}label_typography"]=
	[
		"label"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> vb_typography_elementor("{$prefix_id}label_typography","{$prefix_css}-lab"),
		"preview"				=> true,
  
  	];	  
	

	$elementor["{$prefix_id}description_typography"]=
	[
		"label"					=> __('Description Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> vb_typography_elementor("{$prefix_id}description_typography","{$prefix_css}-des"),
		"preview"				=> true,
  
  	];	  	

	
	$elementor["{$prefix_id}pointer_size"]=
	[
		"label"					=> __('Pointer Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-pot-sz",
	];	
	

 	$elementor["{$prefix_id}style_end"]= 
	[
 		"type"					=> "section_end",
	];	 
	return $elementor;
	
}
}
