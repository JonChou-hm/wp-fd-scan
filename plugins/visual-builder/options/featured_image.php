<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Featured Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_featured_image_options' ) ) {
add_filter('vb_control_options', 'vb_featured_image_options');
function vb_featured_image_options($control ) {

	$option['featured_image_start']=
	[
		'name'					=> __('Featured Image','visual-builder'),
		'type'					=> 'according_start',

	];
	$option['featured_image']=
	[
		'name'					=> __('Featured Image','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'hide',
		'none'					=> 'hide',
		'name_bold'				=> true,
		'options'				=> array(
									'show'=> __('Show','visual-builder'),
									'hide'=> __('Hide','visual-builder'),
								),
				
	];
	$option['featured_image_show_start']=
	[
 		'type'					=> 'start',
		'or_fold'				=> ['show'=>'featured_image'],
 	];
	$option['featured_image_type']=
	[
		'name'					=> __('Featured Image Type','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'slider',
		'none'					=> 'hide',
		'none'					=> 'hide',
 		'options'				=> array(
										"slider"	=> __('Visual Slider','visual-builder'),
										"image"		=> 	__('Custom Image','visual-builder'),
										"src"		=> __('Image Src','visual-builder'),
									),
				
	];	
 
 
 	$option['featured_image_slider']=
	[
		'name'					=> __('Select a Slider','visual-builder'),
		'type'					=> 'select',
		'options'					=> 'visualslider',
		'or_fold'				=> ['slider'=> 'featured_image_type'],
 				
	];
	$option['featured_image_image']=
	[
		'name'					=> __('Custom Image','visual-builder'),
		'type'					=> 'image',
		'or_fold'				=> ['image'=> 'featured_image_type'],
	];	
	
	$option['featured_image_image_size']=
	[
		'name'					=> __('Image Size','visual-builder'),
		'type'					=> 'select',
		'options'				=> 'image_size',
		'or_fold'				=> ['image'=> 'featured_image_type'],
	];	
	
	$option['featured_image_src']=
	[
		'name'					=> __('Image Src','visual-builder'),
		'type'					=> 'text',
		'input_width'			 => '100%',
		'or_fold'				=> ['src'=> 'featured_image_type'],
	];	
	 
	$option['featured_image_link']=
	[
    	"name"					=> __('Featured Image Link','visual-builder'),
    	"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"		=> true,
     	"options"				=> 'url',
		"or_fold"					=> array('src'=>'featured_image_type' ,'image'=>'featured_image_type'),
 	];
	$option['featured_image_show_end']=
	[
 		'type'					=> 'end',
		'or_fold'				=> ['show'=>'featured_image'],
 	];
	 
 	$option['featured_image_end']=
	[
		'name'					=> __('Featured Image','visual-builder'),
		'type'					=> 'according_end',

	];
	 
	$control['featured_image']=$option;
  	 return  $control; 


}
} 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	thumbnail Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_featured_image_style_options' ) ) {
add_filter('vb_control_options', 'vb_featured_image_style_options');
function vb_featured_image_style_options($control ) {

	$option['featured_image_style_start']= 
	[

		"type"					=> "start",
		'or_fold'				=> ['show'=> 'featured_image'],
		"group"					=> __('Image Style','visual-builder'),
 
 		 
  	];	
	$option['featured_image_style_heading']= 
	[
		"name"					=>  __('Featured Image Style','visual-builder'),
		"type"					=> "heading",
		"group"					=> __('Image Style','visual-builder'),
 
 		 
  	];	
 
 
		
  	$option['featured_image_width']=
	[
		"name"					=> __('Featured Image Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
		"preview"				=> true,
		"group"					=> __('Image Style','visual-builder'),

   	];
 	$option['featured_image_object_fit']=
	[
		"name"					=> __('Object Fit','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
		"group"					=> __('Image Style','visual-builder'),
		"or_fold"				=> array('src'=>'featured_image_type' ,'image'=>'featured_image_type'),
  		"options"				=>  array(
										''			=>	__('Default','visual-builder'),
										'fill'			=>	__('Fill','visual-builder'),
										'cover'			=>	__('Cover','visual-builder'),
										'contain'			=>	__('Contain','visual-builder'),
 									),
						
											 
  
	]; 	
	
 
 	$option['featured_image_object_position']=
	[ 
		"name"					=> __('Object Fit Position','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
		"group"					=> __('Image Style','visual-builder'),
 		"or_fold"				=> array('cover'=>'featured_image_object_fit'),
 		"options"				=> 'object_position',
		
 	]; 	
  	$option[ "featured_image_hover"]=
	[
 		"type"					=> "hover",
		"group"					=> __('Image Style','visual-builder'),
		"preview"				=> true,
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	

 	foreach (vb_hover_array() as $id =>$hover) {
  
		$option["featured_image_{$id}border"]=
		[
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>  true,
			"number_set"		 	=> true,
 			"side_full_width" 	 	=>  true,
 			"or_fold"				=>	array($hover => "featured_image_hover") ,
			"options"				=>  'border',
		"group"					=> __('Image Style','visual-builder'),
		]; 	
	   
		$option["featured_image_{$id}shadow"]=
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
 			"side_full_width"		=> true,
  			"or_fold"				=> array($hover => "featured_image_hover") ,
   			"options"				=> 'shadow',
		"group"					=> __('Image Style','visual-builder'),
		]; 	
	}
	$option["featured_image_radius"]= 
	[
		"name"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
		"number_set"		  	=> true,
		"group"					=> __('Image Style','visual-builder'),
  		"options"				=>  'radius',
	]; 	
	
	$option['featured_image_style_end']= 
	[

		"type"					=> "end",
   
 		 
  	];	
	$control['featured_image_style']=$option;
  	 return $control; 


}
} 