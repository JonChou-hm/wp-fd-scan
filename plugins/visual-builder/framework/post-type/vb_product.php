<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Single Product Builder
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_register_single_product_builder' ) ) {
 function vb_register_single_product_builder(){
 	$args= array(
 		'id' => 'vb_single_product',
 		'name' => __('Single Product','visual-builder'),
 	 );
	vb_register_post_type($args);
 }
 add_action( 'init', 'vb_register_single_product_builder' );
}