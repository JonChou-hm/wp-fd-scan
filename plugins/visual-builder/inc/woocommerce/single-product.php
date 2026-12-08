<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Single Post Builder Config
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_single_product_builder_config' ) ) {
 function vb_single_product_builder_config(){
if ( function_exists( "is_woocommerce" ) ) {
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
	$post_type= get_post_type($post_id);
   	$main_footer_slug = vb_option('vb_admin_product','single_product');
   	$main_footer_id= vb_post_id_by_slug($main_footer_slug, 'vb_single_product');

 	$visualbuilder = !empty($main_footer_id)?get_post_meta($main_footer_id, 'visualbuilder',false):'';
 	$elementor = !empty($main_footer_id)?get_post_meta($main_footer_id, '_elementor_edit_mode',false):'';
 
 
   	if( vb_is_preview() && $post_type=='vb_single_product'  ){
		
    		  vb_page_preview($post_id,'vb-single-product-wrapper woocommerce');
 
	} else if( (!empty($visualbuilder[0]) || vb_isset($elementor,'0')=='builder')  && $post_type!=='vb_single_product' ){
 		
 
	  vb_page_config($main_footer_id,'vb-single-product-wrapper woocommerce');
		
 	 
 	}else if(!empty($post_id) && $post_type=='vb_single_product') {
 		vb_page_single_config('vb-single-product-wrapper woocommerce');
 	 
	}
}
}
} 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Single product
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_is_single_product' ) ) {

 function vb_is_single_product(){
if ( function_exists( "is_woocommerce" ) ) {
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
	$post_type= get_post_type($post_id);
		 
	 if(is_single($post_id) && $post_type==='post'){
		 return true; 
	 }else{
		 return false; 
	 }
	 
}
 }
 }
  
 