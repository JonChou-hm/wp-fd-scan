<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
/*****************************************************************************************************************************************************
																Post Module Start 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_module_start' ) ) {
function vb_post_module_start($module=[]){
  	global $post_data;
 	$post_type = vb_empty($post_data,'post_type','post');
	
	if($post_type=='image_box'){
		vb_image_box_module_start($module);
	}
	
	 if($post_type=='post'){
		vb_blog_module_start($module);
	 }

	if($post_type=='product'){
		vb_product_module_start($module);
	 }
	 if($post_type=='product_cat'){
		vb_product_cat_module_start($module);
	 }
	if($post_type=='product_brand'){
  		vb_product_brand_module_start($module);
	 }
}
}
/*****************************************************************************************************************************************************
																Post Module Top 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_module_top' ) ) {
function vb_post_module_top($module=[]){
  	global $post_data;
	$post_type = vb_empty($post_data,'post_type','post');
	
	if($post_type=='image_box'){
		vb_image_box_module_top($module);
	}
	if($post_type=='post'){
 		vb_blog_module_top($module);
	}
	
	if($post_type=='product'){
  		vb_product_module_top($module);
	 }
	 if($post_type=='product_cat'){
  		vb_product_cat_module_top($module);
	 }
	  if($post_type=='product_brand'){
  		vb_product_brand_module_top($module);
	 }
}
}

/*****************************************************************************************************************************************************
																Post Module End 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_module_end' ) ) {
function vb_post_module_end($module=[]){
  	global $post_data;
	$post_type = vb_empty($post_data,'post_type','post');
	if($post_type=='image_box'){
		vb_image_box_module_end($module);
	}
	if($post_type=='post'){
 		vb_blog_module_end($module);
	}
	if($post_type=='product'){
		vb_product_module_end($module);
	 }
	if($post_type=='product_cat'){
		vb_product_cat_module_end($module);
	 }
	 if($post_type=='product_brand'){
  		vb_product_brand_module_end($module);
	 }
}
}

/*****************************************************************************************************************************************************
																Post Module End 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_module_center' ) ) {
function vb_post_module_center($module=[]){
  	global $post_data;
	$post_type = vb_empty($post_data,'post_type','post');
	
	if($post_type=='image_box'){
		vb_image_box_module_center($module);
	}
	if($post_type=='post'){
 		vb_blog_module_center($module);
	}
	if($post_type=='product_cat'){
		vb_product_cat_module_center($module);
	 }
	if($post_type=='product_brand'){
  		vb_product_brand_module_center($module);
	 }
	
}
}


 
