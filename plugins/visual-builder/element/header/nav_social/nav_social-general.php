<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav Social - General
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	
	$option['position']= 
	[
		"name"					=> __('Social Position','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> vb_header_default('social_position'),
  		"options"				=>  array(
  										'fixed'		=> __('Fixed','visual-builder'), 
 										'sub'	=> __('Sub Menu','visual-builder'), 
 								),
   	]; 
 	$option['sub_start']=
	[
   		"type"					=> "start",
   		"or_fold"					=> array('sub'=>'position'),
		
	];
 	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
  		"default"				=>  vb_header_default('social_icon_type'),
  		"type"					=> "radio",
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Custom Icon','visual-builder'),
   		"type"					=> "icon",
 		"recommended"			=> "social",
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
    	"default"			=> vb_header_default('social_label_type'),
     	"options"				=> array(
 										"hide" 				=> __('Hide','visual-builder'),
 										"text" 				=> __('Text','visual-builder'),
  									),
  	];
 
 	$option['label_text']=
	[
		"name"					=> __('Custom Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "label_type"),
    	"type"					=> "text",
    	"input_width"			=> "100%",
    	"placeholder"			=> vb_header_default('social_label_text'),
		
		 
   	];
 	 
	
 
		 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Search Form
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
   		"default"				=>  vb_header_default('social_sub_type'),
 		"options"				=>  array(
 								
 										'dropdown'		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/dropdown.jpg',
 										'side'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/side-start.jpg',
  									),
	];
   
 	$option['sub_heading_Text']= 
	[
		"name"					=> __('Sub Menu Heading Text','visual-builder'),
   		"type"					=> "text",
    	"placeholder"				=>  vb_header_default('social_sub_heading_text'),
  		"input_width"			=> '100%',
   		"and_fold"				=> array('side'	=>'sub_type')
		
  
	]; 
	
  
	
	
 	$option['sub_end']=
	[
   		"type"					=> "end",
   		"or_fold"					=> array('sub'=>'position'),
  		
	];
 	 