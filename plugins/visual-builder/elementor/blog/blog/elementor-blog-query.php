<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	 
																	Blog Query

*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$elementor=[];
 	$elementor['query_start']= 
	[
		"label"					=>  __('Query','visual-builder'),
		"type"					=> "section_start",
   	];	
	
	$elementor['posts_per_page']=
	[
		'label'					=> __('Posts Per Page','visual-builder'),
		'type'					=> 'number',
		'default'				=> '6',
		'placeholder'			=> '6',
  	];
	 
	if(!empty($query_category)){
		$elementor['category']=
		[
			'label'					=> __('Category','visual-builder'),
			'type'					=> 'multicheck',
			'options'				=> vb_blog_category_options([],'elementor'),
				
		];
	}
	if(!empty($related_type)){
		$elementor['related_type']=
		[
			'label'					=> __('Related Type','visual-builder'),
			'type'					=> 'radio',
			'default'				=> '',
			'options'				=> array(
											''			=> __('Default','visual-builder'),
											'recent'	=>  __('Recent' ,'visual-builder'),
											'category'	=> __('Category' ,'visual-builder'),
											'tags'		=> __('Tags' ,'visual-builder'),
										)
				
		];
	}
	
 	$elementor['date']=
 	[
		'label'					=> __('Date','visual-builder'),
		'type'					=> 'select',
		'options'				=> vb_blog_date_options([],'elementor'),
 			
 	];
	$elementor['orderby']=
 	[
		'label'					=> __('Orderby','visual-builder'),
		'type'					=> 'select',
		'options'				=> vb_blog_orderby_options([],'elementor'),
 			
 	];
 	 
	$elementor['order']=
 	[
		'label'					=> __('Order','visual-builder'),
		'type'					=> 'select',
		'options'				=> vb_blog_order_options([],'elementor'),
 			
 	];
	  
	$elementor['ignore_sticky_posts']=
	[
		'label'					=> __('Ignore Sticky Posts','visual-builder'),
		'type'					=> 'switcher',
		"default"				=> 'yes',
 		
	];
	
	$elementor['query_end']= 
	[
		"label"					=>  __('Query','visual-builder'),
		"type"					=> "section_end",
   	];	
	vb_element_builder( $this,$elementor);
	$elementor=[];