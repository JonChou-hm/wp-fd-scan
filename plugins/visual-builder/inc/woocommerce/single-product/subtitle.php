<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														Woocommerce Template Single Title Preview
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////S
if( ! function_exists( 'vb_woocommerce_template_single_subtitle_preview' ) ) {
function vb_woocommerce_template_single_subtitle_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

  
 	$subtitle=vb_empty($data,'subtitle',vb_empty($data,'sub_title'));
	$html_tag=vb_empty($data,'html_tag','span');		
	if(!empty($subtitle)){
		echo '<'.wp_kses($html_tag,vb_kses()).' class="vb-tl-subtitle">'; 
		echo wp_kses($subtitle,vb_kses());
		echo '</'.wp_kses($html_tag,vb_kses()).'>';

	}
}
}
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Woocommerce Template Single Title 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_template_single_subtitle' ) ) {
function vb_woocommerce_template_single_subtitle($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
  	global $post;
 	
 
	$subtitle=vb_empty($data,'subtitle',vb_empty($data,'sub_title'));
 		
	$html_tag=vb_empty($data,'html_tag','span');		
	if(!empty($subtitle)){
		echo '<'.wp_kses($html_tag,vb_kses()).' class="vb-tl-subtitle">'; 
		echo wp_kses($subtitle,vb_kses());
		echo '</'.wp_kses($html_tag,vb_kses()).'>';

	}
	
}
}
}
