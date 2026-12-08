<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																  Woocommerce Variable Add To Cart Preview
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_single_variation_add_to_cart_button' ) ) {
function vb_woocommerce_single_variation_add_to_cart_button($data=array()) {
if ( function_exists ( "is_woocommerce" )){
 
	if ( isset($_POST['vb_nonce_field']) ) {
 	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vb_nonce_field'])), 'vb_custom_action') ) {
		return;  
	}
	}  
	global $product;
	$icon= vb_get_icon($data,'single_product_addcart','icon_type','icon','single_product_addcart_icon');
	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
	
	?>
	<div class="woocommerce-variation-add-to-cart variations_button">
		<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>
	
		<?php
		do_action( 'woocommerce_before_add_to_cart_quantity' );
	
		woocommerce_quantity_input(
			array(
				'min_value'   => apply_filters( 'woocommerce_quantity_input_min', $product->get_min_purchase_quantity(), $product ),
				'max_value'   => apply_filters( 'woocommerce_quantity_input_max', $product->get_max_purchase_quantity(), $product ),
				'input_value' => isset( $_POST['quantity'] ) ? wc_stock_amount(absint( wp_unslash( $_POST['quantity'] )) ) : $product->get_min_purchase_quantity(), // WPCS: CSRF ok, input var ok.
			)
		);
	
		do_action( 'woocommerce_after_add_to_cart_quantity' );
		?>
	
		<button type="submit" class="single_add_to_cart_button vb-btn-add-to-cart <?php echo esc_attr($icon).' '.esc_attr($class);?> button alt<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>"><?php echo esc_html( $product->single_add_to_cart_text() ); ?></button>
	
		<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>
	
		<input type="hidden" name="add-to-cart" value="<?php echo absint( $product->get_id() ); ?>" />
		<input type="hidden" name="product_id" value="<?php echo absint( $product->get_id() ); ?>" />
		<input type="hidden" name="variation_id" class="variation_id" value="0" />
	</div>

<?php
 
}
}
}