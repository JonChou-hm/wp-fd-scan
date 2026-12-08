<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
if( ! function_exists( 'vb_library_single_blog_empty' ) ) {
add_action('vb_library_vb_single_blog', 'vb_library_single_blog_empty');
function vb_library_single_blog_empty($footer) {
	
	
 	 $footer['empty']= array(
		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/header_empty.png',
		'name'			=> __("Empty",'visual-builder'),
		'element'		=> '',
		);
 	return $footer;
}
}


 