<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Title Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_tbox_options' ) ) {
add_filter('vb_control_options', 'vb_tbox_options');
function vb_tbox_options($control) {
	

	$option['{{ID}}tbox_heading']= 
	[
		"name"					=>  '{{NAME}}',
		"type"					=> "heading",
  		
  	];	
 	$option['{{ID}}tbox_text']= 
 	[
		'name'					=> __( 'Title Box', 'visual-builder' ),
		'type'					=> 'text',
		'placeholder'			=> '',
 		'input_width'			=> '100%',
   		"html_preview"			 => "{{VALUE}}",
 	];  	
	 
 	$option['{{ID}}tbox_icon_type']=
	[
		"name"					=> __('Title Box Icon Type','visual-builder'),
  		"default"				=> '',
  		"none"					=> '',
  		"type"					=> "radio",
     	"options"				=> array(
 										"" 				=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
  
 	$option['{{ID}}tbox_icon']= 
 	[
		'name'			=> __( 'Title Box Icon', 'visual-builder' ),
		'type'			=> 'icon',
		'or_fold'		=> array('icon'=>'{{ID}}tbox_icon_type' ),
	];  	
 	$option['{{ID}}tbox_image']= 
 	[
		'name'			=> __( 'Title Box Image', 'visual-builder' ),
		'type'			=> 'image',
		'or_fold'		=> array('image'=>'{{ID}}tbox_icon_type' ),
	];  	
	$option['{{ID}}tbox_tag']= 
	[ 	
		"name"					=> __('Title Box HTML Tag','visual-builder'),
   		"type"					=> "select",
   		"options"				=> 'html_tag',						
 	];
	
 
	$control['tbox']=$option;
  	 return $control; 
 }
}

	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Tab Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_tab_options' ) ) {
add_filter('vb_control_options', 'vb_tab_options');
function vb_tab_options($control) {
	
  	$option['tab']=
	[
		"name"					=> __('Show Tabs','visual-builder'),
   		"type"					=> "switcher",
   		"separator"					=> "before",
   		"name_bold"					=> true,
		 
    ];
	$option['tab_start']=
	[
		"type"					=> 'start',
		'or_fold'				=> 'tab',
    ];
  
	$option['disable_ajax']=
	[
			"name"					=> __( 'Disable Ajax','visual-builder'),
			"type"					=> "switcher",
	]; 
 
 	$option['tab_icon_type']=
	[
		"name"					=> __('Tab Icon Type','visual-builder'),
  		"default"				=> '',
  		"none"					=> 'none',
  		"type"					=> "radio",
     	"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
  	$option['tab_all_text']= 
 	[
		'name'			=> __( 'Tab All Text', 'visual-builder' ),
		'type'			=> 'text',
		'placeholder'	=> vb_translate_default('all'),
 		'input_width'		=> '100%',
   	]; 	
 
		
	$option['tab_all_icon']= 
 	[
		'name'			=> __( 'Tab All Icon', 'visual-builder' ),
		'type'			=> 'icon',
		'or_fold'		=> array('icon'=>'tab_icon_type'  ),
	];  	
	$option['tab_all_image']= 
 	[
		'name'			=> __( 'Tab All Image', 'visual-builder' ),
		'type'			=> 'image',
		'or_fold'		=> array('image'=>'tab_icon_type'  ),
	];  	
	
	//------------------------------------------------------------------ Tab ---------------------------------------------------------------/
 
  	$option['tabs']=  
	[
		'name'			 => __('Tabs', 'visual-builder' ),
		'type' 			=> 'list',
		'full_width'	=> true,
		"preview_title"	=> "tab_text",
		'or_fold'		=> 'tab',
  	];
 

 	$option['tab_end']=
	[
		"type"					=> 'end',
		'or_fold'				=> 'tab',
    ];	
	$control['tab']=$option;
  	 return $control; 
 }
}		
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Title Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_view_all_options' ) ) {
add_filter('vb_control_options', 'vb_view_all_options');
function vb_view_all_options($control) {
	
	$option['view_all']=
	[
		"name"					=> __('Show Button View all','visual-builder'),
   		"type"					=> "switcher",
   		"separator"					=> "before",
   		"name_bold"					=> true,
    ];
  	$option['view_all_start']=
	[
		"type"					=> 'start',
		'or_fold'				=> 'view_all',
    ];
	
 	
   	$option['view_all_text']=
	[
		"name"					=> __('View all Text','visual-builder'),
   		"type"					=> "text",
 		'input_width'			=> '100%',
    	"placeholder"			=> vb_translate_default('view_all'),
  	];
 
	
 	$option['view_all_icon_type']=
	[
		"name"					=> __('View all Icon Type','visual-builder'),
  		"default"				=> '',
  		"none"					=> 'none',
  		"type"					=> "radio",
      	"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
	$option['view_all_icon']=
	[
		"name"					=> __('View all Icon','visual-builder'),
   		"type"					=> "icon",
   		"or_fold"				=> array("icon" => "view_all_icon_type"),
		 
   	];
	
	$option['view_all_image']=
	[
		"name"					=> __('View all Image','visual-builder'),
   		"type"					=> "image",
   		"or_fold"				=> array("image" => "view_all_icon_type"),
		 
   	];
   	$option['view_all_link']=
	[
		"name"					=> __('View all Custom Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
    	"options"				=> 'url',
  	];
 
 	$option['view_all_end']=
	[
		"type"					=> 'end',
		'or_fold'				=> 'view_all',
    ];	
	$control['view_all']=$option;
  	 return $control; 
 }
}	