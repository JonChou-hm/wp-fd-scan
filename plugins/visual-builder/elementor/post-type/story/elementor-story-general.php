<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Elementor Blog General
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor=[];
	$elementor['general_start']= 
	[
		"label"					=>  __('General','visual-builder'),
		"type"					=> "section_start",
   	];	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$elementor['image']=
	[
		'label'					=> __('Image','visual-builder'),
		'type'					=> 'switcher',
		'name_bold'				=> true,
		"default"				=> 'show',
		'return_value'			=> 'show',
	];
	
	$elementor['image_size']=
	[
		"label"					=> __('Image Size','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_all_image_sizes([],'elementor'),
		'condition'				=>['image'=>'show'],
	];
	
 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$elementor['post_title']=
	[
		'label'					=> __('Post Title','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
 	]; 
		
	$elementor['post_title_tag']= 
	[ 	
		"label"					=> __('Post Title HTML Tag','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_html_tag_options([],'elementor'),
		'condition'				=>['post_title'=>'show'],
	];
		
	$elementor['post_title_length']= 
	[ 	
		"label"					=> __('Post Title Length','visual-builder'),
		"type"					=> "number",
		'condition'				=>['post_title'=>'show'],
	];
	
 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Story
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$elementor['story_auto']=
	[
		'label'					=> __('Story Auto Play','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> true,
		'separator'				=> 'before',
		'name_bold'				=> true,
  	]; 
		
	$elementor['story_duration']=
	[
		"label"					=> __('Duration Time','visual-builder'),
 		"placeholder"			=>  '10000', 
 		"type"					=> "number",
   	]; 	 
		
		
   
	$elementor['story_title_length']= 
	[ 	
		"label"					=> __('Story Title Length','visual-builder'),
		"type"					=> "number",
		'separator'				=> 'before',
 	];
 
	$elementor['story_excerpt_length']= 
	[ 	
		"label"					=> __('Story Excerpt Length','visual-builder'),
		"type"					=> "number",
		'separator'				=> 'before',
 	];
 	$elementor['story_like']=
	[
		'label'					=> __('Story Like','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
 	]; 
		

/*****************************************************************************************************************************************************
*****************************************************************************************************************************************************
	
																Elementor Blog General End
																			
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$elementor['general_end']= 
	[
		"label"					=>  __('General','visual-builder'),
		"type"					=> "section_end",
   	];	
	vb_element_builder( $this,$elementor);

	$elementor=[];