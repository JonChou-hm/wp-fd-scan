<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	 
																	Product Cat Query
	 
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
	 
	$option['source']=
	[
		'name'					=> __('Source','visual-builder'),
		'type'					=> 'radio',
		'options'				=> array(
										'' 						=> __( 'Show All','visual-builder'),
										'by_id' 				=> __( 'Manual Selection','visual-builder'),
										'by_parent' 			=> __( 'By Parent','visual-builder'),
										'current_subbrands' => __( 'Current Subbrands','visual-builder'),
									),
	];
	 
	$option['brands']=
	[
		'name'				=> __('Brands','visual-builder'),
		'type'				=> 'multicheck',
		'options'			=> 'product_brand_id',
		'or_fold'			=> ['by_id'=>'source'],
	];
 
	$option['parent']=
	[
		'name'				=> __('Parent','visual-builder'),
		'type'				=> 'select',
		'options'			=> 'product_brand_id',
		'change_options'	=> [0=>__( 'Only Top Level', 'visual-builder' ) ],
		'or_fold'			=> ['by_parent'=>'source'],
	];
 
   
	$option['orderby']=
 	[
		'name'					=> __('Orderby','visual-builder'),
		'type'					=> 'select',
		'options'				=> array(
										'name'			=> __( 'Name','visual-builder'),
										'slug'			=> __( 'Slug','visual-builder'),
										'description'	=> __( 'Description','visual-builder'),
										'count'			=> __( 'Count','visual-builder'),
									)
 	];
 
	$option['order']=
 	[
		'name'					=> __('Order','visual-builder'),
		'type'					=> 'select',
		'options'				=> 'blog_order',
 			
 	];
	   
	$option['hide_empty']=
 	[
		'name'					=> __('Hide Empty','visual-builder'),
		'type'					=> 'switcher',
   	];
	 
	$option['query_end']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_end",
   	];	