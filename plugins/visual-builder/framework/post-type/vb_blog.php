<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Single Blog Builder
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_register_single_blog_builder' ) ) {
 function vb_register_single_blog_builder(){
 	$args= array(
 		'id' => 'vb_single_blog',
 		'name' => __('Single Blog','visual-builder'),
 	 );
	vb_register_post_type($args);
 }
 add_action( 'init', 'vb_register_single_blog_builder' );
}