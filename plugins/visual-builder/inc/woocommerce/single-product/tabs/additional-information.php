<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 													Woocommerce Product Additional Information Tab Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_product_additional_information_tab_preview' ) ) {
 function vb_woocommerce_product_additional_information_tab_preview( $data=array() ) {
if ( function_exists( "is_woocommerce" ) ) {
 	?>
	  <div class="vb-additional-information vb-table">
        <table class="woocommerce-product-attributes shop_attributes" >
            <tbody>
                <?php
                $attributes = [
                    __('Product Dimensions','visual-builder') 	=>  __('7.09 x 3.15 x 7.87 inches','visual-builder'),
                    __('Item Weight','visual-builder') 			=>  __('7.6 ounces','visual-builder'),
                    __('ASIN','visual-builder')					=>  __('B094NC89P9','visual-builder'),
                    __('Item model number','visual-builder')	=>  __('R10','visual-builder'),
                    __('Best Sellers Rank','visual-builder')	=>  __('#309 in Electronics','visual-builder'),
                    __('Date First Available','visual-builder')	=>  __('May 11, 2021','visual-builder'),
                    __('Manufacturer','visual-builder')			=>  __('RORSOU','visual-builder'),
                ];
    
                foreach ($attributes as $label => $value) {
                    echo '<tr class="woocommerce-product-attributes-item">';
                    echo '<th class="woocommerce-product-attributes-item__label" scope="row">' . esc_html($label) . '</th>';
                    echo '<td class="woocommerce-product-attributes-item__value"><p>' . esc_html($value) . '</p></td>';
                    echo '</tr>';
                }
                ?>
            </tbody>
        </table>
    </div>
	<?php
}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 													Woocommerce Product Additional Information Tab 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_product_additional_information_tab' ) ) {
function vb_woocommerce_product_additional_information_tab( $data=array() ) {
if ( function_exists( "is_woocommerce" ) ) {

 	global $product;
	?>
	<div class="vb-additional-information vb-table">
		<?php do_action( 'woocommerce_product_additional_information', $product );?> 
	</div>
	<?php
}
}
}