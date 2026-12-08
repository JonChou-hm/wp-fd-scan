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


	 		
	if(!empty($query_category)){
		$elementor['category']=
		[
			'label'				=> __('Category','visual-builder'),
			'type'				=> 'multicheck',
			'default'			=> [''],
			'options'			=> vb_product_category_options([],'elementor')
				
		];
	}
	if(!empty($query_brand)){
		$elementor['brand']=
		[
			'label'				=> __('Brands','visual-builder'),
			'type'				=> 'multicheck',
			'default'			=> [''],
			'options'			=>  vb_product_brand_options([],'elementor')
		];
	}
	  
	
		
  	$elementor['date']=
 	[
		'label'					=> __('Date','visual-builder'),
		'type'					=> 'select',
  		'options'				=> vb_blog_date_options([],'elementor')
 	];
	
			
	$elementor['orderby']=
 	[
		'label'					=> __('Orderby','visual-builder'),
		'type'					=> 'select',
  		'options'				=> vb_product_orderby_options([],'elementor')
 			
 	];
 	 
	$elementor['order']=
 	[
		'label'					=> __('Order','visual-builder'),
		'type'					=> 'select',
   		'options'				=> vb_blog_order_options([],'elementor')
 	];
	   
	
	$elementor['query_end']= 
	[
		"type"					=> "section_end",
   	];	
	
	vb_element_builder( $this,$elementor);
	$elementor=[];