<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Product Related
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_related_options' ) ) {
//add_filter('vb_element_options_vb_single_product', 'vb_single_product_related_options');
function vb_single_product_related_options($global) {
 	
	
	$global['single_product_related'] = 
	[
		'name'			=> 	esc_html__('Products Related','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/product.png',
 		'type'			=>  'element',
		'group'				=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	$option=[];
	$second=true;
	$option['template']=
	[
 		"name"					=>  __('Template','visual-builder'),
  		"type"					=> "radio",
		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	 
	
 
 

	$tbox_text = vb_translate_default('products_related');		
	$option['template_start']=
	[
		"type"					=> "start",
   		"or_unfold"				=> 'template',
	];
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-query-related.php';
 	
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-tbox.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-general.php';
	
	$option['template_end']=
	[
		"type"					=> "end",
   		"or_unfold"				=> 'template',
	];
	$unfold_template= array( "or_unfold" => 'template');
 	 
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-layout.php';
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-style.php';
	
	$option['tab_group'][__('Layout','visual-builder')]=$unfold_template;	
	$option['tab_group'][__('Box Style','visual-builder')]=$unfold_template;
  	$option['tab_group'][__('Title Box Style','visual-builder')]=["and_fold"=> array('empty'=>'template','isset'=>'tbox_text')];
	$option['tab_group'][__('Image Style','visual-builder')]=["and_fold"=> array('empty'=>'template','show'=>'image')];
	$option['tab_group'][__('Content Style','visual-builder')]=$unfold_template;
  
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  
 	  													  
    
	$global['single_product_related']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Product Related Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_related_preview' ) ) {
add_filter('vb_element_preview_single_product_related', 'vb_single_product_related_preview');
function  vb_single_product_related_preview( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();	
	
   	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_related_products' )  && !empty($product)) {
 			 woocommerce_related_products();
		}
	 }else{
		 vb_woocommerce_related_products_preview($data);
 	 }	
  	
	wp_reset_postdata();
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Product Related Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_related_config' ) ) {
add_filter('vb_element_single_product_related', 'vb_single_product_related_config');
function  vb_single_product_related_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();	
	if(vb_empty($data,'template')==='default'){
 		 if(function_exists( 'woocommerce_related_products' ) ) {
 			 woocommerce_related_products();
		 }
	 }else{
		 vb_woocommerce_related_products($data);
 	 }
 	
	wp_reset_postdata();
}
}
  