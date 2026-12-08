<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Shortcode Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_shortcode_options' ) ) {
add_filter('vb_element_options', 'vb_shortcode_options');
function vb_shortcode_options($global) {
 	 
	
	$global['shortcode'] = 
	[
		'name'			=> 	esc_html__('Shortcode','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/shortcode.png',
 		'type'			=>  'element',
		'group'				=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
	$option['shortcode']=[
		"name"					=> __('Shortcode','visual-builder'),
   		"type"					=> "textarea",
 		"placeholder"			=>"[gallery id='123' size='medium']",
  		"full_width"		=> true,
 	];
      
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  					 
 												
    
	$global['shortcode']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Shortcode Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_shortcode_config' ) ) {
add_filter('vb_element_shortcode', 'vb_shortcode_config');
function  vb_shortcode_config( $args=array() ) {
 	extract(vb_extract($args));
 	echo '<div class="vb-txt-text">'; 
		echo do_shortcode(vb_isset($data,'shortcode',' ')) ;
	echo '</div>';
}
}
 
 