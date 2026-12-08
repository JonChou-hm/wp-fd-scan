<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	thumbnail Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_thumbnail_style_options' ) ) {
add_filter('vb_control_options', 'vb_thumbnail_style_options');
function vb_thumbnail_style_options($control) {
	


 
	$option['{{ID}}thumbnail_style_heading']=
	[
  		"name"					=>  __('Thumbnail Style','visual-builder'),
  		"type"					=> "heading",
		"preview"				=> 	true,
	];	 
   
  
	foreach (vb_repsonsive_array() as $id =>$responsive) { 
 
  		
	$option['{{ID}}thumbnail_width'.$id]= 
	[
		"name"					=> __('Thumbnail Width','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','%'=>'%' ],
		"range"					=>  true,
		"max"					=>  '200',
		"range_%"				=>  true,
		"max_%"					=>  '100',
		"step_%"				=>  '1',
		"group"					=>  __('Thumbnail Style','visual-builder'),
		"responsive"			=> $responsive,
		"and_fold"				=> array( 
										"auto" 			=> "image_stretch" ,
										"vertical" 		=> "layout" ,
 		),		
 	]; 	
		 
	
	$option['{{ID}}thumbnail_ratio'.$id]=
	[
		"name"					=> __('Thumbnail Ratio','visual-builder'),
   		"type"					=> "number",
   		"range"					=> true, 
  		"max"					=> '2', 
		"step"					=> '0.01',
   		"and_unfold"			=> array( 
		
										"vertical" 			=> "{{ID}}layout" ,
 										"ratio" 			=> "{{ID}}image_stretch" ,
 		),		
  		"responsive"			=> $responsive,
		
   	];				  
	}
 	$option['{{ID}}thumbnail_object_fit']=[
		"name"					=> __('Object Fit','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
  		"options"				=>  array(
										''			=>	__('Default','visual-builder'),
										'fill'			=>	__('Fill','visual-builder'),
										'cover'			=>	__('Cover','visual-builder'),
										'contain'			=>	__('Contain','visual-builder'),
 									),
						
											 
  
	]; 	
	
 
 	$option['{{ID}}thumbnail_object_position']=[ 
		"name"					=> __('Object Fit Position','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
 		"or_fold"				=> array('cover'=>'{{ID}}thumbnail_object_fit'),
 		"options"			=>  'object_position',
 	]; 	
 
	$option['{{ID}}thumbnail_style']=
	[
		"name"					=>  __('Thumbnail Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	'{{ID}}thumbnail_',
		"icon"					=> 	'vb_icn_style',
		"options"				=> 	'image_mini_style',
		"remove_options"		=> 	['{{ID}}thumbnail_padding'],
 	];   	
	$option['{{ID}}thumbnail_style']['change_options']['{{ID}}thumbnail_hover']['change_options']['hover']= __('Hover & Active','visual-builder');

	$control['thumbnail_style']=$option;
  	 return $control; 

 

}
} 