<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Options
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 if( ! function_exists( 'vb_product_options' ) ) {
add_filter('vb_element_options', 'vb_product_options');
function vb_product_options($global) {
 
 	$global['product'] = 
	[
		'name'			=> 	esc_html__('Products','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/woocommerce/product.png',
 		'type'			=>  'element',
		'group'				=>__( 'Woocommerce', 'visual-builder' ), 
   	]; 
	 
 	$option=[];
	$query_category=true;
	$query_brand=true;
	$tbox_text = vb_translate_default('products');		
 	$tab=true;
 	$disable_ajax=true;
	$view_all=true;
  	$pagination=true;
	$featured_image=true; 
	$second=true;
	
  	
	$option['general']['group']					= __('General','visual-builder');
	$option['layout']['group']					= __('Layout','visual-builder');
 	$option['box-style']['group']		 		= __('Box Style','visual-builder'); 
 	$option['title-box-style']['group']			= __('Title Box Style','visual-builder'); 
 	$option['image-style']['group']				= __('Image Style','visual-builder'); 
 	$option['content-style']['group']			= __('Content Style','visual-builder'); 
 	$option['pagination-style']['group']		= __('Pagination Style','visual-builder');  
	
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-query.php';
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-tbox.php';
	
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-general.php';
 	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-featured_image.php';	
	
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-pagination.php';
	
	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-layout.php';
  	include VISUALBUILDER_PATH . 'element/woocommerce/product/product-style.php';
 
 	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  				  						
    
	$global['product']['options']=$option;
     return $global;
} 
 }
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Config
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_product_config' ) ) {
add_filter('vb_element_product', 'vb_product_config');
function  vb_product_config( $args=array() ) {
    wp_reset_postdata();

	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
 	$data['post_type']='product';
   	$classes = array(
 		'vb-product',
 		'vb-item-wrapper',
    		vb_tab_class($data),
    	vb_box_class($data,'product'),
		vb_product_class($data)
  	);
 
	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  		<?php vb_box_class($data,'box','boxed');?>  
		<?php vb_date_ajax($data,'product');?>
        <?php vb_tbox($data);?>
        <div class="vb-item-content">
  		<?php vb_box_class($data,'box','boxed-content');?>  
        <?php vb_tbox($data,'product','side');?>
        <?php vb_featured_image($data );  ?>
		
		<?php 
		
		$count=0;
		foreach (vb_qurey_tabs($data) as  $tab_key => $tab_value) {
			$data=array_replace($data,$tab_value);
			$count++;  			 
			?>
        
             <div class="vb-item-wrap <?php echo esc_attr(vb_item_wrap_class($data,$tab_key,$count));?>">
                 <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data,'','dragscroll'));?>">
                     <?php vb_post_list($data);?>
                 </div>	
             </div>
             
		<?php }?>


        </div>
		<?php vb_pagination($data); ?>

	</div>	
<?php
	  wp_reset_postdata();

	
	}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Css
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_product_css' ) ) {
add_filter('vb_element_css_product', 'vb_product_css');
add_filter('vb_element_css_product_carousel', 'vb_product_css');
add_filter('vb_element_css_single_product_related', 'vb_product_css');
add_filter('vb_element_css_single_product_related_carousel', 'vb_product_css');
add_filter('vb_element_css_single_product_upsells', 'vb_product_css');
add_filter('vb_element_css_single_product_upsells_carousel', 'vb_product_css');
add_filter('vb_element_css_product_cat', 'vb_product_css');
add_filter('vb_element_css_product_cat_carousel', 'vb_product_css');
function  vb_product_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$item_css=vb_product_style_css($data,$responsive); 
	
	
  	$css =vb_item_css($wrapper,$item_css); 
	$css.=vb_post_second_style_css($wrapper,$data,$responsive); 

	return $css;
 
} 
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Style
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_product_style' ) ) {
add_filter('vb_element_style_product', 'vb_product_style');
add_filter('vb_element_style_product_carousel', 'vb_product_style');
 
add_filter('vb_element_style_single_product_related', 'vb_product_style');
add_filter('vb_element_style_single_product_related_carousel', 'vb_product_style'); 
add_filter('vb_element_style_single_product_upsells', 'vb_product_css');
add_filter('vb_element_style_single_product_upsells_carousel', 'vb_product_css');
add_filter('vb_element_style_product_cat', 'vb_product_style');
add_filter('vb_element_style_product_cat_carousel', 'vb_product_style');

