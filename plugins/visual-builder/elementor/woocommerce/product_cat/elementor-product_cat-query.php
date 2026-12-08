<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	 
																	Product Query
	 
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
	 
	$elementor['source']=
	[
		'label'					=> __('Source','visual-builder'),
		'type'					=> 'select',
		'options'				=> array(
										'' 						=> __( 'Show All','visual-builder'),
										'by_id' 				=> __( 'Manual Selection','visual-builder'),
										'by_parent' 			=> __( 'By Parent','visual-builder'),
										'current_subcategories' => __( 'Current Subcategories','visual-builder'),
									),
	];
	 
	$elementor['categories']=
	[
		'label'				=> __('Categories','visual-builder'),
		'type'				=> 'multicheck',
		'options'			=> vb_product_cat_id_options([],'elementor'),
		'condition'			=> ['source'=>'by_id'],
	];

	$elementor['parent']=
	[
		'label'				=> __('Parent','visual-builder'),
		'type'				=> 'select',
		'options'			=> vb_product_cat_id_options([],'elementor'),
		'change_options'	=> [0=>__( 'Only Top Level', 'visual-builder' ) ],
		'condition'			=> ['source'=>'by_parent'],
	];
 
	$elementor['orderby']=
 	[
		'label'					=> __('Orderby','visual-builder'),
		'type'					=> 'select',
  		'options'				=>  array(
										'name'			=> __( 'Name','visual-builder'),
										'slug'			=> __( 'Slug','visual-builder'),
										'description'	=> __( 'Description','visual-builder'),
										'count'			=> __( 'Count','visual-builder'),
									)
 	];
 	 
	$elementor['order']=
 	[
		'label'					=> __('Order','visual-builder'),
		'type'					=> 'select',
   		'options'				=> vb_blog_order_options([],'elementor')
 	];
	   
   
	$elementor['hide_empty']=
 	[
		'label'					=> __('Hide Empty','visual-builder'),
		'type'					=> 'switcher',
	];
	
	$elementor['query_end']= 
	[
		"type"					=> "section_end",
   	];	
	
	vb_element_builder( $this,$elementor);
	$elementor=[];	