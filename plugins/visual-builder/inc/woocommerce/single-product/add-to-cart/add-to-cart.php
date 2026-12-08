<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																 Preview Woocommerce template Single Add To Cart
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_template_single_add_to_cart_preview' ) ) {
function vb_woocommerce_template_single_add_to_cart_preview($data) {
if ( function_exists ( "is_woocommerce" )){

    global $product;
	$preview=vb_empty($data,'preview','simple');
	$direction= vb_empty($data,'add_to_cart_direction','row');	
	?>
	<div class="vb-add-to-cart vb-woocommerce vb-add-to-cart-<?php echo esc_attr($direction);?>">
  	<?php
    switch ( $preview  ) {
		case 'simple':
			vb_woocommerce_simple_add_to_cart_preview($data);
		break;

		case 'variable':
 			vb_woocommerce_variable_add_to_cart_preview($data);
		break;

		case 'grouped':
 			vb_woocommerce_grouped_add_to_cart_preview($data);
		break;

		case 'external':
			vb_woocommerce_external_add_to_cart_preview($data);
		break;
 
		default:
			vb_woocommerce_simple_add_to_cart_preview($data);
		break;
	}?>
  	</div>
    <?php
}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																Woocommerce Template Single Add To Cart
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_template_single_add_to_cart' ) ) {
function vb_woocommerce_template_single_add_to_cart($data=array()) {
if ( function_exists ( "is_woocommerce" )){

    global $product;
	$direction= vb_empty($data,'add_to_cart_direction','row');	
 
    if ( $product instanceof WC_Product ) {
    
		?>
		<div class="vb-add-to-cart vb-add-to-cart-<?php echo esc_attr($direction);?> vb-woocommerce">
        <?php
        switch ( $product->get_type() ) {
            case 'simple':
		 		vb_woocommerce_simple_add_to_cart($data);
            break;

            case 'variable':
				 
					vb_woocommerce_variable_add_to_cart($data);
            break;

            case 'grouped':
				 
					vb_woocommerce_grouped_add_to_cart($data);
              break;

            case 'external':
 					vb_woocommerce_external_add_to_cart($data);
			break;
 
            default:
                 do_action( 'woocommerce_' . $product->get_type() . '_add_to_cart' );
			break;
        }
		?>
        </div>
        <?php
    
	}
}
} 
}