add_filter('vb_element_style_product_cat', 'vb_product_style');
add_filter('vb_element_style_product_cat_carousel', 'vb_product_style');
function  vb_product_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style= vb_fontfamily_style($style,$data);
   	return $style;
 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Product Preview Js
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_preview_product' ) ) {
 add_action('vb_preview_main_element','vb_preview_product');
function  vb_preview_product() {
	?>
	<script type="text/javascript" >
	
		function vb_preview_element_css_product($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
 			var $item_css=vb_product_style_css($data,$responsive); 
			var $css =vb_item_css($wrapper,$item_css);
			$css+=vb_post_second_style_css($wrapper,$data,$responsive);
 			return vb_isset($css);
		};
		function vb_preview_element_style_product($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
	 		$style=vb_fontfamily_style($style,$data);
 			return vb_isset($style);
		};
		function vb_preview_element_js_product($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-product');
  			var $data =$args.data;
 			var $count=0;
 			$wrapper.vb_tbox_class_js($data);
 			$wrapper.vb_box_class_js($data,'product');
 			$wrapper.vb_image_class_js($data,'product');
 			$wrapper.vb_product_class($data);
  
		};
		function vb_preview_element_js_product_cat($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-product');
  			var $data =$args.data;
 			var $count=0;
 			$wrapper.vb_box_class_js($data,'product');
 			$wrapper.vb_image_class_js($data,'product_cat');
 		//	$wrapper.vb_tbox_class_js($data);
			
 		};
		
		vb_preview_element_css['product']= vb_preview_element_css_product;  
		vb_preview_element_css['product_carousel']=vb_preview_element_css_product;  
		 
		vb_preview_element_css['single_product_related']=vb_preview_element_css_product;  
		vb_preview_element_css['single_product_related_carousel']=vb_preview_element_css_product;
		 
		vb_preview_element_css['single_product_upsells']=vb_preview_element_css_product;  
		vb_preview_element_css['single_product_upsells_carousel']=vb_preview_element_css_product; 
		
		vb_preview_element_css['product_cat']=vb_preview_element_css_product; 
		vb_preview_element_css['product_cat_carousel']=vb_preview_element_css_product; 
		
		vb_preview_element_css['product_brand']=vb_preview_element_css_product; 
		vb_preview_element_css['product_brand_carousel']=vb_preview_element_css_product; 		
	
		 
		vb_preview_element_style['product']=vb_preview_element_style_product;  
		vb_preview_element_style['product_carousel']=vb_preview_element_style_product;  
		
		vb_preview_element_style['single_product_related']=vb_preview_element_style_product;  
	 	vb_preview_element_style['single_product_related_carousel']=vb_preview_element_style_product; 
		vb_preview_element_style['single_product_upsells']=vb_preview_element_style_product;  
	 	vb_preview_element_style['single_product_upsells_carousel']=vb_preview_element_style_product; 
		
 		vb_preview_element_style['product_cat']=vb_preview_element_style_product; 
		vb_preview_element_style['product_cat_carousel']=vb_preview_element_style_product; 
		
 		vb_preview_element_style['product_brand']=vb_preview_element_style_product; 
		vb_preview_element_style['product_brand_carousel']=vb_preview_element_style_product; 		
  		 
		vb_preview_element_js['product']=vb_preview_element_js_product;   
		vb_preview_element_js['product_carousel']=vb_preview_element_js_product; 
		 
		vb_preview_element_js['single_product_related']=vb_preview_element_js_product;    
		vb_preview_element_js['single_product_related_carousel']=vb_preview_element_js_product; 
		
		vb_preview_element_js['single_product_upsells']=vb_preview_element_style_product;  
	 	vb_preview_element_js['single_product_upsells_carousel']=vb_preview_element_style_product; 		  
		
		vb_preview_element_js['product_cat']=vb_preview_element_js_product_cat;  
		vb_preview_element_js['product_cat_carousel']=vb_preview_element_js_product_cat;  
		
		vb_preview_element_js['product_brand']=vb_preview_element_js_product_cat;  
		vb_preview_element_js['product_brand_carousel']=vb_preview_element_js_product_cat;  		
	</script>
	<?php
 
}
}
 