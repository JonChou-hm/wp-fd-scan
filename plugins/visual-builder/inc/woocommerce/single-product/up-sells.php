<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Upsell Display Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_upsell_display_preview' ) ) {
function vb_woocommerce_upsell_display_preview( $data = array() ) {
if ( function_exists( "is_woocommerce" ) ) {

 	$data['post_type']='product';
   	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
    	vb_box_class($data,'product'),
		vb_product_class($data)
  	);
	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
         <?php vb_tbox($data);?>
        <div class="vb-item-content">
        <div class="vb-item-wrap">
            <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data,'','dragscroll'));?>">
                <?php vb_post_list($data);?>
             </div>	
        </div>
 
	</div>	
	</div>	
    <?php 
}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Upsell Display Carousel Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_upsell_display_carousel_preview' ) ) {
function vb_woocommerce_upsell_display_carousel_preview( $data = array() ) {
if ( function_exists( "is_woocommerce" ) ) {

  	$data['post_type']='product';
   	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
    	vb_box_class($data,'product'),
		vb_product_class($data),
 		vb_slider_class($data),
  	);
  	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
		<?php vb_tbox($data);?>
        <div class="vb-item-content">
		<div class="vb-slider-content">
            <div class="vb-item-list <?php echo esc_attr(vb_column_width_class($data,'','dragscroll'));?>">
                <?php vb_post_list($data);?>
             </div>	
			<?php vb_post_carousel($data);?>
		</div>
   	</div>	
   	</div>	
    <?php 
}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Upsell Display
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_upsell_display' ) ) {
function vb_woocommerce_upsell_display( $data = array() ) {
if ( function_exists( "is_woocommerce" ) ) {

	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;  
	}
	$posts_per_page= intval(vb_empty($data,'posts_per_page',-1));
 	$orderby= vb_empty($data,'orderby','rand');
	$order=  vb_empty($data,'order','desc');
 	$upsells = wc_products_array_orderby( array_filter( array_map( 'wc_get_product',$product->get_upsell_ids() ), 'wc_products_array_filter_visible' ), $orderby, $order );
	$upsells = $posts_per_page > 0 ? array_slice( $upsells, 0, $posts_per_page ) : $upsells;
	
  	if ( !empty($upsells) ) :
 	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
    	vb_box_class($data,'product'),
		vb_product_class($data)
  	);
	$post_data='';
  	global $post_data;
 	$post_data=$data; 
 	$post_data['post_type']='product';	
   	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
		<?php vb_tbox($data);?>
        <div class="vb-item-content">
		<div class="vb-item-wrap">
            <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data,'','dragscroll'));?>">
				<?php 
				 
 				$count=vb_post_count();
				foreach ( $upsells as $upsell ):
					$post_object = get_post( $upsell->get_id() );
 					setup_postdata( $GLOBALS['post'] = $post_object );
					vb_post_layout($count);
				endforeach;
				vb_post_after($count);
 
                ?>
             </div>	
         </div>
         </div>
    
	</div>	
    <?php 
	$post_data=''; 
	endif;
}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Upsell Products Carousel
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_upsell_display_carousel' ) ) {
function vb_woocommerce_upsell_display_carousel( $data = array(),$return='') {
if ( function_exists( "is_woocommerce" ) ) {

	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;  
	}
	$posts_per_page= intval(vb_empty($data,'posts_per_page',-1));
 	$orderby= vb_empty($data,'orderby','rand');
	$order=  vb_empty($data,'order','desc');
 
	$upsells = wc_products_array_orderby( array_filter( array_map( 'wc_get_product', $product->get_upsell_ids() ), 'wc_products_array_filter_visible' ), $orderby, $order );
	$upsells = $posts_per_page > 0 ? array_slice( $upsells, 0, $posts_per_page ) : $upsells;
	
  	if ( $upsells ) :
  	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
 		'vb-carousel',
 		vb_slider_class($data),
    	vb_box_class($data,'product'),
		vb_product_class($data)
  	);
	
	$post_data='';
  	global $post_data;
 	$post_data=$data; 
 	$post_data['post_type']='product';	
 	$post_data['carousel']=true;	
  	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
         <?php vb_tbox($data);?>
        <div class="vb-item-content">
		<div class="vb-slider-content">
             <div class="vb-item-list <?php echo esc_attr(vb_column_width_class($data,'','dragscroll'));?>">
                 <?php 
  				$count=vb_post_count();
				foreach ( $upsells as $upsell ):
					$post_object = get_post( $upsell->get_id() );
 					setup_postdata( $GLOBALS['post'] = $post_object );
					vb_post_layout($count);
				endforeach;
				vb_post_after($count);
				?>
             </div>	
             
		<?php vb_post_carousel($data);?>
		</div>
	</div>
 
	</div>	
    <?php 
	endif;
	$post_data='';
	
}
}
}
