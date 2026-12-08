<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Related Products Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_related_products_preview' ) ) {
function vb_woocommerce_related_products_preview( $data = array() ) {
if ( function_exists( "is_woocommerce" ) ) {
 	$data['post_type']='product';
   	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
  		vb_module_class($data,'product'),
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
 																		Related Products Carousel Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_related_products_carousel_preview' ) ) {
function vb_woocommerce_related_products_carousel_preview( $data = array() ) {
if ( function_exists( "is_woocommerce" ) ) {
  	$data['post_type']='product';
   	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
  		vb_module_class($data,'product'),
    	vb_box_class($data,'product'),
		vb_product_class($data),
 		vb_slider_class($data),
  	);
  	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
         <?php vb_tbox($data);?>
        <div class="vb-item-content">
		<div class="vb-slider-content">
            <div class="vb-item-list">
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
 																		Related Products  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_related_products' ) ) {
function vb_woocommerce_related_products( $data = array() ) {
if ( function_exists( "is_woocommerce" ) ) {

	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;  
	}
	$posts_per_page = intval(vb_empty($data,'posts_per_page',-1));
 	$orderby	= vb_empty($data,'orderby','rand');
	$order	=  vb_empty($data,'order','desc');
 
	$related_products  = array_filter( array_map( 'wc_get_product', wc_get_related_products( $product->get_id(), $posts_per_page, $product->get_upsell_ids() ) ), 'wc_products_array_filter_visible' );
  	$related_products  = wc_products_array_orderby( $related_products, $orderby, $order );
	
	
  	if ( $related_products ) :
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
                 foreach ( $related_products as $related_product ):
                    $post_object = get_post( $related_product->get_id() );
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
 																		Related Products Carousel
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_woocommerce_related_products_carousel' ) ) {
function vb_woocommerce_related_products_carousel( $data = array() ) {
if ( function_exists( "is_woocommerce" ) ) {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;  
	}
	$posts_per_page = intval(vb_empty($data,'posts_per_page',-1));
 	$orderby	= vb_empty($data,'orderby','rand');
	$order	=  vb_empty($data,'order','desc');
 
	$related_products  = array_filter( array_map( 'wc_get_product', wc_get_related_products( $product->get_id(), $posts_per_page, $product->get_upsell_ids() ) ), 'wc_products_array_filter_visible' );
  	$related_products  = wc_products_array_orderby( $related_products, $orderby, $order );
	
  	if ( $related_products ) :
 	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
  		vb_slider_class($data),
 		'vb-carousel',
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
                 foreach ( $related_products as $related_product ):
                    $post_object = get_post( $related_product->get_id() );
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
	$post_data='';
	endif;
}
}
}
