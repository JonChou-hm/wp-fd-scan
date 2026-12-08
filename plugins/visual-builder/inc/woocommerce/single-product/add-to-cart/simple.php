<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Preview Woocommerce Simple Add To Cart
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_simple_add_to_cart_preview' ) ) {
function vb_woocommerce_simple_add_to_cart_preview( $data=array()) {
if ( function_exists ( "is_woocommerce" )){

	$addcart_icon= vb_get_icon($data,'single_product_addcart','icon_type','icon','single_product_addcart_icon');
	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
 	?>
 	<form class="cart vb-qty-cart-wrap vb-form">
    
		<?php
		vb_preview_woocommerce_quantity_input(
		 	array(
				'min_value'   => 0,
				'max_value'   => -1,
				'input_value' => 1, 
			)
		);
	 
  		?>
        
    	<button type="submit" class="single_add_to_cart_button button vb-btn-add-to-cart <?php echo esc_attr($addcart_icon).' '.esc_attr($class);?> alt<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>"><?php echo wp_kses(vb_translate_default('addtocart'),vb_kses());?></button>
        
	</form>
	<?php 


}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																Woocommerce Simple Add To Cart
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_simple_add_to_cart' ) ) {
function vb_woocommerce_simple_add_to_cart($data=array()) {
if ( function_exists ( "is_woocommerce" )){
	 
	if ( isset($_POST['vb_nonce_field']) ) {
 	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vb_nonce_field'])), 'vb_custom_action') ) {
		return;  
	}
	}  
	global $product;
	
	if ( ! $product->is_purchasable() ) {
		return;
	}
	

	$addcart_icon= vb_get_icon($data,'single_product_addcart','icon_type','icon','single_product_addcart_icon');
 	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
 	
	if ( $product->is_in_stock() ) : ?>
	
		<?php do_action( 'woocommerce_before_add_to_cart_form' ); ?>
	
		<form class="cart vb-form vb-qty-cart-wrap" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype='multipart/form-data'>
			<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>
	
			<?php
	 
			do_action( 'woocommerce_before_add_to_cart_quantity' );
				
			
			woocommerce_quantity_input(
				array(
					'min_value'   => apply_filters( 'woocommerce_quantity_input_min', $product->get_min_purchase_quantity(), $product ),
					'max_value'   => apply_filters( 'woocommerce_quantity_input_max', $product->get_max_purchase_quantity(), $product ),
					'input_value' => isset( $_POST['quantity'] ) ? wc_stock_amount( sanitize_text_field(wp_unslash( $_POST['quantity'] )) ) : $product->get_min_purchase_quantity(), // WPCS: CSRF ok, input var ok.
				)
			);
	 
			do_action( 'woocommerce_after_add_to_cart_quantity' );
 
 			?>
	
    		
			<button type="submit" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>" class="single_add_to_cart_button vb-btn-add-to-cart  <?php echo esc_attr($class);?> <?php echo esc_attr($addcart_icon);?> button alt<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>" ><?php echo esc_html( $product->single_add_to_cart_text() ); ?></button>
	
			<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>
		</form>
	
		<?php do_action( 'woocommerce_after_add_to_cart_form' ); ?>
	
	<?php endif;  
 
}
}
} 
