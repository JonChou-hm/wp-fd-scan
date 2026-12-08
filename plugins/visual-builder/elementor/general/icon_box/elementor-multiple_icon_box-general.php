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
 
		 
	$list['icon']=[
		"label"					=> __('Icon','visual-builder'),
   		"type"					=> "vb_icon",
 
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
			'icon' => ['icon' => 'vbicon-star'],			
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		],
		[
			'icon' => ['icon' => 'vbicon-star'],			
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 		],
		[
			'icon' => ['icon' => 'vbicon-star'],			
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		], 		 
		 
		 
	);	 
	$elementor['icon_box_list']=
	[
		'label'				=> __('Image Box','visual-builder'),
		'type'				=> 'list',
 		 'options'			=> $list,
 		 'default'			=> $default,
		'title_field' 		=> '{{{ title }}}',		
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