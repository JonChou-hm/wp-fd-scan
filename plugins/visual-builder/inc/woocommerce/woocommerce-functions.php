<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
include_once VISUALBUILDER_PATH . 'inc/woocommerce/product-module.php';

include_once VISUALBUILDER_PATH . 'inc/woocommerce/product.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/product-image.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/mini-cart.php';
 include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product.php'; 
include_once VISUALBUILDER_PATH . 'inc/woocommerce/product-cat.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/product-brand.php';

include_once VISUALBUILDER_PATH . 'inc/woocommerce/loop/header.php';  
include_once VISUALBUILDER_PATH . 'inc/woocommerce/loop/pagination.php';  
 

include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-cart/add-to-cart.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-cart/preview-add-to-cart.php';

include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-cart/simple.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-cart/variable.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-cart/grouped.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-cart/external.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-cart/variation-add-to-cart-button.php';
 include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-wish.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/add-to-compare.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/product-button.php';

include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/price.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/title.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/subtitle.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/product-image.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/short-description.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/note.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/meta.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/stock.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/rating.php'; 
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/preparation-time.php'; 
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/attributes.php'; 
 
 
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/tabs/tabs.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/tabs/description.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/tabs/additional-information.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/single-product-review.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/review.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/related.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/single-product/up-sells.php';
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
															Woocommerce Output All Notices
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_output_all_notices' ) ) {
function vb_woocommerce_output_all_notices($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	
	echo '<div class="vb-woocommerce-notices-wrapper woocommerce-notices-wrapper">';
	wc_print_notices();
	echo '</div>';
}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
															Woocommerce Get First Product
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_get_first_product' ) ) {
function vb_get_first_product() {
if ( function_exists( "is_woocommerce" ) ) {
	$args = array(
		'post_type'      => 'product',   
		'posts_per_page' => 1,            
		'orderby'        => 'date',      
		'order'          => 'ASC',      
	);

	$loop = new WP_Query( $args );
	$product='';
	if ( $loop->have_posts() ) {
		$loop->the_post();
		$product_id = get_the_ID();
		$product = wc_get_product( $product_id );
				setup_postdata( $loop->post );
	
	}
 	return $product;
}
}
}