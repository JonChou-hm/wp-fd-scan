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
	if(!empty($second)){
		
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
			'condition'				=>['image_second'=>'show'],
  		];

	}
	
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
	
																	Excerpt
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$elementor['excerpt']=
	[
		'label'					=> __('Excerpt','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
  	];	
	if(!empty($second)){
	$elementor['excerpt_second']=
	[
		'label'					=> __('Excerpt','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
 		'name_bold'				=> true,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
		'return_value'			=> 'show',
				
	];	
	}	
	$elementor['excerpt_length']= 
	[ 	
		"label"					=> __('Excerpt Length','visual-builder'),
		"type"					=> "number",
		 
	];
	if(!empty($second)){
		$elementor['excerpt_length']['conditions']= array(
 				'relation'	=> 'or',
 				'terms'		=> array(
								array(
										'name' => 'excerpt',
										'operator' => '==',
										'value' => 'show'
								),
								array(
										'name' => 'excerpt_second',
										'operator' => '==',
										'value' => 'show'
								),
							),
						);
	}else{
		$elementor['excerpt_length']['condition']=['excerpt' => 'show'];
		
	}
 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	 Post Meta
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$meta_default=
	[
		['type' =>  'author'],
		['type' =>  'category'],
		['type' =>  'date'], 	
	];	 
	$elementor['post_meta']=
	[
		'label'					=> __('Meta','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
 	];
	if(!empty($second)){
	$elementor['post_meta_second']=
	[
		'label'					=> __('Meta','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'name_bold'				=> true,
		'return_value'			=> 'show',
 	];	
	}
	 	 
	$elementor['meta']=
	[
		"label"					=> __('Meta Data','visual-builder'),
		"type"					=> "list",
		"full_width"			=> true,
		"preview_title"			=> 'type',
		"options"				=> vb_blog_meta_elementor(),
 		"default" 				=> $meta_default,
	];
 		
	
	if(!empty($second)){
		$elementor['meta']['conditions']=  array(
										'relation'	=> 'or',
										'terms'		=> array(
														array(
																'name' => 'post_meta',
																'operator' => '==',
																'value' => 'show'
														),
														array(
																'name' => 'post_meta_second',
																'operator' => '==',
																'value' => 'show'
														),
													),
									);
	}else{
		$elementor['meta']['condition']=['excerpt' => 'show'];
		
	}		
	$elementor['meta_separator']= 
	[
		"label"					=> __('Meta Separator Between','visual-builder'),
		"type"					=> "select",
		"default"				=> "",
		'condition'				=> ['post_meta'=>'show'],
		"options"				=>  vb_separator_options([],'elementor'),
	]; 
 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Read More
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$elementor['read_more']=
	[
		'label'					=> __('Read More','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'return_value'			=> 'show',
		'name_bold'				=> true,
		"separator"				=> "before",
	];	
	if(!empty($second)){
 	$elementor['read_more_second']=
	[
		'label'					=> __('Read More','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'return_value'			=> 'show',
		'name_bold'				=> true,
	];	
	}
	$elementor['read_more_text']=
	[
		"name"					=> __('Custom "Read More" Text','visual-builder'),
		'type'					=> 'text',
		"placeholder"			=>vb_translate_default('read_more'),
		'condition'				=>['read_more'=> 'show'],
	 	
 	];

	if(!empty($second)){
		$elementor['read_more_text']['conditions']=  array(
										'relation'	=> 'or',
										'terms'		=> array(
														array(
																'name' => 'read_more',
																'operator' => '==',
																'value' => 'show'
														),
														array(
																'name' => 'read_more_second',
																'operator' => '==',
																'value' => 'show'
														),
													),
									);
	}else{
		$elementor['read_more_text']['condition']=['read_more' => 'show'];
		
	}		 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Badge
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$elementor['category_badge']=
	[
		'label'					=> __('Category','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'return_value'			=> 'show',
		'name_bold'				=> true,
		"separator"			=> "before",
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