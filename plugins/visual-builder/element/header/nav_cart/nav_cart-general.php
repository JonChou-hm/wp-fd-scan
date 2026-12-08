<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Cart - General
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 	$option['icon_type']=
	[
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  vb_header_default('cart_icon_type'),
  		"type"					=> "radio",
     	"options"				=> array(
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Custom Icon','visual-builder'),
   		"type"					=> "icon",
 		"recommended"			=> "cart",
		"or_fold"				=>  array("icon"  => "icon_type"),
	];
	
	$option['image']=
	[
		"name"					=> __('Custom Image','visual-builder'),
   		"type"					=> "image",
		"or_fold"				=>  array("image"  => "icon_type"),
	];
  
  	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('cart_label_type'),
      	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Custom Text','visual-builder'),
 										"price" 				=> __('Subtotal','visual-builder'),
  										"shortcode"			=> __('Shortcode','visual-builder'),
  									),
  	];
 
 	$option['label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"type"					=> "text",
   		"placeholder"			=>  vb_header_default('cart_label_text'),
     	"input_width"			=> "100%",
   		"or_fold"				=>  array("text"  => "label_type"),
    	];
 	 
	
	$option['description_type']=
	[
		"name"					=> __('Description','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('cart_description_type'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Custom Text','visual-builder'),
 										"price" 				=> __('Subtotal','visual-builder'),
  										"shortcode"			=> __('Shortcode','visual-builder'),
  									),
  	];
 
 	$option['description_text']=
	[
		"name"					=> __('Description Text','visual-builder'),
   		"type"					=> "text",
  		"placeholder"			=>  vb_header_default('cart_description_text'),
    	"input_width"			=> "100%",
   		"or_fold"				=>  array("text"  => "description_type"),
    	];
	
	$option['pointer']=
	[
		"name"					=> __('Pointer','visual-builder'),
   		"type"					=> "radio",
 		"default"				=>  vb_header_default('cart_pointer'),
      	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show"			=> __('Show','visual-builder'),
  									),
   	];
 
	$option['cart_count']=
	[
		"name"					=> __('Cart Item Count','visual-builder'),
   		"type"					=> "radio",
 		"default"				=>  vb_header_default('cart_count'),
      	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show"			=> __('Show','visual-builder'),
  									),
   	];
	 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Sub Menu
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
 
	$option['sub_heading']= 
	[
		"name"					=> __('Sub Menu','visual-builder'),
   		"type"					=> "heading",
  	];
 
   	$option['sub_type']= 
	[
		"name"					=> __('Sub Menu Type','visual-builder'),
   		"type"					=> "radio_image",
  		"placeholde"				=>  vb_header_default('cart_sub_type'),
   		"or_fold"				=> array('desktop'=>'responsive',),		
  		"options"				=>  array(
   										'dropdown'		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/dropdown.jpg',
 										'side'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/side-start.jpg',
  									),
	];

 	$option['sub_heading_Text']= 
	[
		"name"					=> __('Sub Menu Heading Text','visual-builder'),
   		"type"					=> "text",
    	"placeholder"				=>  vb_header_default('cart_sub_heading_text'),
  		"input_width"				=> '100%',
   		"or_fold"				=> array('side'	=>'sub_type','mobile'=>'responsive'),
		
  
	]; 
	
 	 
 	 
	 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Cart
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
 	$option['cart_heading']=
	[
		"name"					=> __('Cart','visual-builder'),
   		"type"					=> "heading",
   	];
	
	
	$option['remove_product']=
	[
		"name"					=> __('Remove Product','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('cart_remove_product'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show" 			=> __('Show','visual-builder'),
  									),
  	];	
	
	
	$option['subtotal']=
	[
		"name"					=> __('SubTotal','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('cart_subtotal'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show" 			=> __('Show','visual-builder'),
  									),
  	];	
	
	$option['subtotal']=
	[
		"name"					=> __('SubTotal','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('cart_subtotal'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show" 			=> __('Show','visual-builder'),
  									),
  	];	
	
	$option['viewcart']=
	[
		"name"					=> __('View Cart Button','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('cart_viewcart'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show" 			=> __('Show','visual-builder'),
  									),
  	];	
	 
	$option['checkout']=
	[
		"name"					=> __('Checkout Button','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('cart_checkout'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show" 			=> __('Show','visual-builder'),
  									),
  	];	
	 
	 
	