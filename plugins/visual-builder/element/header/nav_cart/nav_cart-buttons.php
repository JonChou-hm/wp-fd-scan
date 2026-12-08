<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Cart - Buttons
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 	$option['tab_group'][__('Buttons','visual-builder')]=array(
		 'or_fold'	=>	array(
  		 					array('show' =>'checkout'),
 		 					array('show' =>'view_cart'), 
  						 ),
 
	 );

  	$option['cart_button_space']= 
	[
		"name"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  100,
 		"range_em"				=>  true,
 		"max_em"				=>  10,
 		"step_em"				=>  0.1,
 		"range_%"				=>  true,
 		"max_%"					=>  200,
 		"step_%"				=>  1,
  		"preview"				=>true,
		"group"					=>  __('Buttons','visual-builder'),
  	];	
 	$option['cart_button_width']= 
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "radio",
		
  		"preview"				=> true,
  		"default"				=>  vb_header_default('cart_button_width'),
		"group"					=>  __('Buttons','visual-builder'),
     	"options"				=> array(
 										"full" 			=> __('Full','visual-builder'),
 										"auto" 				=> __('Auto','visual-builder'),
  
  									),
		 
	];
	
	$option['cart_button_align']=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
		"group"					=>  __('Buttons','visual-builder'),
 		"options"				=>   'align',
 		"or_fold"				=>   array('auto'=>'button_width'),
  	];	
	$option['cart_button_direction'] = [
		"name"					=>  __('Buttons Direction','visual-builder'),
		"type"					=> "choose",
		"default"				=> "",
		"group"					=>  __('Buttons','visual-builder'),
		"preview"				=> true,
		"options"				=>  array( 
											''					=> 'none',		
											'row'				=> 'arrow-right',		
											'column'			=> 'arrow-bottom',
 
									),	 		 
	];
		  	
 $option['cart_button_between']=
	[
		"name"					=> __('Space Between','visual-builder'),
 		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> 100,
		"range_em"				=> true,
		"max_em"				=>  10,
		"step_em"				=>  0.1,
 		"preview"				=> true,
		"group"					=>  __('Buttons','visual-builder'),
	]; 			
 	$option['cart_button_padding']= 
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options",
		"side_full_width"		 =>true,
		"name_bottom"			 =>true,
		"flex"			 		=>true,
		"number_set"				=> true,
		"preview"				=>true,
		"options"				=> 'padding' ,
		"group"					=>  __('Buttons','visual-builder'),
		 
	];
	
	
 	$option['cart_button_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"		 			=> true,
		"number_set"				=> true,
		"group"					=>  __('Buttons','visual-builder'),
		"options"				=>  'radius',						
	]; 	
	 
	$option['cart_button_typography']= array( 
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"group"					=>  __('Buttons','visual-builder'),
  		"options"				=> 'typography',
  		"remove_options"		=> array('line_height'),
 
  	);	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	View Cart Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 

 
	
	$option['viewcart_style']=
	[
   		"name"					=>  __('View Cart Button','visual-builder'),
  		"type"					=> "toggle",
   		"prefix"				=> "viewcart_", 
  		"options"				=> "prefix_style", 
  		"icon"					=> "vb_icn_style", 
		'or_fold'				=>	array('show' =>'viewcart'), 
 		"group"					=>  __('Buttons','visual-builder'),
  		'remove_options'		=> array(
									'viewcart_icon_color', 
									'viewcart_icon_hover_color', 
									'viewcart_text_shadow',
									'viewcart_hover_text_shadow',
									'viewcart_text_stroke',
									'viewcart_hover_text_stroke',
									'viewcart_transition',
									'viewcart_radius',
									 
 								),
		
  	];
  	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Checkout Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 
	
	$option['checkout_style']=
	[
		"name"					=> __('Checkout Button','visual-builder'),
  		"type"					=> "toggle",
   		"prefix"				=> "checkout_", 
  		"options"				=> "prefix_style", 
  		"icon"					=> "vb_icn_style", 
		'or_fold'				=>	array('show' =>'checkout'), 
 		"group"					=>  __('Buttons','visual-builder'),
  		'remove_options'		=> array(
									'checkout_icon_color', 
									'checkout_icon_hover_color', 
									'checkout_text_shadow',
									'checkout_hover_text_shadow',
									'checkout_text_stroke',
									'checkout_hover_text_stroke',
									'checkout_transition',
									'checkout_radius',
									 
 								),
		
  	];
 
	 