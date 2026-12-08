<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 if( ! function_exists( 'vb_register_footer_builder' ) ) {
 function vb_register_footer_builder(){
 	$args= array(
 		'id' => 'vb_footer',
 		'name' => __('Footer Builder','visual-builder'),
 	 );
	vb_register_post_type($args);
 }
 add_action( 'init', 'vb_register_footer_builder' );
}