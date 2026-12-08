<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	 
																	Story Query
	 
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
	  
 
	$option['query_end']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_end",
   	];	