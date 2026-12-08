<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Options
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 if( ! function_exists( 'vb_product_brands_options' ) ) {
add_filter('vb_element_options', 'vb_product_brands_options');
function vb_product_brands_options($global) {
 
 	$global['product_brand'] = 
	[
		'name'			=> 	esc_html__('Product Brands','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/woocommerce/product_brand.png',
 		'type'			=>  'element',
		'group'				=>__( 'Woocommerce', 'visual-builder' ), 
   	]; 
	 
 	$option=[];
  	$tbox_text = vb_translate_default('product_brands');		
  	$second = true;		
   
  	include VISUALBUILDER_PATH . 'element/woocommerce/product_brand/product_brand-query.php'; 
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-tbox.php';
	include VISUALBUILDER_PATH . 'element/woocommerce/product_brand/product_brand-general.php';
	include VISUALBUILDER_PATH . 'element/woocommerce/product_brand/product_brand-layout.php';
	include VISUALBUILDER_PATH . 'element/woocommerce/product_brand/product_brand-style.php';
	
 	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  				  						
    
	$global['product_brand']['options']=$option;
     return $global;
} 
 }
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Config
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_product_brand_config' ) ) {
add_filter('vb_element_product_brand', 'vb_product_brand_config');
function  vb_product_brand_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
  
 	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
  		vb_module_class($data,'product_brand'),
    	vb_box_class($data,'product'),
		'vb-product'
  	);
	$post_data='';
  	global $post_data;
 	$post_data=$data; 
 	$post_data['post_type']='product_brand';
	
	$terms = get_terms(vb_product_brand_terms_args($data));
  	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  		<?php vb_box_class($data,'box','boxed');?>  
         <?php vb_tbox($data);?>
        <div class="vb-item-content">
  		<?php vb_box_class($data,'box','boxed-content');?>  
        <div class="vb-item-wrap">
            <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data,'','dragscroll'));?>">
				<?php 
                $count=vb_post_count();
				if(!empty($terms) ) : 
                foreach ( $terms as $term ) :
				
					$count++;
					$post_data['post']='';
					$post_data['post']=$term;
					vb_post_layout($count);
 					$post_data['post']='';
				endforeach; 
				endif;
				vb_post_after($count);
                ?>  
			</div>	
			</div>	
        </div>
 
	</div>	
<?php
}
}


  