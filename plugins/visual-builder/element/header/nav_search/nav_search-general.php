<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav Search - General
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	

	$option['position']= 
	[
		"name"					=> __('Search Position','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> vb_header_default('search_position'),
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
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  vb_header_default('search_icon_type'),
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
    	"or_fold"				=>  array("icon"  => "icon_type"),
 		"recommended"			=> "search",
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
    	"default"				=> vb_header_default('search_label_type'),
     	"options"				=> array(
 										"hide" 				=> __('Hide','visual-builder'),
 										"text" 				=> __('Text','visual-builder'),
  									),
  	];
 
 	$option['label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "label_type"),
    	"type"					=> "text",
    	"input_width"			=> "100%",
    	"placeholder"			=> vb_header_default('search_label_text'),
		
		 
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
   		"or_fold"				=> array( 'desktop'=>'responsive'),		
  		"default"				=>  vb_header_default('search_sub_type'),
 		"options"				=>  array(
 								
 										'dropdown'		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/dropdown.jpg',
 										'side'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/side-start.jpg',
  									),
	];
    
 	$option['sub_heading_Text']= 
	[
		"name"					=> __('Sub Menu Heading Text','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=>  vb_header_default('search_sub_heading_text'),
  		"input_width"			=> '100%',
   		"and_fold"				=> array('side'	=>'sub_type' )
		
  
	]; 
	 
	
 	$option['sub_end']=
	[
   		"type"					=> "end",
   		"or_fold"					=> array('sub'=>'position'),
		
	];
	 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Search Form
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['search_heading']= 
	[
		"name"					=> __('Search Form','visual-builder'),
   		"type"					=> "heading",
  	];		
	$option['search_post_type']= 
	[
		"name"					=> __('Search Post Type','visual-builder'),
   		"type"					=> "radio",
    	"default"			=> vb_header_default('search_post_type'),
  		"options"				=>  array(
 										'all'		=> __('All','visual-builder'), 
										'post'		=> __('Post','visual-builder'), 
 										'product'		=> __('Product','visual-builder'), 
 								),
	];
			
 
			
	$option['search_placeholder']= 
	[
		"name"					=> __('Search Placeholder','visual-builder'),
   		"type"					=> "radio",
    	"default"			=> vb_header_default('search_placeholder'),
   		"options"				=>  array(
 										'hide'		=> __('Hide','visual-builder'), 
 										'show'		=> __('Show','visual-builder'), 
 								),
	];
	
	$option['search_placeholder_text']= 
	[
		"name"					=> __('Search Placeholder Text','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> vb_header_default('search_placeholder_text'),
    	"input_width"			=> '100%',
   		"or_fold"					=> array('show' => 'search_placeholder'),
	];
				
	$option['search_category']= 
	[
		"name"					=> __('Select Category','visual-builder'),
   		"type"					=> "radio",
    	"default"				=> vb_header_default('search_category'),
    	"or_fold"				=> array('product'=>'search_post_type'),
  		"options"				=>  array(
 										'hide'		=> __('Hide','visual-builder'), 
 										'show'		=> __('Show','visual-builder'), 
 								),
	];
		
 
	$option['search_category_text']= 
	[
		"name"					=> __('Select Category Text','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> vb_header_default('search_category_text'),
    	"input_width"			=> '100%',
   		"or_fold"					=> array('show' => 'search_category'),
  	];
	
	$option['search_button']= 
	[
		"name"					=> __('Search Button','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> vb_header_default('search_button'),
  		"options"				=>  array(
  										'icon'		=> __('Icon','visual-builder'), 
 										'text'		=> __('Text','visual-builder'), 
 								),
  	];
	$option['search_button_icon']=
	[
		"name"					=> __('Search Button Icon','visual-builder'),
   		"type"					=> "icon",
    	"or_fold"				=>  array("icon"  => "search_button"),
 		"recommended"			=> "search",
    ];
	$option['search_button_text']= 
	[
		"name"					=> __('Search Button Text','visual-builder'),
   		"type"					=> "text",
   		"placeholder"			=> vb_header_default('search_button_text'),
    	"or_fold"				=> array('text'=>'search_button'),
    	"input_width"			=> "100%",
  	];


	$option['search_ajax']= 
	[
		"name"					=> __('Search with AJAX','visual-builder'),
   		"type"					=> "radio",
    	"default"				=> vb_header_default('search_ajax'),
    	"or_fold"				=> array('product'=>'search_post_type'),
  		"options"				=>  array(
 										'hide'		=> __('Hide','visual-builder'), 
 										'show'		=> __('Show','visual-builder'), 
 								),
  	];
 