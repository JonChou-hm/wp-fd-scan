<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	stock Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_stock_style_options' ) ) {
add_filter('vb_control_options', 'vb_stock_style_options');
function vb_stock_style_options($control) {
	 

	$option["{{ID}}stock_style_heading"]=
	[
		"name"					=> "{{NAME}}",
 		"type"					=> "heading",
 
	];	 
	 	
	$option["{{ID}}stock_position"]=
	[
		"name"					=> __('Stock Status Position','visual-builder'),
		"type"					=> "radio",
 
		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"image"				=> __('Image','visual-builder'),
  										"details"			=> __('Details','visual-builder'),
										
   			),
	];
	$option["{{ID}}stock_position_second"]=
	[
		"name"					=> __('Stock Status Position','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "radio",
		"or_unfold"				=> 	[
										'start'				=>"layout",
										'top'				=>"layout",
										'end'				=>"layout",
										'center'			=>"layout",
  									],
 		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"hide"				=> __('Hide','visual-builder'),
										"image"				=> __('Image','visual-builder'),
  										"details"			=> __('Details','visual-builder'),
										
   			),
	];	
	
	$option["{{ID}}stock_icon_type"]=
	[
		"name"					=> __('Stock Status Icon','visual-builder'),
		"type"					=> "radio",
 
		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"none"			=> __('Hide','visual-builder'),
  										"icon"			=> __('Icon','visual-builder'),
										
   			),
	];
	/*************************************************************************************************************************************************************************
  																	Main Color
	 **************************************************************************************************************************************************************************/ 
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}stock_space{$id}"]=
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=> '10',
			"step_em"				=> '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"responsive"			=> $responsive,
			"preview"				=> true,
   			"or_fold"			=> ['details'=>"{{ID}}stock_position"],
	 		"size_picker"			=> "space_size",

		];	
   	  
		
 	}
	$option["{{ID}}stock_align"]=
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
  			"options"				=> 'align_between',	  
 
		];
 
	
	$option["{{ID}}stock_color"]= 
	[
		"name"					=> __('Stock Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"color_picker"			=>true,

 	]; 
	$option["{{ID}}instock_color"]= 
	[
		"name"					=> __('In Stock Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"color_picker"			=>true,

 	]; 
	$option["{{ID}}outofstock_color"]=
	[
		"name"					=> __('Out Of Stock Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
 		"color_picker"			=>true,

  
  	];	
	$option["{{ID}}backorder_color"]=
	[
		"name"					=> __('BackOrder Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
 		"color_picker"			=>true,

  	];	
	 
	$option["{{ID}}stock_typography"]=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=>  'typography',
  
  	];	 

	$option["{{ID}}stock_typography_second"]=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"or_unfold"				=> 	[
										'start'				=>"layout",
										'top'				=>"layout",
										'end'				=>"layout",
										'center'			=>"layout",
  									],
 		"options"				=>  'typography',
   
  	];	 
	 	 
	$option["{{ID}}stock_icon_space"]= array( 
		"name"					=> __('Icon Space','visual-builder'),
		"type"					=> "size",
		"preview"				=>true,
		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
		"range"					=>  true,
		"max"					=>  '50',
		"range_em"				=>  true,
		"max_em"				=>  '3',
		"step_em"				=>  '0.1',
		"range_%"				=>  true,
		"max_%"					=>  '200',
		"step_%"				=>  '1',
		"preview"				=>true,
 		"size_picker"			=> "space_size",
 		"or_fold"				=> ['icon'=>'stock_icon_type'],
	); 		
	$option["{{ID}}stock_icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"range"					=> true,
		"max"					=> '10',
		"step"					=>  '0.1',
		"preview"				=> true,
 		"size_picker"			=> 'font_size',	
 		"or_fold"				=> ['icon'=>'stock_icon_type'],
	];	
 		
 
	$option["{{ID}}stock_box_style"]= 
	[
		"name"					=> __('Box Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>"{{ID}}stock_",
  		"or_fold"				=> [ 'image'=>"{{ID}}stock_position"],
  		"options"				=>'box_normal_mini_style',
  		"remove_options"		 =>	["{{ID}}stock_shadow","{{ID}}stock_border"],
 		
   	];	 
	 
 
	$control['stock_style']=$option;
  	 return $control; 
 
}
}
 