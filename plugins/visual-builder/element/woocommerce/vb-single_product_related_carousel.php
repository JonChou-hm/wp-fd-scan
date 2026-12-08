<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Product Related
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_related_carousel_options' ) ) {
//add_filter('vb_element_options_vb_single_product', 'vb_single_product_related_carousel_options');
function vb_single_product_related_carousel_options($global) {
 	
	
	$global['single_product_related_carousel'] = 
	[
		'name'			=> 	esc_html__('Products Related Carousel','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/product.png',
 		'type'			=>  'element',
		'group'				=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	 	$option=[];

 
 
	
   	$tbox=true;
   	$tbox_text=vb_translate_default('products_related');
 
 
 
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-query-related.php';
  	
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-tbox.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-general.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-layout.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-slider.php';	
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-style.php';
	
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  
 	  													  
    
	$global['single_product_related_carousel']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Product Related Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_related_carousel_preview' ) ) {
add_filter('vb_element_preview_single_product_related_carousel', 'vb_single_product_related_carousel_preview');
function  vb_single_product_related_carousel_preview( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();	
 	vb_woocommerce_related_products_carousel_preview($data);
   	
	wp_reset_postdata();
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Product Related Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_related_carousel_config' ) ) {
add_filter('vb_element_single_product_related_carousel', 'vb_single_product_related_carousel_config');
function  vb_single_product_related_carousel_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();	
 	vb_woocommerce_related_products_carousel($data);
  	
	wp_reset_postdata();
}
}
  