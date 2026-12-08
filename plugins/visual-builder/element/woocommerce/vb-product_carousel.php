<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Carousel Options
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_product_carousel_options' ) ) {
add_filter('vb_element_options', 'vb_product_carousel_options');
function vb_product_carousel_options($global) {
 	
	
	$global['product_carousel'] = 
	[
		'name'			=> 	esc_html__('Products Carousel','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/woocommerce/product_carousel.png',
 		'type'			=>  'element',
		'group'			=>__( 'Woocommerce', 'visual-builder' ), 
   	]; 
	
 	$option=[];
	$query_category=true;
	$query_brand=true; 
	$tbox_text = vb_translate_default('products');		
	$tab=true;
	$view_all=true; 
	$slider=true; 
	$featured_image=true; 
	$row=true; 
	$option['general']['group']					= __('General','visual-builder');
	$option['layout']['group']					= __('Layout','visual-builder');
 	$option['slider']['group']		 			= __('Sliders','visual-builder'); 
 	$option['box-style']['group']		 		= __('Box Style','visual-builder'); 
 	$option['title-box-style']['group']			= __('Title Box Style','visual-builder'); 
 	$option['image-style']['group']				= __('Image Style','visual-builder'); 
 	$option['content-style']['group']			= __('Content Style','visual-builder'); 
   	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-query.php';
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-tbox.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-general.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-featured_image.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-layout.php';
	
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-slider.php';
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-style.php';
	
 
	$option['tab_group'][__('Slider','visual-builder')]=
	[
		"or_unfold"			=> [
									['{{px}}'=>'grid'], 
								],
	]; 
 	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  
 												
    
	$global['product_carousel']['options']=$option;
     return $global;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Carousel Config
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_carousel_config' ) ) {
add_filter('vb_element_product_carousel', 'vb_product_carousel_config');
function  vb_product_carousel_config( $args=array() ) {
  $data=array();
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	$data['post_type']='product';
	$data['carousel']=true;
 
 	$classes = array(
  		'vb-carousel',
   		'vb-ajax-tabs',
		'vb-item-wrapper',
     	vb_box_class($data,'product'),
 		vb_slider_class($data,'carousel'),
		vb_product_class($data)
		
   	);
 	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  		<?php vb_box_class($data,'box','boxed');?>  
		<?php vb_date_ajax($data);?>
		<?php vb_tbox($data,'product');?>
		<div class="vb-item-content">
  		<?php vb_box_class($data,'box','boxed-content');?>  
          <?php vb_tbox($data,'product','side');?>
      
        <?php vb_featured_image($data );  ?>
		<div  class="vb-slider-content" >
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
  