<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																 Woocommerce External Add To Cart Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_external_add_to_cart_preview' ) ) {
function vb_woocommerce_external_add_to_cart_preview($data) {
if ( function_exists ( "is_woocommerce" )){

	$icon= vb_get_icon($data,'add_to_cart','icon_type','icon','single_product_addcart_icon');
	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
	
	$product_url = '#';
	$button_text = vb_translate_default('buyoneofthisitem');
	 
	?>
 
    <form class="cart  vb-form vb-qty-cart-wrap" action="<?php echo esc_url( $product_url ); ?>" method="get">
     
        <button type="submit" class="single_add_to_cart_button  vb-btn-add-to-cart <?php echo esc_attr($icon).' '.esc_attr($class);?>  pvb-button alt"> 
            <?php echo esc_html( $button_text ); ?>
        </button>
    
     </form>
    
	<?php

}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																 Woocommerce External Add To Cart
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_external_add_to_cart' ) ) {
function vb_woocommerce_external_add_to_cart($data=array()) {
if ( function_exists ( "is_woocommerce" )){

	global $product;
	if ( ! ( $product instanceof WC_Product ) ) {
		return;
	}
	if ( ! $product->add_to_cart_url() ) {
		return;
	}
	$product_url =  $product->add_to_cart_url();
	$button_text =  $product->single_add_to_cart_text();
	
	do_action( 'woocommerce_before_add_to_cart_form' );
	$icon= vb_get_icon($data,'add_to_cart','single_product_add_to_cart_icon_type','icon','single_product_addcart_icon');
	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
	
	 ?>
	
	<form class="cart vb-form vb-qty-cart-wrap" action="<?php echo esc_url( $product_url ); ?>" method="get">
		<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>
	
		<button type="submit" class="single_add_to_cart_button  vb-btn-add-to-cart <?php echo esc_attr($icon).' '.esc_attr($class);?>  button alt<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>"><?php echo esc_html( $button_text ); ?></button>
	
		<?php wc_query_string_form_fields( $product_url ); ?>
	
		<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>
	</form>
	
	<?php do_action( 'woocommerce_after_add_to_cart_form' ); 

}
}
}


