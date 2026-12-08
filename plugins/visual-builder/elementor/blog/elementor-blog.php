<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor Blog
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_blog' ) ) {
class vb_elementor_blog extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_blog';
	}

	public function get_title() {
		return __( 'Blog', 'visual-builder' );
	}

	public function get_icon() {
		return 'vb_elementor_blog';
	}
 

	public function get_categories() {
		return [ 'visual-builder' ];
	}
	 
	protected function register_controls() {
	 
		$option = [];
		
		$query_category=true;
		$tbox_text = vb_translate_default('blog');		
 		$tab=true;
		$view_all=true;
		$pagination=true;
		$second=true;
		
 		include VISUALBUILDER_PATH . 'elementor/blog/blog/elementor-blog-query.php';
		include VISUALBUILDER_PATH . 'elementor/blog/blog/elementor-blog-tbox.php';
		include VISUALBUILDER_PATH . 'elementor/blog/blog/elementor-blog-general.php';
		include VISUALBUILDER_PATH . 'elementor/blog/blog/elementor-blog-pagination.php';
	 	include VISUALBUILDER_PATH . 'elementor/blog/blog/elementor-blog-layout.php';
		  include VISUALBUILDER_PATH . 'elementor/blog/blog/elementor-blog-style.php';
 	}

	protected function render() {
		$data = $this->get_settings_for_display();
		$args=[
			'key'	=> $this->get_id(),
			'id'	=>'blog' 
		] ;
		$config_args=$args; 
		$css_args=$args; 
		$config = array(
			'category'						=> vb_elementor_data_select_2($data,'category'), 
			'image'							=> vb_elementor_data($data,'image','show','hide'),
			'image_second'							=> vb_elementor_data($data,'image_second','show','hide'),
			'post_title'					=> vb_elementor_data($data,'post_title','show','hide'),
			'post_title_second'					=> vb_elementor_data($data,'post_title_second','show','hide'),
			'excerpt'						=> vb_elementor_data($data,'excerpt','show','hide'),
			'excerpt_second'				=> vb_elementor_data($data,'excerpt','show','hide'),
			'post_meta'						=> vb_elementor_data($data,'post_meta','show','hide'),
			'post_meta_second'						=> vb_elementor_data($data,'post_meta_second','show','hide'),
			'read_more'						=> vb_elementor_data($data,'read_more','show','hide'),
			'read_more_second'						=> vb_elementor_data($data,'read_more_second','show','hide'),
			'category_badge'							=> vb_elementor_data($data,'category_badge','show','hide'),
			'category_badge_second'							=> vb_elementor_data($data,'category_badge_second','show','hide'),
			'pagination_ajax'				=> vb_elementor_data($data,'pagination_ajax','enable','disable'),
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
  			'tabs'
		); 
		$css_args['data'] = $css;
		$preview='';
		global $preview;
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$preview=true;	
		}		
		echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-blog vb-aw">';
			vb_blog_config($config_args);
			vb_elementor_inline_script($this);			
			vb_elementor_inline_css($css_args);
		echo '</aside>';
		$preview='';		
	}
	
}

\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_blog() );

 
} 