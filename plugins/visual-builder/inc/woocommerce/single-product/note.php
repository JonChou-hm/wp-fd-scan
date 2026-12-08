<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/**
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
															 Woocommerce Template Single Excrept
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////S
if( ! function_exists( 'vb_woocommerce_template_single_note_preview' ) ) {
function vb_woocommerce_template_single_note_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	$icon=vb_get_icon($data,'single_product_note','icon_type','icon','single_product_note_icon');	

 	?>
 	<div class="vb-product-note-wrap">
 	<div class="vb-txt-product-note <?php echo esc_attr($icon);?>"> <?php echo wp_kses(vb_empty($data,'note'),vb_kses());?></div>
    </div>
	<?php
}
}
}

 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														 Woocommerce Template Single Excrept
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_template_single_note' ) ) {
function vb_woocommerce_template_single_note($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

 	global $post;
 	$product_note=  vb_meta('product_note');
	$icon=vb_get_icon($data,'single_product_note','icon_type','icon','single_product_note_icon');	

	if(!empty($product_note)){
   	?>
 	<div class="vb-product-note-wrap">
 	<div class="vb-txt-product-note <?php echo esc_attr($icon);?>"> <?php echo wp_kses($product_note,vb_kses());?></div>
    </div>
    <?php
	}
}
}
}

