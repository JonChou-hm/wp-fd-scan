<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_button_style_elementor' ) ) {
function vb_button_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	$elementor["{$prefix_id}style_start"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	 
	$elementor["{$prefix_id}style_heading"]=
	[
		"label"					=> "{$prefix_label}",
   		"type"					=> "heading",
   	 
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
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> "{$prefix_css}-ag",
		
	];
 	 
 
	$elementor["{$prefix_id}between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
 		"css"					=> "{$prefix_css}-gap",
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
	 
 		$elementor["{$prefix_id}{$id}color"]=
		[
			"label"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "{$prefix_css}{$css}-cr",
  		]; 
	 
		$elementor["{$prefix_id}icon_{$id}color"]= 
		[
			"label"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
 			"css"					=> "{$prefix_css}-icn{$css}-cr",

		]; 	
		   
  		/*****************************************************************  Hover Tab  END  ************************************************************************************/  	
    		$elementor["{$prefix_id}{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["{$prefix_id}tabs_end"]=["type"=> "tabs_end"];			
/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 **************************************************************************************************************************************************************************/  
 
 
	$elementor["{$prefix_id}typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_elementor("{$prefix_id}","{$prefix_css}"),
 		"preview"				=>true,
	];
	
 	$elementor["{$prefix_id}typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_second_elementor("{$prefix_id}", "{$prefix_css}"),
		"preview"				=> true,
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
	];
	
	$elementor["{$prefix_id}icon_space"]=
	[
		"label"					=> __('Icon Space','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sp",
	];	
	
	
	$elementor["{$prefix_id}icon_size"]=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sz",
	];	
	 	
				
	$elementor["{$prefix_id}box_style"]=
	[
		"label"					=> __('Box Style','visual-builder'),
 		"type"					=> "toggle",
  		"icon"					=> 'vb_icn_style',
		"options"				=> vb_box_mini_style_elementor("{$prefix_id}","{$prefix_css}",'_box_style')
	];	
	
  
 	$elementor["{$prefix_id}style_end"]= 
	[
		"type"					=> "section_end",
	];		 
	return 	$elementor;
   
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_button_normal_style_elementor' ) ) {
function vb_button_normal_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	$elementor["{$prefix_id}style_start"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	 
	$elementor["{$prefix_id}style_heading"]=
	[
		"label"					=> "{$prefix_label}",
   		"type"					=> "heading",
   	 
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
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> "{$prefix_css}-ag",
		
	];
 	 
 
	$elementor["{$prefix_id}between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"css"					=> "{$prefix_css}-gap",
	];
	 
 
	$elementor["{$prefix_id}color"]=
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$prefix_css}-cr",
	]; 
	 
	$elementor["{$prefix_id}icon_color"]= 
	[
		"label"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$prefix_css}-icn-cr",
 	]; 	
		   
	 
	$elementor["{$prefix_id}typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_elementor("{$prefix_id}","{$prefix_css}"),
 		"preview"				=>true,
	];
	
 	$elementor["{$prefix_id}typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_second_elementor("{$prefix_id}", "{$prefix_css}"),
		"preview"				=> true,
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
	];
	

	$elementor["{$prefix_id}icon_space"]=
	[
		"label"					=> __('Icon Space','visual-builder'),
 		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sp",
	];	
	
	
	$elementor["{$prefix_id}icon_size"]=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sz",
	];	 
				
	$elementor["{$prefix_id}box_style"]=
	[
		"label"					=> __('Box Style','visual-builder'),
 		"type"					=> "toggle",
  		"icon"					=> 'vb_icn_style',
		"options"				=> vb_box_normal_mini_style_elementor("{$prefix_css}","{$prefix_css}")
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
 																	Button Height Style elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_button_height_style_elementor' ) ) {
function vb_button_height_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	$elementor["{$prefix_id}style_start"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	 
	$elementor["{$prefix_id}style_heading"]=
	[
		"label"					=> "{$prefix_label}",
   		"type"					=> "heading",
   	 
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
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> "{$prefix_css}-ag",
		
	];
 	 
 
	$elementor["{$prefix_id}between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"css"					=> "{$prefix_css}-gap",
	];
	$elementor["{$prefix_id}height"]=
	[
		"label"					=> __('Height','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-ht",
	];
	
	$elementor["{$prefix_id}padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "slider" ,
		"size_units"			=> ['px','em' ,'%'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-pd",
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
	 
 		$elementor["{$prefix_id}{$id}color"]=
		[
			"label"					=> __('Text Color','visual-builder'),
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
 			"options"				=>	vb_border_elementor("{$prefix_id}{$id}border", "{$prefix_css}{$css}"),
			"preview"				=> true,
		];
		
		$elementor["{$prefix_id}{$id}shadow"]=
		[
			"label"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover" ,
 			"options"				=>	vb_shadow_elementor("{$prefix_id}{$id}shadow", "{$prefix_css}{$css}"),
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
 
 
	$elementor["{$prefix_id}typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_elementor("{$prefix_id}","{$prefix_css}"),
 		"preview"				=>true,
	];
	
 	$elementor["{$prefix_id}typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_second_elementor("{$prefix_id}", "{$prefix_css}"),
		"preview"				=> true,
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
	];
	
	$elementor["{$prefix_id}icon_space"]=
	[
		"label"					=> __('Icon Space','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sp",
	];	
	
	
	$elementor["{$prefix_id}icon_size"]=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sz",
	];	
	
 	$elementor["{$prefix_id}style_end"]= 
	[
		"type"					=> "section_end",
	];		 
	return 	$elementor;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Hight Normal Style elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************  */
if( ! function_exists( 'vb_button_height_normal_style_elementor' ) ) {
function vb_button_height_normal_style_elementor($prefix_label='',$prefix_id='',$prefix_css='') {
	$elementor["{$prefix_id}style_start"]= 
	[
		"label"					=>  "{$prefix_label}",
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	 
	$elementor["{$prefix_id}style_heading"]=
	[
		"label"					=> "{$prefix_label}",
   		"type"					=> "heading",
   	 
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
 		"responsive"			=>	true,
		"options"				=>  vb_align_options([],'elementor'), 
		"css"					=> "{$prefix_css}-ag",
		
	];
 	 
 
	$elementor["{$prefix_id}between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"css"					=> "{$prefix_css}-gap",
	];
	$elementor["{$prefix_id}height"]=
	[
		"label"					=> __('Height','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-ht",
	];
	
	$elementor["{$prefix_id}padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "slider" ,
		"size_units"			=> ['px','em' ,'%'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-pd",
	];
	$elementor["{$prefix_id}color"]=
	[
		"label"					=> __('Text Color','visual-builder'),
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
		"preview"					=> true,
	];
		
	$elementor["{$prefix_id}shadow"]=
	[
		"label"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_shadow_elementor("{$prefix_id}shadow","{$prefix_css}"),
		"preview"					=> true,
	];
  

	$elementor["{$prefix_id}radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "{$prefix_css}-rd",
	];
 
 
	$elementor["{$prefix_id}typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_elementor("{$prefix_id}","{$prefix_css}"),
 		"preview"				=>true,
	];
 
	
 	$elementor["{$prefix_id}typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
 		"options"				=> vb_typography_second_elementor("{$prefix_id}", "{$prefix_css}"),
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
		"preview"				=> true,
		
	];
	
	$elementor["{$prefix_id}icon_space"]=
	[
		"label"					=> __('Icon Space','visual-builder'),

		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sp",
	];	
	
	
	$elementor["{$prefix_id}icon_size"]=
	[
		"label"					=> __('Icon Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "{$prefix_css}-icn-sz",
	];	
	
 	$elementor["{$prefix_id}style_end"]= 
	[
		"type"					=> "section_end",
	];		 
	
	return $elementor;
}
}