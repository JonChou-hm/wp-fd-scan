<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	 
																	Blog Query
	 
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$option['query_start']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_start",
   	];	
	$option['posts_per_page']=
	[
		'name'					=> __('Posts Per Page','visual-builder'),
		'type'					=> 'number',
		'default'				=> '6',
		'placeholder'			=> '6',
  	];
	 
	if(!empty($query_category)){
		$option['category']=
		[
			'name'					=> __('Category','visual-builder'),
			'type'					=> 'multicheck',
			'options'				=> 'blog_category',
				
		];
	}
	if(!empty($related_type)){
		$option['related_type']=
		[
			'name'					=> __('Related Type','visual-builder'),
			'type'					=> 'radio',
			'default'				=> '',
			'options'				=> array(
										''	=> __('Default','visual-builder'),
										'recent'	=>  __('Recent' ,'visual-builder'),
										'category'	=> __('Category' ,'visual-builder'),
										'tags'		=> __('Tags' ,'visual-builder'),
						  
										)
				
		];
	}
	
 	$option['date']=
 	[
		'name'					=> __('Date','visual-builder'),
		'type'					=> 'select',
		'options'				=> 'blog_date',
 			
 	];
	$option['orderby']=
 	[
		'name'					=> __('Orderby','visual-builder'),
		'type'					=> 'select',
		'options'				=> 'blog_orderby',
 			
 	];
 	 
	$option['order']=
 	[
		'name'					=> __('Order','visual-builder'),
		'type'					=> 'select',
		'options'				=> 'blog_order',
 			
 	];
	  
	$option['ignore_sticky_posts']=
	[
		'name'					=> __('Ignore Sticky Posts','visual-builder'),
		'type'					=> 'switcher',
		"default"				=> 1,
 		
	];
	
	$option['query_end']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_end",
   	];	