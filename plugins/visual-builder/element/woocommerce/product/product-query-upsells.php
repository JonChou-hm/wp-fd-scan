<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
$option['query_start']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_start",
   	];	
	$option['posts_per_page']=
	[
		'name'			=> __('Posts Per Page','visual-builder'),
		'type'			=> 'number',
		'default'			=> '6',
		'placeholder'			=> '6',
  	];
	 
	
 	 
	$option['orderby']=
 	[
		'name'			=> __('Orderby','visual-builder'),
		'type'			=> 'select',
		'options'		=>   array(
								''      	   => __('Default', 'visual-builder'),
								'date'         => __('Date', 'visual-builder'),
								'title'        => __('Title', 'visual-builder'),
 								'price'        => __('Price (Low to High)', 'visual-builder'),
 								'popularity'   => __('Popularity', 'visual-builder'),
 								'rating'       => __('Rating', 'visual-builder'),
								'rand'         => __('Random', 'visual-builder'),
 								'menu_order'   => __('Menu Order', 'visual-builder'),
   
							),
 			
 	];
 	 
	$option['order']=
 	[
		'name'			=> __('Order','visual-builder'),
		'type'			=> 'select',
		'options'		=> 'blog_order',
 			
 	];
	   
	
	$option['query_end']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_end",
   	];	