<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 if( ! function_exists( 'vb_register_header_builder' ) ) {
 function vb_register_header_builder(){
 	$args= array(
 		'id' => 'vb_header',
 		'name' => __('Header Builder','visual-builder'),
 	 );
	vb_register_post_type($args);
 }
 add_action( 'init', 'vb_register_header_builder' );
}