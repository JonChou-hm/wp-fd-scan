<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/**
 * Description tab
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/single-product/tabs/description.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 2.0.0
 */
  
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Preview Product Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////S
if( ! function_exists( 'vb_woocommerce_product_description_tab_preview' ) ) {
function vb_woocommerce_product_description_tab_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

	?>
	<div class="vb-text-wrap <?php echo esc_attr(vb_box_class($data));?>"> 
    <div class="vb-txt-text"><?php echo wp_kses(vb_empty($data,'text',' '),vb_kses()); ?></div>
    </div>
    <?php
}
}
}

 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Single Product Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_product_description_tab' ) ) {
function vb_woocommerce_product_description_tab($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

	?>
	<div class="vb-text-wrap <?php echo esc_attr(vb_box_class($data));?>"> 
    <?php 	do_action( 'nc_single_product_content_before' );?>
    <div class="vb-txt-text"><?php the_content();?></div>
    <?php 	do_action( 'nc_single_product_content_after' );?>
    </div>
 	<?php
}
}
}
 