<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Post Style 
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	
	$option['image_style_options']=
	[
   		"name"					=> __('Post Image Style','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "image_style", 
   		"group"					=> __('Post Style','visual-builder'),
   		"remove_options"		=> array(
										'image_style_heading',  
										'image_align',  
										'image_width_second',  
										'image_max_width_second',  
 										'image_stretch',  
										'image_height',  
										'image_height_second',  
										'image_ratio',  
										'image_ratio_second',  
										'object_fit',  
										'object_position',
										//'image_opacity',   
										//'image_hover_opacity'   
		
   									),
	];	
	 
	
	$option['image_style_options']["change_options"]['image_style']["change_options"]['image_hover']['options']=['notread' => __('Not Read','visual-builder')];
	$option['image_style_options']["change_options"]['image_style']["change_options"]['image_border']['options']= 'border_gradient_mini' ;
	$option['image_style_options']["change_options"]['image_style']["change_options"]['image_hover_border']['options']= 'border_gradient_mini' ;
	$option['image_style_options']["change_options"]['image_style']["add_options"][10]=['image_notread_border'=>
	[
		"name"					=> __('Border','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"number_set"		 	=> true,
		"side_full_width" 	 	=> true,
		"or_fold"				=> array('notread' => 'image_hover') ,
  		"options"				=> 'border_gradient_mini',
   		"group"					=> __('Post Style','visual-builder'),
		
	]];
	 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
  	$option['title_style']=
	[
  		"name"					=>  __('Post Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "according",
		"preview"				=> 	true,
  		"group"					=>  __('Post Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		 => array(
 										'title_style_heading',
										'title_space',
										'title_align',
										'title_typography_second',
									), 
  	];	  
	
	$option['title_style']['change_options']['title_color']['type']= 'gradient_color';	
	$option['title_style']['change_options']['title_hover_color']['type']= 'gradient_color';	
	
	