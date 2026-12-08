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
 
		 
	$list['image']=[
		"label"					=> __('Image','visual-builder'),
   		"type"					=> "image",
		"default"				=>  ['url' => VISUALBUILDER_DIR.'assets/image/image_mini.jpg'],		

  	];
	$list['title']=[
		"label"					=> __('Title','visual-builder'),
   		"type"					=> "text",
		"label_block"			=> true ,
		"default"			=> __('Lorem ipsum dolor sit amet','visual-builder'),
		  
   	];
 
   	$list['excerpt']=[
		"label"					=> __('Excerpt','visual-builder'),
   		"type"					=> "textarea",
		"label_block"			=> true ,
		"default"			=> __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 	];
	
   	$list['link']=[
		"label"					=> __('Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		 
 	];	
	$default=array(
		[ 
			'image' => ['url' => VISUALBUILDER_DIR.'assets/image/image_mini.jpg'],		
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		],
		[
			'image' => ['url' => VISUALBUILDER_DIR.'assets/image/image_mini.jpg'],				
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 		],
		[
			'image' => ['url' => VISUALBUILDER_DIR.'assets/image/image_mini.jpg'],			
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		], 		 
		 
		 
	);	 
	$elementor['image_box_list']=
	[
		'label'				=> __('Image Box','visual-builder'),
		'type'				=> 'list',
 		 'options'			=> $list,
 		 'default'			=> $default,
		'title_field' 		=> '{{{ title }}}',		
	];
	
 	$elementor['image_size']=[
		"label"					=> __('Image Size','visual-builder'),
   		"type"					=> "select",
   		"options"				=> vb_all_image_sizes([],'elementor'),
   	];
	$elementor['image_size_second']=[
		"label"					=> __('Image Size','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "select",
   		"options"				=> vb_all_image_sizes([],'elementor'),
 		'condition'				=> ['layout!' =>["start","top","end","center"]],		
   	];

	$elementor['html_tag']= array( 
		"label"			=> __('HTML Tag','visual-builder'),
   		"type"			=> "select",
  		"preview"				=> true,
  		"options"		=> vb_html_tag_options([],'elementor')
 		  
	);	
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