<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

														 	 Elementor Product General
																		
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
		
	$elementor['image_second']=
	[
		'label'					=> __('Image','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'name_bold'				=> true,
		"default"				=> 'show',
		'return_value'			=> 'show',
		'condition'				=> ['layout!' =>["start","top","end","center"]],
	];
	 
	$elementor['image_size_second']=
	[
		"label"					=> __('Image Size in Second Layout','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_all_image_sizes([],'elementor'),
		'condition'				=> ['layout!' =>["start","top","end","center"],'image_second' => "show"],

	];

	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['category_title']=
	[
		'label'					=> __('Category Title','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
	];
 	$elementor['category_title_tag']= 
	[	
		"label"					=> __('Category Title HTML Tag','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_html_tag_options([],'elementor'),
		'condition'				=>['category_title'=>'show'],
	];
	
 	$elementor['category_count']= 
	[	
		"label"					=> __('Category Count','visual-builder'),
		'type'					=> 'switcher',
		'separator'				=> 'before',
		'default'				=> 'show',
		
		'return_value'			=> 'show',
		"options"				=> vb_html_tag_options([],'elementor'),
		'condition'				=>['category_title'=>'show'],
 	
	];
		 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Elementor Product General End
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$elementor['general_end']= 
	[
 		"type"					=> "section_end",
   	];	
	vb_element_builder( $this,$elementor);
	$elementor=[];