<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor Product 
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_product_brand' ) ) {
class vb_elementor_product_brand extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_product_brand';
	}

	public function get_title() {
		return __( 'Product Brands', 'visual-builder' );
	}


	public function get_icon() {
		return 'vb_elementor_product_brand';
	}

	public function get_categories() {
		return [ 'visual-builder' ];
	}

	protected function register_controls() {
		$elementor = [];
			 
			 
  		$tbox_text = vb_translate_default('product_brands');		
		
		global $item_box_default;
		$item_box_default =vb_element_default('product_item_box');
   	 	include VISUALBUILDER_PATH . 'elementor/woocommerce/product_brand/elementor-product_brand-query.php';
		
  		include VISUALBUILDER_PATH . 'elementor/woocommerce/product/elementor-product-tbox.php';
		
		include VISUALBUILDER_PATH . 'elementor/woocommerce/product_brand/elementor-product_brand-general.php';
	 
	 	include VISUALBUILDER_PATH . 'elementor/woocommerce/product_brand/elementor-product_brand-layout.php';
 
   		include VISUALBUILDER_PATH . 'elementor/woocommerce/product_brand/elementor-product_brand-style.php'; 
		 $item_box_default='';
 		}

		protected function render() {
			$data = $this->get_settings_for_display();
			$args=[
				'key'	=> $this->get_id(),
				'id'	=>'product_brand' 
 			] ;
  			$config_args=$args; 
			$css_args=$args; 

  
 			$config = array(
				'category'						=> vb_elementor_data_select_2($data,'category'),
				'brand'							=> vb_elementor_data_select_2($data,'brand'),
   				'image'							=> vb_elementor_data($data,'image','show','hide'),
   				'image_second'					=> vb_elementor_data($data,'image_second','show','hide'),
				'brand_title'					=> vb_elementor_data($data,'brand_title','show','hide'),
				'brand_title_second'			=> vb_elementor_data($data,'brand_title_second','show','hide'),
				'brand_count'					=> vb_elementor_data($data,'brand_count','show','hide'),
				'brand_count_second'			=> vb_elementor_data($data,'brand_count_second','show','hide'),
			  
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
  				
  			); 
   			$css_args['data'] = $css;
			$preview='';
			global $preview;
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$preview=true;	
			}
 			echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-product_brand vb-aw">';
				vb_product_brand_config($config_args);
				vb_elementor_inline_script($this);			
				vb_elementor_inline_css($css_args);
			echo '</aside>';
			$preview='';
 		}
	}

	\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_product_brand() );
}

 