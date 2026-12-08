<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Woocommerce Template Single Price Preview
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////S
if( ! function_exists( 'vb_woocommerce_template_single_price_preview' ) ) {
function vb_woocommerce_template_single_price_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	$label=vb_get_label($data,'single_product_price','label_type','label_text','price');
 	$layout=vb_empty($data,'price_currency_layout',vb_element_default('product_price_currency_layout'));
 	$symbol=vb_empty($data,'price_currency_symbol',vb_element_default('product_price_currency_symbol'));
 
	?>
      
	<div class="vb-price-wrap <?php echo esc_attr($price_preset_size.' '.$price_preset_color);?>">
 		<?php 
		if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
        }
		 if( function_exists( 'wc_price' ) ) {
  			echo wp_kses(vb_get_price('<div  class="vb-price">'.wc_price(39000).'</div>',$layout,$symbol),vb_kses());
     		echo wp_kses(vb_get_price('<div  class="vb-price"><del aria-hidden="true">'.wc_price(29000).'</del><ins>'.wc_price(19000).'</ins></div>',$layout,$symbol),vb_kses());
		 }
		?>
     </div>
	<?php
}
}
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Woocommerce Template Single Price 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_template_single_price' ) ) {
function vb_woocommerce_template_single_price($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
 	global $product;
	if(  function_exists( 'wc_price' ) ) {
	$label=vb_get_label($data,'single_product_price','label_type','label_text','price');
 	$layout=vb_empty($data,'price_currency_layout',vb_element_default('product_price_currency_layout'));
 	$symbol=vb_empty($data,'price_currency_symbol',vb_element_default('product_price_currency_symbol'));
	$sale_position =vb_empty($data,'sale_position',vb_element_default('single_product_sale_position','product_sale_position'));
 	?>
    <div class="vb-price-wrap">
    <?php  
	if(!empty($label)){
		echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
	}
	vb_product_badge_price('before-price','single_');

 
	$price_html=vb_get_price($product->get_price_html(true),$layout,$symbol);
	if($sale_position=='price'){
		$price_html =vb_price_sale($price_html);
	}
	echo wp_kses($price_html,vb_kses());
	
	
	
	
	?>
    </div> 
    <?php
	}
}
}
}
