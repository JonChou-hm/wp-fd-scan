<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																  Woocommerce Variable Add To Cart Preview
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_variable_add_to_cart_preview' ) ) {
function vb_woocommerce_variable_add_to_cart_preview($data = array() ) {
if ( function_exists ( "is_woocommerce" )){

 	$icon= vb_get_icon($data,'add_to_cart','icon_type','icon','add_to_cart_icon');
	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
	$width = vb_empty($data,'variable_width',vb_element_default('single_product_variable_width'));
	$variable_class=$width=='full'?'vb-variable-full-width ':'';
	
	
	$icon_type = vb_empty($data,'stock_icon_type',vb_element_default('single_product_stock_icon_type','product_stock_icon_type'));
	$icon=$icon_type=='icon'?'vb-stock-icon':'';	
	
	$sizes = array(
		__('Small','visual-builder'), 
		__('Medium','visual-builder'),
		__('Large','visual-builder')
	);
	$colors = array(
		__('Red','visual-builder'), 
		__('Blue','visual-builder'),
		__('Green','visual-builder')
	);
 	?>

	<form class="variations_form cart vb-qty-cart-wrap vb-form <?php echo esc_attr($variable_class);?>" method="post" enctype='multipart/form-data'  >
        <table class="variations" cellspacing="0" role="presentation">
            <tbody>
                <tr>
                    <th class="label">
                        <label for="size"><?php echo esc_html__('Size','visual-builder');?></label>
                    </th>
                    <td class="value">
                        <select id="size" name="attribute_size">
                            <?php foreach ( $sizes as $size ) : ?>
                                <option value="<?php echo esc_attr( $size ); ?>"><?php echo esc_html( $size ); ?></option>
                            <?php endforeach; ?>
                        </select>
                     </td>
                </tr>
                 <tr>
                    <th class="label">
                        <label for="size"><?php echo esc_html__('Color','visual-builder');?></label>
                    </th>
                    <td class="value">
                        <select id="size" name="attribute_size">
                            <?php foreach ( $colors as $color ) : ?>
                                <option value="<?php echo esc_attr( $color ); ?>"><?php echo esc_html( $color ); ?></option>
                            <?php endforeach; ?>
                        </select>
                     </td>
					<a class="reset_variations" href="#"><?php esc_html_e( 'Clear', 'visual-builder'); ?></a>
                </tr>
				<tr><th><a class="reset_variations" href="#"><?php esc_html_e( 'Clear', 'visual-builder'); ?></a></th></tr>
                
            </tbody>
        </table>

        <div class="single_variation_wrap">
            <div class="woocommerce-variation single_variation" >
                <?php
                echo '<span class="price">';
                echo '<del>' .wp_kses( wc_price(2900) ,vb_kses()). '</del> ';
                echo '<ins>' .wp_kses( wc_price(1900),vb_kses()) . '</ins>';
                echo '</span>';
                ?>
            </div>
            <div class="woocommerce-variation-add-to-cart variations_button">
                <?php
                vb_preview_woocommerce_quantity_input(
                    array(
                        'min_value'   => 0,
                        'max_value'   => -1,
                        'input_value' => 1, 
                    )
                );
                ?>
                 <button type="submit" class="single_add_to_cart_button vb-btn-add-to-cart <?php echo esc_attr($icon);?> <?php echo esc_attr($class);?> button alt"><?php echo wp_kses(vb_translate_default('addtocart'),vb_kses()); ?></button>
             </div>
        </div>
	</form>
<?php 
} 
}
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																  Woocommerce Variable Add To Cart 
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_variable_add_to_cart' ) ) {
function vb_woocommerce_variable_add_to_cart($data = array() ) {
if ( function_exists ( "is_woocommerce" )){
	if ( isset($_POST['vb_nonce_field']) ) {
 	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vb_nonce_field'])), 'vb_custom_action') ) {
		return;  
	}
	}  
    global $product;

    if ( ! ( $product instanceof WC_Product ) ) {
        return;
    }
	
	wp_enqueue_script('vb-add-to-cart-variation', VISUALBUILDER_DIR.'assets/js/lib/add-to-cart-variation.js',array('jquery'),999999);
	wp_enqueue_script( 'wc-add-to-cart-variation' );

	$get_variations = count( $product->get_children() ) <= apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product );
 	$available_variations  =  $get_variations ? $product->get_available_variations() : false;
	$attributes           =  $product->get_variation_attributes();
	$selected_attributes  = $product->get_default_attributes();
  
	$attribute_keys  = array_keys( $attributes );
	$variations_json = wp_json_encode( $available_variations );
	$variations_attr = function_exists( 'wc_esc_json' ) ? wc_esc_json( $variations_json ) : _wp_specialchars( $variations_json, ENT_QUOTES, 'UTF-8', true );
	
	do_action( 'woocommerce_before_add_to_cart_form' ); ?>
	<?php 
	$width = vb_empty($data,'variable_width',vb_element_default('single_product_variable_width'));
	$class=$width=='full'?'vb-variable-full-width ':'';
	$icon_type = vb_empty($data,'stock_icon_type',vb_element_default('single_product_stock_icon_type','product_stock_icon_type'));
	$icon=$icon_type=='icon'?'vb-stock-icon':'';	
	?>	
	<form class="variations_form cart vb-form vb-qty-cart-wrap <?php echo esc_attr($class);?>" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype='multipart/form-data' data-product_id="<?php echo absint( $product->get_id() ); ?>" data-product_variations="<?php echo wp_kses($variations_attr,vb_kses()); // WPCS: XSS ok. ?>">
		<?php do_action( 'woocommerce_before_variations_form' ); ?>
	
		<?php if ( empty( $available_variations ) && false !== $available_variations ) : ?>
			<div class="vb-stock <?php echo esc_attr($icon);?>"><p class="stock out-of-stock"><?php echo esc_html( apply_filters( 'woocommerce_out_of_stock_message', __( 'This product is currently out of stock and unavailable.', 'woocommerce' ) ) ); ?></p></div>
		<?php else : ?>
			<table class="variations" cellspacing="0" role="presentation">
				<tbody>
					<?php foreach ( $attributes as $attribute_name => $options ) : ?>
						<tr>
							<th class="label"><label for="<?php echo esc_attr( sanitize_title( $attribute_name ) ); ?>"><?php echo wp_kses(wc_attribute_label( $attribute_name ),vb_kses()); // WPCS: XSS ok. ?></label></th>
							<td class="value">
								<?php
									wc_dropdown_variation_attribute_options(
										array(
											'options'   => $options,
											'attribute' => $attribute_name,
											'product'   => $product,
										)
									);
								 
 								?>
							</td>
                            
                             
						</tr>
						<tr><th><?php echo end( $attribute_keys ) === $attribute_name ? wp_kses( apply_filters( 'woocommerce_reset_variations_link', '<a class="reset_variations" href="#" aria-label="' . esc_attr__( 'Clear options', 'woocommerce' ) . '">' . esc_html__( 'Clear', 'woocommerce' ) . '</a>' ) ,vb_kses()) : '';?></th></tr>

                        
					<?php endforeach; ?>
				</tbody>
			</table>
			<div class="reset_variations_alert screen-reader-text" role="alert" aria-live="polite" aria-relevant="all"></div>
			<?php do_action( 'woocommerce_after_variations_table' ); ?>
	
			<div class="single_variation_wrap">
				<?php
  					do_action( 'woocommerce_before_single_variation' );
 					remove_action( 'woocommerce_single_variation', 'woocommerce_single_variation_add_to_cart_button', 20 );
				 
					
					do_action( 'woocommerce_single_variation' );
					vb_woocommerce_single_variation_add_to_cart_button($data);
					do_action( 'woocommerce_after_single_variation' );
				?>
			</div>
		<?php endif; ?>
 		<?php do_action( 'woocommerce_after_variations_form' ); ?>
	</form>
	
	<?php
	do_action( 'woocommerce_after_add_to_cart_form' );

}
}
}