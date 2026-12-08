<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																	Nav Account - Login
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
 	$option['login_icon_type']=
	[
		"name"					=> __('Login Icon','visual-builder'),
  		"default"				=>  vb_header_default('login_icon_type'),
  		"type"					=> "radio",
 		"group"					=>  __('Login','visual-builder'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
 
 	$option['login_icon']=
	[
		"name"					=> __('Login Custom Icon','visual-builder'),
   		"type"					=> "icon",
		"recommended"			=> "login",
   		"or_fold"				=>  array("icon"  => "login_icon_type"),
 		"group"					=>  __('Login','visual-builder'),
   	];
	
 	$option['login_image']=
	[
		"name"					=> __('Login Custom Image','visual-builder'),
   		"type"					=> "image",
   		"or_fold"				=>  array("image"  => "login_icon_type"),
 		"group"					=>  __('Login','visual-builder'),
   	];
	
  
	 
	 
  
  	$option['login_label_type']=
	[
		"name"					=> __('Login Label','visual-builder'),
   		"type"					=> "radio",
  		"group"					=>  __('Login','visual-builder'),
  		"default"				=>  vb_header_default('login_label_type'),
    	"options"				=> array(
 										"hide" 				=> __('Hide','visual-builder'),
 										"text" 				=> __('Custom Text','visual-builder'),
  										"shortcode"			=> __('Shortcode','visual-builder'),
 									),
  	];
 
 	$option['login_label_text']=
	[
		"name"					=> __('Login Label Text','visual-builder'),
  		"placeholder"			=>  vb_header_default('login_label_text'),
     	"type"					=> "text",
  		"input_width"			=>  '100%',
 		"group"					=>  __('Login','visual-builder'),
   		"or_fold"				=>  array("text"  => "login_label_type"),
  	];
 	$option['login_label_shortcode']=
	[
		"name"					=> __('Login Label Shortcode','visual-builder'),
   		"type"					=> "text",
  		"input_width"			=>  '100%',
   		"or_fold"				=>  array("shortcode"  => "login_label_type"),
 		"group"					=>  __('Login','visual-builder'),
   	];
	
	$option['login_description_type']=
	[
		"name"					=> __('Login Description','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('login_description_type'),
  		"input_width"			=>  '100%',
 		"group"					=>  __('Login','visual-builder'),
    	"options"				=> array(
 										"hide" 				=> __('Hide','visual-builder'), 
										"text" 				=> __('Custom Text','visual-builder'),
  										"shortcode"			=> __('Shortcode','visual-builder'),
 									),
  	];
 
 	$option['login_description_text']=
	[
		"name"					=> __('Login Description Text','visual-builder'),
   		"type"					=> "text",
  		"placeholder"			=>  vb_header_default('login_description_text'),
   		"or_fold"				=>  array("text"  => "login_description_type"),
  		"input_width"			=>  '100%',
 		"group"					=>  __('Login','visual-builder'),
  	];
  
 	$option['login_description_shortcode']=
	[
		"name"					=> __('Login Description Shortcode','visual-builder'),
   		"type"					=> "text",
		"input_width"			=>  '100%',
   		"or_fold"				=>  array("shortcode"  => "login_excerpt_type"),
 		"group"					=>  __('Login','visual-builder'),
  	];
	
	
 
	$option['login_link_to']=
	[
		"name"					=> __('Login Link','visual-builder'),
   		"type"					=> "radio",
  		"default"			=>  vb_header_default('login_link_to'),
      	"options"				=> array(
  										"none"					=> __('None','visual-builder'),
 										"wordpress_login"		=> __('Wordpress Login','visual-builder'),
 										"woocommerce_login"	=> __('Woocommerce Login','visual-builder'),
 										"custom"				=> __('Custom Url','visual-builder'),
									),
 		'group'				=>__( 'Login', 'visual-builder' ), 
 	];
	
   	$option['login_link']=
	[
		"name"					=> __('Login Custom Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
    	"options"				=> 'url',
   		"or_fold"				=>  array("custom"  => "login_link_to"),
 		'group'					=>__( 'Login', 'visual-builder' ), 
 	];
	
	
 
		