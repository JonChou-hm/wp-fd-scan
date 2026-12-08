<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Button Icon
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_product_button_icon_options' ) ) {
add_filter('vb_control_options', 'vb_product_button_icon_options');
function vb_product_button_icon_options($control ) {
 
  
	$option['{{ID}}addcart_icon']=
	[
		'name'					=> __('Add to Cart Icon','visual-builder'),
		'type'					=> 'icon',
		'recommended'			=> 'add_cart',		
		'or_fold'				=> ['show'=>'{{ID}}addcart'],		
	
	];	
	$option['{{ID}}addedcart_icon']=
	[
		'name'					=> __('Added to Cart Icon','visual-builder'),
		'type'					=> 'icon',
		'recommended'			=> 'added_cart',		
		'or_fold'				=> ['show'=>'{{ID}}addcart'],		
	];		
	
 	   
	$option['{{ID}}addwish_icon']=
	[
		'name'					=> __('Add to Wish Icon','visual-builder'),
		'type'					=> 'icon',
		'recommended'			=> 'wish',	
		'separator'				=> 'before',
		'or_fold'				=> ['show'=>'{{ID}}addwish'],		

								
	];	
	$option['{{ID}}addedwish_icon']=
	[
		'name'					=> __('Added to Wish Icon','visual-builder'),
		'type'					=> 'icon',
		'recommended'			=> 'added_wish',	
		'or_fold'				=> ['show'=>'{{ID}}addwish'],		

								
	];		
	$option['{{ID}}addcompare_icon']=
	[
		'name'					=> __('Add to Compare Icon','visual-builder'),
		'type'					=> 'icon',
		'recommended'			=> 'compare',		
		'separator'				=> 'before',
		'or_fold'				=> ['show'=>'{{ID}}addcompare'],		

								
	];	 
	
	$control['product_button_icon']=$option;
  	 return $control; 
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Button Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_product_button_style_options' ) ) {
add_filter('vb_control_options', 'vb_product_button_style_options');
function vb_product_button_style_options($control ) {
 
	$option['{{ID}}button_position']=
	[
		"name"					=> __('Buttons Position','visual-builder'),
		"type"					=> "select",
  		"options"				=> array(
									"" 							=> __('Default','visual-builder'),
									"image-center"				=> __('Image (Center)','visual-builder'),
									"image-side"				=> __('Image (Side)','visual-builder'),
  									"details"					=> __('Details','visual-builder'),
  									"details-hover"				=> __('Below Details (Hover)','visual-builder'),
	   								"wrap"						=> __('Below Wrap','visual-builder'),								
  									"wrap-hover"				=> __('Below Wrap (Hover)','visual-builder'),
 
									),
	];
	
	$option['{{ID}}button_position_second']=
	[
		"name"					=> __('Buttons Position','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "select",
	  	'or_unfold'				=> [
											'start'		=>"layout",
											'top'		=>"layout",
											'end'		=>"layout",
											'center'	=>"layout",
									],
		"options"				=> array(
										"" 							=> __('Default','visual-builder'),
										"hide" 							=> __('Hide','visual-builder'),
										"image-center"				=> __('Image (Center)','visual-builder'),
										"image-side"				=> __('Image (Side)','visual-builder'),
										"details"					=> __('Details','visual-builder'),
										"details-hover"				=> __('Below Details (Hover)','visual-builder'),
										"wrap"						=> __('Below Wrap','visual-builder'),
										"wrap-hover"				=> __('Below Wrap (Hover)','visual-builder'),
									),
	];	
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}button_space{$id}"]= 
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"size_picker"			=> "space_size",
			"responsive"			=> $responsive,
			"preview"				=>true,
  		];	
		
	 
		$option["{{ID}}button_between{$id}"]=
		[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"					=> true,
			"max"					=> '100',

 			"size_picker"			 => "space_size",
		];		
		
	}
	
 
 	 
  	$option["{{ID}}button_style"]=
	[
		"name"					=>  __('Buttons Style','visual-builder'),
   		"type"					=> "toggle",
  		"icon"					=> 	'vb_icn_style',
		"prefix"				=>	'{{ID}}button_',
		"options"				=> 'button_height_style',
		"remove_options"		=>	['{{ID}}button_align','{{ID}}button_style_heading','{{ID}}button_between','{{ID}}button_icon_position','{{ID}}button_icon_space','{{ID}}button_padding','{{ID}}button_space'],
  	]; 


	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Add Style Options
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/  
 	
 
 
	$option['{{ID}}addcart_style_start']=
	[
		"name"					=>  __('Add to Cart Style','visual-builder'),
 		"type"					=> "start",
	 
	];
	$option['{{ID}}addcart_style_heading']=
	[
		"name"					=>  __('Add to Cart Style','visual-builder'),
 		"type"					=> "heading-mini",
 		"name_bold"				=> true,
		"separator"				=> 'before',
		
	];
	
	$option['{{ID}}addcart_position']=
	[
		"name"					=> __('Add to Cart Position','visual-builder'),
		"type"					=> "select",
 		"options"				=> array(
										"" 							=> __('Default','visual-builder'),
										"button"					=> __('Button','visual-builder'),
										"image-bottom"				=> __('Image','visual-builder'),
										"details"					=> __('Details','visual-builder'),
										"details-hover"				=> __('Below Details (Hover)','visual-builder'),
										"before-price"				=> __('Price','visual-builder'),
										"wrap"						=> __('Below Wrap','visual-builder'),
										"wrap-hover"				=> __('Below Wrap (Hover)','visual-builder'),
									),
		];
		 
 
	$option['{{ID}}addcart_position_second']=
	[
		"name"					=> __('Add to Cart Position','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "select",
	  	'or_unfold'				=> [
											'start'		=>"layout",
											'top'		=>"layout",
											'end'		=>"layout",
											'center'	=>"layout",
									],
		"options"				=> array(
									"" 							=> __('Default','visual-builder'),
									"hide"					=> __('Hide','visual-builder'),
									"button"					=> __('Button','visual-builder'),
									"image-bottom"				=> __('Image','visual-builder'),
  									"details"					=> __('Details','visual-builder'),
  									"details-hover"				=> __('Below Details (Hover)','visual-builder'),
  									"before-price"				=> __('Price','visual-builder'),
   									"wrap"						=> __('Below Wrap','visual-builder'),
   									"wrap-hover"				=> __('Below Wrap (Hover)','visual-builder'),

									),
	];	
	$option["{{ID}}addcart_icon_type"]=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "radio",
   		"or_fold"				=> [	[
										'image-bottom'	=>'{{ID}}addcart_position',
										'details'		=>'{{ID}}addcart_position',
										'details-hover'	=>'{{ID}}addcart_position' ,
										'wrap'	=>'{{ID}}addcart_position',
										'wrap-hover'	=>'{{ID}}addcart_position',
										],
										[
										'image-bottom'	=>'{{ID}}addcart_position_second',
										'details'		=>'{{ID}}addcart_position_second',
										'details-hover'	=>'{{ID}}addcart_position_second',
										'wrap'	=>'{{ID}}addcart_position_second',
										'wrap-hover'	=>'{{ID}}addcart_position_second',
										]

										
									],
    	"options"				 => array(
											""		=>	__('Default','visual-builder'),
											"none"	=>	__('None','visual-builder'),
											"icon"	=>	__('Icon','visual-builder'),
										 ),
  	];
	 
 
  
	 
  	$option["{{ID}}addcart_style"]=
	[
		"name"					=>  __('Add to Cart Style','visual-builder'),
   		"type"					=> "toggle",
   		"or_fold"				=> array(
 										[
											'image-bottom'			=>'addcart_position',
											'details'			=>'addcart_position',
											'details-hover'		=>'addcart_position',
											'before-price'		=>'addcart_position',
											'wrap'				=>'addcart_position',
											'wrap-hover'		=>'addcart_position',
										],
										[
											'image-bottom'			=>'addcart_position_second',
											'details'			=>'addcart_position_second',
											'details-hover'		=>'addcart_position_second',
											'wrap'					=>'addcart_position_second',
											'wrap-hover'		=>'addcart_position_second',
											'before-price'		=>'addcart_position_second'
										],
 								 	),
		"icon"					=> 	'vb_icn_style',
		"options"				=> 	'button_height_normal_style',
		"prefix"				=>	'{{ID}}addcart_',
		"remove_options"		=>	['{{ID}}addcart_align','{{ID}}addcart_style_heading','{{ID}}addcart_between','{{ID}}addcart_space','{{ID}}addcart_icon_position'],

  	];   		
		 
	$option["{{ID}}addcart_style"]['add_options'][1]['{{ID}}addcart_width']=
	[
		"name"					=> __('Width','visual-builder'),
		"type"					=> "radio",
		"options"				=> array(
									"" 							=> __('Default','visual-builder'),
									"auto"					=> __('auto','visual-builder'),
 									"full"					=> __('Full','visual-builder'), 
 									),
	];	
 
	
	$option['{{ID}}addcart_style_end']=
	[
  		"type"					=> "end",
	 
	];
 
	
		 
		 
		 
 
	
	$control['product_button_style']=$option;
  	 return $control; 
}
}