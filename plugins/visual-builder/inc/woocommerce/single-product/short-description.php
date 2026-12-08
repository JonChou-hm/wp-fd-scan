<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/**
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
															 Woocommerce Template Single Excrept
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////S
if( ! function_exists( 'vb_woocommerce_template_single_excerpt_preview' ) ) {
function vb_woocommerce_template_single_excerpt_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

	?>
 	<div class="vb-excerpt-wrap">
    <?php vb_element_excerpt($data);?>
    </div>
	<?php
}
}
}

 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														 Woocommerce Template Single Excrept
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_template_single_excerpt' ) ) {
function vb_woocommerce_template_single_excerpt($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

 	global $post;
 	$data['excerpt']=  apply_filters( 'woocommerce_short_description', $post->post_excerpt );
	if(!empty($data['excerpt'])){
   	?>
 	<div class="vb-excerpt-wrap">
    <?php vb_element_excerpt($data);?>
    </div>
    <?php
	}
}
}
}

