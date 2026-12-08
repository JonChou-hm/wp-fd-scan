<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Nav Mini Cart Product
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_mini_cart_view_cart' ) ) {
function vb_mini_cart_view_cart() {
if ( function_exists( "is_woocommerce" ) ) {
	
	$wp_button_class = wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '';
	echo '<a href="' . esc_url( wc_get_cart_url() ) . '" class="vb-btn-viewcart ' . esc_attr( $wp_button_class ) . '">' . esc_html__( 'View cart', 'woocommerce' ) . '</a>';
}
}
}

 
if ( ! function_exists( 'vb_mini_cart_checkout' ) ) {
function vb_mini_cart_checkout() {
if ( function_exists( "is_woocommerce" ) ) {
	
	$wp_button_class = wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '';
	echo '<a href="' . esc_url( wc_get_checkout_url() ) . '" class="vb-btn-checkout ' . esc_attr( $wp_button_class ) . '">' . esc_html__( 'Checkout', 'woocommerce' ) . '</a>';
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Nav Mini Cart Product
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_mini_cart_product' ) ) {
function vb_mini_cart_product($data=''){
if ( function_exists( "is_woocommerce" ) ) {
	
	 
	do_action( 'woocommerce_before_mini_cart_contents' );?>
	<div class="vb-item-scroll ">
 		<div class="vb-item-wrapper vb-module-start ">
        <div class="vb-item-wrap">
 		<ul class="vb-cart-list vb-item-list  vb-grid_1 vb-flex">
		<?php
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
				$_product     = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
				$product_id   = apply_filters( 'woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key );

				if ( $_product && $_product->exists() && $cart_item['quantity'] > 0 && apply_filters( 'woocommerce_widget_cart_item_visible', true, $cart_item, $cart_item_key ) ) {
					$product_name      = apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key );
					$thumbnail         = apply_filters( 'woocommerce_cart_item_thumbnail', $_product->get_image(), $cart_item, $cart_item_key );
 					$product_price     = apply_filters( 'woocommerce_cart_item_price', WC()->cart->get_product_price( $_product ), $cart_item, $cart_item_key );
					$product_permalink = apply_filters( 'woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink( $cart_item ) : '', $cart_item, $cart_item_key );
					?>
					<li class="woocommerce-mini-cart-item vb-item <?php echo esc_attr( apply_filters( 'woocommerce_mini_cart_item_class', 'mini_cart_item', $cart_item, $cart_item_key ) ); ?>">
                    
						<div class="vb-post-product"> 
 						<?php if ( empty( $product_permalink ) ) : ?>
							<?php echo wp_kses($thumbnail . $product_name . '&nbsp;',vb_kses()); ?>
						<?php else : ?>
							<div class="vb-img-product vb-img-auto"> 
							<div class="vb-image-stretch"> 
                            	 <a href="<?php echo esc_url( $product_permalink ); ?>" >
									<?php echo wp_kses($thumbnail,vb_kses()); ?>
                                  </a>
                              </div>
							</div>
                          
						<?php endif; ?>
                        <div class="vb-details vb-aw">
                         	<div class="vb-tl-title">
                        	<a href="<?php echo esc_url( $product_permalink ); ?>"><?php echo wp_kses($product_name,vb_kses()); ?></a>
                            </div>
 							<div class="vb-quantity-price">
                            
								<?php echo wp_kses(wc_get_formatted_cart_item_data( $cart_item ),vb_kses()); ?>
                                <?php echo wp_kses(apply_filters( 'woocommerce_widget_cart_item_quantity',   sprintf( '%s %s', '<span class="vb-txt-quantity">'.vb_number_replace($cart_item['quantity']).' &times; </span>', '<div class="vb-txt-price">'.$product_price.'</div>' ) , $cart_item, $cart_item_key ),vb_kses()); ?>
                                
							</div>
                            
						</div>
                         
 						<?php
						$remove_product=vb_empty($data,'remove_product',vb_header_default('cart_remove_product'));
						if($remove_product==='show'){
						echo wp_kses(apply_filters( 'woocommerce_cart_item_remove_link', sprintf(
							'<a href="%s" class="remove remove_from_cart_button" aria-label="%s" data-product_id="%s" data-cart_item_key="%s" data-product_sku="%s">&times;</a>',
							esc_url( wc_get_cart_remove_url( $cart_item_key ) ),
							'',
							esc_attr( $product_id ),
							esc_attr( $cart_item_key ),
							esc_attr( $_product->get_sku() )
						), $cart_item_key ),vb_kses());
						}
						?> 
                          
 					</div>
 					</li>
 					<?php
				}
			}

 		?>
		</ul>
 		</div>
 		</div>
	</div>
    <?php do_action( 'woocommerce_mini_cart_contents' );?>
 <?php
}
}
}