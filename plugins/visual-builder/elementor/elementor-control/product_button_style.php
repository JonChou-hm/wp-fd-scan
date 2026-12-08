<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Buttons Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_button_style_elementor' ) ) {
function vb_product_button_style_elementor() {
	
	
	$elementor['button_style_start']= 
	[
		"label"					=>  __('Buttons Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
   		'conditions'			=>[
				'relation' => 'or',
				'terms' => [
						['name' => 'addcart','operator' => '==','value' => 'show'],
						['name' => 'addwish','operator' => '==','value' => 'show'],
						['name' => 'addcompare','operator' => '==','value' => 'show'],
					],
				],
	];
	
	$elementor['button_position']=
	[
		"label"					=> __('Buttons Position','visual-builder'),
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
  
	$elementor['button_position_second']=
	[
		"label"					=> __('Buttons Position','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "select",
 		'condition'				=> ['layout!' =>["start","top","end","center"]],		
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
 
	$elementor["button_space"]=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "--vb-product-btn-sp",
	];
	 
 	 
 
	$elementor["button_between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
 		"css"					=> "--vb-product-btn-gap",
	];

	$button_style= vb_button_height_style_elementor(__('Product Buttons Style','visual-builder'),'button_','--vb-product-btn');
	unset($button_style['button_style_start']); 
	unset($button_style['button_space']); 
	unset($button_style['button_between']); 
	unset($button_style['button_style_heading']); 
	unset($button_style['button_align']); 
   	unset($button_style['button_icon_position']); 	 
	unset($button_style['button_icon_space']); 
	unset($button_style['button_style_end']);  
 
 
 	 
  	$elementor["button_style"]=
	[
		"label"					=>  __('Buttons Style','visual-builder'),
   		"type"					=> "toggle",
 		"icon"					=> 	'vb_icn_style',
		"options"				=> 	$button_style,
  	];  
 
 
 
	$elementor['addcart_style_start']= 
	[
		"label"					=>  __('Add to Cart Style','visual-builder'),
		"type"					=> "start",
		'condition'				=>['addcart'=> 'show']
 	];
	$elementor['addcart_style_heading']=
	[
		"label"					=>  __('Add to Cart Style','visual-builder'),
		"type"					=> "heading",
		'name_bold'				=> true,
		'separator'				=> 'before',
	];	
	$elementor['addcart_position']=
	[
		"label"					=> __('Add to Cart Position','visual-builder'),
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
  
	$elementor['addcart_position_second']=
	[
		"label"					=> __('Add to Cart Position','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "select",
 		'condition'				=> ['layout!' =>["start","top","end","center"]],		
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
	
	$elementor["addcart_icon_type"]=
	[
		"label"					=> __('Icon','visual-builder'),
   		"type"					=> "radio",
   		"condition"				=> ['addcart_position' =>['image-bottom','details','details-hover','wrap','wrap-hover']],
    	"options"				 => array(
											""		=>	__('Default','visual-builder'),
											"none"	=>	__('None','visual-builder'),
											"icon"	=>	__('Icon','visual-builder'),
										 ),
  	];
	 	 
 
 	 
	$addcart_style['addcart_width']=
	[
		"label"					=> __('Width','visual-builder'),
		"type"					=> "radio",
		"options"				=> array(
									"" 							=> __('Default','visual-builder'),
									"auto"					=> __('auto','visual-builder'),
 									"full"					=> __('Full','visual-builder'), 
 									),
	];	
	 
 
	$addcart_style= array_replace($addcart_style,vb_button_height_normal_style_elementor(__('Add to Cart Style','visual-builder'),'addcart_','--vb-addcart'));
	unset($addcart_style['addcart_style_start']); 
	unset($addcart_style['addcart_style_heading']); 
	unset($addcart_style['addcart_align']); 
	unset($addcart_style['addcart_space']); 
	unset($addcart_style['addcart_between']); 
	unset($addcart_style['addcart_style_end']); 
 
 
 	 
  	$elementor["addcart_style"]=
	[
		"label"					=>  __('Add to Cart Style','visual-builder'),
   		"type"					=> "toggle",
 		"icon"					=> 	'vb_icn_style',
 		"options"				=> 	$addcart_style,
  	];  
	$elementor['addcart_style_end']= 
	[
 		"type"					=> "end",
  		
  	];
	$elementor['button_style_end']= 
	[
 		"type"					=> "section_end",
  		
  	];
	return $elementor;	
	
 	
 }
}