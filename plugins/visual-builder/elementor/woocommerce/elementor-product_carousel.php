<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor Product Carousel
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_product_carousel' ) ) {
class vb_elementor_product_carousel extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_product_carousel';
	}

	public function get_title() {
		return __( 'Products Carousel', 'visual-builder' );
	}

	public function get_icon() {
		return 'vb_elementor_product_carousel';
	}

	public function get_categories() {
		return [ 'visual-builder' ];
	}

	protected function register_controls() {
		$elementor = [];
			
		$query_category=true;
 		$query_brand=true;
		$tbox_text = vb_translate_default('products');		
 		$tab=true;
		$view_all=true; 
 		$slider=true;
		$featured_image=true;
		
		global $item_box_default;
		$item_box_default =vb_element_default('product_item_box');
  	 	include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-query.php';
  		include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-tbox.php';
		include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-general.php';
		include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-featured-image.php';
 	 	include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-pagination.php';
	 	include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-layout.php';
   		include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-style.php';
	 $item_box_default='';
	}

		protected function render() {
			$data = $this->get_settings_for_display();
			$args=[
				'key'	=> $this->get_id(),
				'id'	=>'product_carousel' 
 			] ;
  			$config_args=$args; 
			$css_args=$args; 

  
 			$config = array(
				'category'						=> vb_elementor_data_select_2($data,'category'),
				'brand'							=> vb_elementor_data_select_2($data,'brand'),
				'image'							=> vb_elementor_data($data,'image','show','hide'),
				'post_title'					=> vb_elementor_data($data,'post_title','show','hide'),
				'price'							=> vb_elementor_data($data,'price','show','hide'),
				'excerpt'						=> vb_elementor_data($data,'excerpt','show','hide'),
				'product_meta'						=> vb_elementor_data($data,'product_meta','show','hide'),
				'countdown'						=> vb_elementor_data($data,'countdown','show','hide'),
 				'rating'						=> vb_elementor_data($data,'rating','show','hide'),
 				'instock'							=> vb_elementor_data($data,'instock','show','hide'),
				'backorder'							=> vb_elementor_data($data,'backorder','show','hide'),
				'outofstock'							=> vb_elementor_data($data,'outofstock','show','hide'),
				'instock'							=> vb_elementor_data($data,'instock','show','hide'),
				'addcompare'							=> vb_elementor_data($data,'addcompare','show','hide'),
				'addwish'							=> vb_elementor_data($data,'addwish','show','hide'),
				'addcart'							=> vb_elementor_data($data,'addcart','show','hide'), 
				'featured_image'							=> vb_elementor_data($data,'featured_image','show','hide'), 
				'pagination_ajax'				=> vb_elementor_data($data,'pagination_ajax','enable','disable'),
				 
				'effect'						=> 'slide',
				'pager_position'				=>'',
				'pager_visibility'				=>''
				
   			);
			$config['box_background_shape']=['shape'=>''];
			if(!empty($data['box_background_shape_shape'])){
				$config['box_background_shape']['shape']=$data['box_background_shape_shape'];		  
			}			
  			$config_args['data'] = array_replace($data, $config);
			
			
 			$css = array(
  				'between_border'				=> vb_elementor_data_between_border($data,'between_border'),
  				'tbox_wrap_align'				=> vb_empty($data,'tbox_wrap_align'),
  				'tbox_icon'						=> vb_empty($data,'tbox_icon'),
  				'tab_all_icon'					=> vb_empty($data,'tab_all_icon'),
  				'tabs'							=> vb_empty($data,'tabs'),
  			); 
   			$css_args['data'] = $css;
					
			$preview='';
			global $preview;
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$preview=true;	
			}
			echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-product_carousel vb-aw">';
				vb_product_carousel_config($config_args);
				vb_elementor_inline_script($this);			
				vb_elementor_inline_css($css_args);
			echo '</aside>';
			$preview='';
 		}
	}

	\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_product_carousel() );
}

 