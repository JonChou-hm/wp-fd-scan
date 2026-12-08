<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	 
																	Product Query
	 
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
			'options'				=> 'product_category',
		];
	}
	if(!empty($query_brand)){
		$option['brand']=
		[
			'name'				=> __('Brands','visual-builder'),
			'type'				=> 'multicheck',
			'options'			=> 'product_brand',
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
		'options'				=> 'product_orderby',
 			
 	];
 	 
	$option['order']=
 	[
		'name'					=> __('Order','visual-builder'),
		'type'					=> 'select',
		'options'				=> 'blog_order',
 			
 	];
	   
	
	$option['query_end']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_end",
   	];	