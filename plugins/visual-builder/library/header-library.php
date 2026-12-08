<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
if( ! function_exists( 'vb_library_header_empty' ) ) {
add_action('vb_library_vb_header', 'vb_library_header_empty');
function vb_library_header_empty($header) {
	
	
 	 $header['empty']= array(
		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/header_empty.png',
		'name'			=> __("Empty",'visual-builder'),
		'element'		=> '',
		);
 	return $header;
}
}