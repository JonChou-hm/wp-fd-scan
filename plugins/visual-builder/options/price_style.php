<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Price Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_price_style_options' ) ) {
add_filter('vb_control_options', 'vb_price_style_options');
function vb_price_style_options($control) {
 
 
	$option["{{ID}}price_style_heading"]=
	[
		"name"					=>  "{{NAME}}",
 		"type"					=> "heading",
   		  	
	];	 
  
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option["{{ID}}price_space{$id}"]=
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
 		"size_picker"			=> "space_size",
   	];	
 
	
  	}	
	$option["{{ID}}price_direction"] = [
		"name"					=>  __('Direction','visual-builder'),
		"type"					=> "choose",
		"default"				=> "",
 		"preview"				=> true,
		"options"				=>  array( 
											''					=> 'none',		
											'row'				=> 'arrow-right',		
											'column'			=> 'arrow-bottom',
											'row-reverse'		=> 'arrow-left',
											'column-reverse'	=> 'arrow-top',
									),	 		 
	]; 
	$option["{{ID}}price_align"]=
	[
		"name"					=> __('Alignment Horizontal','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"options"				=> 'align_between',
 			
	];	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {

 	$option["{{ID}}price_between{$id}"]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
		"preview"				=> true,
		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"range"					=> true,
		"max"					=> '100',
 		"size_picker"			=> "space_size",
	];	
	}
	$option["{{ID}}price_align_vertical"]=
	[
		"name"					=> __('Alignment Vertical','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"options"				=> 'align_vertical',
 			
	];	
	$option["{{ID}}price_currency_layout"]=
	[
		"name"					=> __('Currency Layout','visual-builder'), 
		"type"					=> "select",
		"options"				=> array(
										''=> __('Default','visual-builder'),
										'layout_1'=> __('in Top','visual-builder'),
										'layout_2'=> __('in Middle','visual-builder'),
										'layout_3'=> __('in Button','visual-builder'),
										'layout_4'=> __('in Top and Remove Regular','visual-builder'),
  										'layout_5'=> __('in Middle and Remove Regular','visual-builder'),
 										'layout_6'=> __('in Button and Remove Regular','visual-builder'),
   									), 
   	];	
	if(  function_exists( 'get_woocommerce_currency' ) ) {
 	if('IRT' === get_woocommerce_currency()){
	$option["{{ID}}price_currency_symbol"]=
	[
		"name"					=> __('Currency Symbol','visual-builder'), 
 		"type"					=> "select",
		"options"				=> array(
										''=> __('Default','visual-builder'),
										'symbol_1'=> __('Symbol 1','visual-builder'),
										'symbol_2'=> __('Symbol 2','visual-builder'),
 										 
  									), 
   	];		
	}
	}
	
	/*
 
	$option["{{ID}}price_box"]=
	[
		"name"					=> __('Currency Layout','visual-builder'), 
		"type"					=> "select",
		"options"				=> array(
										''=> __('Default','visual-builder'),
										'box_all'=> __('Box All','visual-builder'),
										'layout_2'=> __('in Middle','visual-builder'),
										'layout_3'=> __('in Button','visual-builder'),
										'layout_4'=> __('in Top and Remove Regular','visual-builder'),
  										'layout_5'=> __('in Middle and Remove Regular','visual-builder'),
 										'layout_6'=> __('in Button and Remove Regular','visual-builder'),
   									), 
   	];	
 
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Main Color
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
		
	$price_style["{{ID}}price_color"]= 
	[
		"name"					=> __('Main Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		'separator'			=> 'before',
		"color_picker"			=>true,

 	]; 
	$price_style["{{ID}}price_currency_color"]=
	[
		"name"					=> __('Main Currency Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"color_picker"			=>true,
  	];	 
 

	$price_style["{{ID}}price_typography"]=
	[
		"name"					=> __('Main Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typography',
		"color_picker"			=>true,
		"remove_options"		=>array('line_height'),
  	];	 
	
	$price_style["{{ID}}price_currency_typography"]=
	[
		"name"					=> __('Main Currency Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typo',
   		"remove_options"		=> array(
			'line_height' ,
 			'text_transform',
			'font_style',
			'text_decoration',
		),
 
  	];	 
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Sale Color
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$price_style["{{ID}}price_sale_color"]= 
	[
		"name"					=> __('Sale Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		'separator'				=> 'before',
		"color_picker"			=>true,
 	]; 
	$price_style["{{ID}}price_sale_currency_color"]=
	[
		"name"					=> __('Sale Currency Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"color_picker"			=>true,
  	];	 
 

	$price_style["{{ID}}price_sale_typography"]=
	[
		"name"					=> __('Sale Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typo',
		"remove_options"		=>array('line_height'),
		

   	];	 
	
	$price_style["{{ID}}price_sale_currency_typography"]=
	[
		"name"					=> __('Sale Currency Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typo',
   		"remove_options"		=>[
			'font_family',
			'line_height',
			'text_transform',
			'font_style',
			'text_decoration',

  		],
 
  	];	 
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Regular Color
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
	$price_style["{{ID}}price_regular_color"]= 
	[
		"name"					=> __('Regular Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		'separator'			=> 'before',
		"color_picker"			=>true,
 	]; 
	$price_style["{{ID}}price_regular_currency_color"]=
	[
		"name"					=> __('Regular Currency Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"color_picker"			=>true,
  	];	 
 
 	$price_style["{{ID}}price_regular_line_color"]=
	[
		"name"					=> __('Regular Line Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"color_picker"			=>true,
  	];	 
 	$price_style["{{ID}}price_regular_line_rotate"]=
	[
		"name"					=> __('Regular Line Rotate','visual-builder'),
   		"type"					=> "number",
  		"preview"				=> true,
		"unit"			=>'Deg',
		"range"			=>true,
		"max"			=>'45',
  	];	 
 

	$price_style["{{ID}}price_regular_typography"]=
	[
		"name"					=> __('Regular Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typo',
  		"remove_options"		=>array('line_height'),

  	];	 
	
	$price_style["{{ID}}price_regular_currency_typography"]=
	[
		"name"					=> __('Regular Currency Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typo',
   		"remove_options"		=>[
 			'line_height',
			'text_transform',
			'font_style',
			'text_decoration',
 		],
 
  	];	 


 	$option["{{ID}}price_style"]= 
	[
		"name"					=>  __('Price Style','visual-builder'),
		"type"					=> "toggle",
		"prefix"				=> '{{ID}}',
		
		"icon"					=> "vb_icn_style",
		'options'				=> $price_style,
   		
  	];	
	
	/*************************************************************************************************************************************************************************
																		Second
	**************************************************************************************************************************************************************************/  
 
	$price_style_second["{{ID}}price_typography_second"]=
	[
		"name"					=> __('Main Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=>  'typo',
		"color_picker"			=>true,
		"remove_options"		=> array('line_height'),
	 ];
	
 
	$price_style_second["{{ID}}price_currency_typography_second"]=
	[
		"name"					=> __('Main Currency Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typo',
		"remove_options"		=> array(
			'font_family',
			'line_height',
			'text_transform',
			'font_style',
			'text_decoration',

  		),
 
  	];	 	

	$price_style_second["{{ID}}price_sale_typography_second"]=
	[
		"name"					=> __('Sale Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
		'separator'			=> 'before',
		
  		"side_full_width"		=> true,
		"options"				=> 'typo',
		"remove_options"		=> array('line_height'),
   	];	 
	
	$price_style_second["{{ID}}price_sale_currency_typography_second"]=
	[
		"name"					=> __('Sale Currency Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typo',
		"remove_options"		=> array(
			'font_family',
			'line_height',
			'text_transform',
			'font_style',
			'text_decoration',

  		),
 
  	];	  
 
	$price_style_second["{{ID}}price_regular_typography_second"]=
	[
		"name"					=> __('Regular Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
			'separator'			=> 'before',
	
		"options"				=> 'typo',
		"remove_options"		=> array('line_height'),
  
  	];	 
	
	$price_style_second["{{ID}}price_regular_currency_typography_second"]=
	[
		"name"					=> __('Regular Currency Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=>'typo',
		"remove_options"		=> array(
			'font_family',
			'line_height',
			'text_transform',
			'font_style',
			'text_decoration',

  		),
 
  	];	 
	$option["{{ID}}price_style_second"]=
	[
		"name"					=> __('Price Style','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "toggle",
		"preview"				=> true,
		"prefix"				=> '{{ID}}',
		'options'				=> $price_style_second,
		'icon'					=> 'vb_icn_style',
		"or_unfold"				=> 	[
										'start'				=>"layout",
										'top'				=>"layout",
										'end'				=>"layout",
										'center'			=>"layout",
  									],		
		
	];


	
	
	$control['price_style']=$option;
  	 return $control; 

}
}
 