<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav Social - General
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
	$option['social_heading']= 
	[
		"name"					=> __('Social Icons','visual-builder'),
   		"type"					=> "heading",
  	];
 
   	$option['social_list']=[
		"name"					=> __('Social Icons List','visual-builder'),
   		"type"					=> "radio",
   		"default"				=>  vb_element_default( 'social_list'),
  		"options"				=> array(
										"default" 			=> __('default','visual-builder'),
 										"custom"			=> __('Custom','visual-builder'),
										),
   	];
  	$list['icon']=[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
  		"preview"					=>true,
 		"recommended"			=> "social_icons",
  	];
   
 
   	$list['link']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "text",
   		"input_width"					=> "100%",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
 		 
 	];
		 
  	$list['social_background']=
	[
		"name"					=> __('Background Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
  	];	
	
  	$list['social_color']=
	[
		"name"					=> __('Icon Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
  	];	
	
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
			"icon"		=> "vbicon-youtube",
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"icon"		=> "vbicon-instagram",
   			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"icon"		=> "vbicon-facebook",

 			), 		 
		 
		 
	);	
	
	 
	
 	$option['social']=
	[
		"name"					=> __('Social Icons','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview"				=> true,
   		"preview_title"				=> 'icon',
   		"options"				=> $list,
 		"or_fold"				=>array( 'custom' => 'social_list'),
		"default" 				=>$default,
	];
  	$option['is_external' ]=
	[
		"name"			=> __('Open in new window','visual-builder'),			
		"type"			=> "checkbox",
	];
	
	$option['nofollow' ]=
	[
		"name"			=> __('Add nofollow','visual-builder'),			
		"type"			=> "checkbox",
	];	