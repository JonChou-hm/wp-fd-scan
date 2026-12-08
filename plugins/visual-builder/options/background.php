<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Background 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_background_options' ) ) {
 add_filter('vb_control_options', 'vb_background_options');
function vb_background_options($control) {
 
	$option['color']= 
	[
		"name"					=> __('Background Color','visual-builder'),
 		"type"					=> "color" ,
 		"color_picker"			=> true ,
		
 
  	];		
	 
 
	$option['type']= 
	[
		"name"					=> __('Background Type','visual-builder'),
   		"type"					=> "radio",
   		"options"				=> array(
										""					=> __('None','visual-builder'),
										"gradient"			=> __('Gradient','visual-builder'),
										"image"				=> __('Image','visual-builder'),
									),
 
  
 	];	
	
	$option['gradient']= 
	[
		"name"					=> __('Background Gradient','visual-builder'),
 		"type"					=> "gradient_color" ,
 		"color_picker"			=> true ,
 		"child_or_fold"			=> array('gradient'=>'type'),
 
  	];		
	 
	$option['image']= 
	[
		"name"						=> __('Background Image','visual-builder'),
   		"type"						=> "image",
  		"child_or_fold"				=> array('image'=>'type'),
 	];	
 
	$option['start']= 
	[ 
   		"type"						=> "start",
		"child_or_fold"				=> 'type',
  	];
	
	$option['repeat']= 
	[ 
		"name"						=> __('Background Repeat','visual-builder'),
  		"type"						=> "select",
		"child_or_fold"				=> 'image',
 		"options"				=>  'background_repeat',		
		
 	];
	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["position{$id}"]= 
		[
			"name"					=> __('Background Position','visual-builder'),
			"type"					=> "select",
			"responsive"			=>	$responsive,
			"options"				=>  'background_position',		
										
		];	
	
	}
	$option['attachment']=
	[
		"name"					=> __('Background Attachment','visual-builder'),
  		"type"					=> "select",
		"child_or_fold"				=> 'image',
     		"options"				=> 'background_attachment',
  	];
	
	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["size{$id}"]= [
			"name"					=> __('Background Size','visual-builder'),
			"id"					=> "size",
			"type"					=> "select",
			"responsive"			=>	$responsive,
     		"options"				=>  'background_size',

		];	
		 
	}
	$option['end']= 
	[ 
   		"type"					=> "end",
   	];
	
 
	$control['background']=$option;
     return $control;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Background Mini
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_background_mini_options' ) ) {
 add_filter('vb_control_options', 'vb_background_mini_options');
function vb_background_mini_options($control) {
 
	$option['color']= 
	[
		"name"					=> __('Background Color','visual-builder'),
 		"type"					=> "color" ,
 		"color_picker"			=> true ,
  	];		
	 
 
	$option['type']= 
	[
		"name"					=> __('Background Type','visual-builder'),
   		"type"					=> "radio",
   		"options"				=> array(
										""					=> __('None','visual-builder'),
										"gradient"			=> __('Gradient','visual-builder'),
										"image"				=> __('Image','visual-builder'),
									),
   
 	];	
	
	$option['gradient']= 
	[
		"name"					=> __('Background Gradient','visual-builder'),
 		"type"					=> "gradient_color" ,
 		"child_or_fold"			=> array('gradient'=>'type'),
 		"color_picker"			=> true ,
  	];		
	 
	$option['image']= 
	[
		"name"						=> __('Background Image','visual-builder'),
   		"type"						=> "image",
 		"child_or_fold"				=> array('image'=>'type'),
 	];	
 
	$option['start']= 
	[ 
   		"type"						=> "start",
		"child_or_fold"				=> 'type',
  	];
	
	$option['repeat']= 
	[ 
		"name"						=> __('Background Repeat','visual-builder'),
  		"type"						=> "select",
		"child_or_fold"				=> 'image',
    		"options"				=> 'background_repeat',
 	];
	
	$option['position']= 
	[
		"name"					=> __('Background Position','visual-builder'),
		"type"					=> "select",
   		"options"				=> 'background_position',
	];	
	
 	$option['attachment']=
	[
		"name"					=> __('Background Attachment','visual-builder'),
  		"type"					=> "select",
		"child_or_fold"			=> 'image',
  		"options"				=> 'background_attachment',

 	];
	
	
	$option['size']= 
	[
		"name"					=> __('Background Size','visual-builder'),
		"id"					=> "size",
		"type"					=> "select",
 		"options"				=> 'background_size',
 	];	

 
	$option['end']= 
	[ 
   		"type"					=> "end",
   	];
	
 	$control['background_mini']=$option;
	return $control; 
	 
} 
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Background 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_background_shape_options' ) ) {
 add_filter('vb_control_options', 'vb_background_shape_options');
function vb_background_shape_options($control) {

	$option["shape"]=
	[
		"name"					=> __('Shape','visual-builder'),
		"type"					=> "select",
		"preview"				=> true, 
 		"options"				=>[	''=>__('None','visual-builder'),
									'concave-cut-top'=>__('Concave Cut Top','visual-builder'),
									'concave-cut-bottom'=>__('Concave Cut Bottom','visual-builder'),
									'convex-cut-top'=>__('Convex Cut Top','visual-builder'),
									'convex-cut-bottom'=>__('Convex Cut Bottom','visual-builder'),
 									],
	]; 
	
	
	
	
	$option["offset"]=
	[
		"name"					=> __('Offset','visual-builder'),
		"type"					=> "multi_options" ,
		"side_full_width"		=> true,
		"name_bottom"		 	=> true,
		"flex"		 			=> true,
		"preview"				=> true,
		"number_set"		 	=> true,
			"child_or_fold"			=>  'shape',
 		"options"				=>  'padding',
	];
	 	 
					
	$option["left"]=
	[ 
	
		"name"					=> is_rtl()?__('Cut Right','visual-builder'):__('Cut Left','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','%'=>'%' ],
		"range"					=>  true,
		"min"					=>  '-250',
		"max"					=>  '200', 
		"range_%"				=>  true,
		"min_%"					=>  '-200',
		"max_%"					=>  '200',
		"step_%"				=>  1,
		"preview"				=>true,
		"size_picker"			=> "space_size",
		"child_or_fold"			=>  'shape',
	]; 
	$option["right"]=
	[ 
	
		"name"					=> is_rtl()?__('Cut Left','visual-builder'):__('Cut Right','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','%'=>'%' ],
		"range"					=>  true,
		"min"					=>  '-250',
		"max"					=>  '250', 
		"min_%"					=>  '-200',
		"range_%"				=>  true,
		"max_%"					=>  '200',
		"step_%"				=>  1,
		"preview"				=>true,
		"size_picker"			=> "space_size",
		"child_or_fold"			=>  'shape',
	]; 
	 
  	$option["radius"]=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
 		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
  		"options"				=> 'radius',
			"child_or_fold"			=>  'shape',
 	]; 	
	 
 
 	$control['background_shape']=$option;
	return $control; 
}
}
 