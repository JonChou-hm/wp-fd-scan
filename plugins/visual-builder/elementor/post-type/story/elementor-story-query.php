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
	  
	$elementor['query_end']= 
	[
		"label"					=>  __('Query','visual-builder'),
		"type"					=> "section_end",
   	];	
	vb_element_builder( $this,$elementor);
	$elementor=[];