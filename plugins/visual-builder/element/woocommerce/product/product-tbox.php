<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Product Title Box
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['tbox_start']=
	[
		"name"					=> __( 'Title Box ','visual-builder'),
		"type"					=> "according_start",
 
	]; 
 
	$option['tbox']=
	[
		"name"					=> __( 'Title Box ','visual-builder'),
		"type"					=> "total_control",
		"options"				=> 'tbox',
		"default"				=>  array('tbox_text'=>!empty($tbox_text)?$tbox_text:vb_translate_default('products')),
		"remove_options"		=> [ 'tbox_heading'],
	]; 
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	 
																	Product Tab
	 
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
	if(!empty($tab)){
	
		$tabs['tab_text']= 
		[
			'name'					=> __( 'Title Tab ','visual-builder'),
			'type'					=> 'text',
			'input_width'			=> '100%',
			'default'				=> vb_translate_default('tab'),
			'placeholder'			=> vb_translate_default('tab'),
 		];
		
		$tabs['tab_icon']= 
		[
			'name'					=> __( 'Title Tab Icon', 'visual-builder' ),
			'type'					=> 'icon',
			'or_fold'				=>['icon'=>'tab_icon_type'],
		]; 
		$tabs['tab_image']= 
		[
			'name'					=> __( 'Title Tab Image', 'visual-builder' ),
			'type'					=> 'image',
			'or_fold'				=>['image'=>'tab_icon_type'],
		]; 
		$tabs['category']= 
		[
			'name'					=> __( 'Category', 'visual-builder' ),
			'type'					=> 'select',
			"options"				=>  'product_category',	
		]; 
		$tabs['brand']= 
		[
			'name'					=> __( 'Brands', 'visual-builder' ),
			'type'					=> 'select',
			"options"				=>  'product_brand',	
		]; 
	 
	 
		$tabs['date']= 
		[
			'name' 					=> __( 'Date',  'visual-builder' ),
			'type'					=> 'select',
			"options"				=>  'blog_date',	
		];
		$tabs['orderby']= 
		[
			'name' 					=> __( 'Orderby',  'visual-builder' ),
			'type'					=> 'select',
			"options"				=>  'product_orderby',	
		];
		$tabs['order']= 
		[
			'name' 					=> __( 'Order',  'visual-builder' ),
			'type'					=> 'select',
			"options"				=>  'blog_order',	
		]; 
		
		$option['tab']=  
		[
			'type' 					=> 'total_control',
			"options"				=> 'tab',
			"change_options"		=> ['tabs'=>['options'=>$tabs]],
 		];
	 	if(empty($disable_ajax)){
	 		$option['tab']["remove_options"] =  ['disable_ajax'];
		}
	}
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	 
																	View All
	 
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	if(!empty($view_all)){
 		$option['view_all']=
		[
			"type"					=> "total_control",
			"options"				=> 'view_all',
 		];
	}
	
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														Elementor Product Title Box End
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['tbox_end']= 
	[
 		"type"					=> "according_end",
   	];	
