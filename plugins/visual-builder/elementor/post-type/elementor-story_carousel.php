<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor Story Carousel
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_story_carousel' ) ) {
class vb_elementor_story_carousel extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_story_carousel';
	}

	public function get_title() {
		return __( 'Stories Carousel', 'visual-builder' );
	}

	public function get_icon() {
		return 'vb_elementor_story_carousel';
	}

	public function get_categories() {
		return [ 'visual-builder' ];
	}

	protected function register_controls() {
		$elementor = [];
			
		$query_category=true;
 		$query_brand=true;
		$tbox_text = vb_translate_default('storys');		
 		$tab=true;
		$view_all=true; 
 		$slider=true;
		$featured_image=true;
		
		include VISUALBUILDER_PATH . 'elementor/post-type/story/elementor-story-query.php';
		include VISUALBUILDER_PATH . 'elementor/post-type/story/elementor-story-general.php';
		include VISUALBUILDER_PATH . 'elementor/post-type/story/elementor-story-layout.php';
 		include VISUALBUILDER_PATH . 'elementor/post-type/story/elementor-story-post-style.php';
 		include VISUALBUILDER_PATH . 'elementor/post-type/story/elementor-story-style.php';
		
		 
		
	 
	}

		protected function render() {
			$data = $this->get_settings_for_display();
			$args=[
				'key'	=> $this->get_id(),
				'id'	=>'story_carousel' 
 			] ;
  			$config_args=$args; 
			$css_args=$args; 

  
 			$config = array(
  				'image'							=> vb_elementor_data($data,'image','show','hide'),
				'post_title'					=> vb_elementor_data($data,'post_title','show','hide'),
				'story_like'					=> vb_elementor_data($data,'story_like','show','hide'),
			 
				
   			);
  			$config_args['data'] = array_replace($data, $config);
			
			
  			$css = array(
				'story_backdrop'				=> vb_empty($data,'story_backdrop'),
				'story_box_height'				=> vb_empty($data,'story_box_height'),
				'story_box_height_tablet'		=> vb_empty($data,'story_box_height_tablet'),
				'story_box_height_mobile'		=> vb_empty($data,'story_box_height_mobile'),
				'story_box_max_height'			=> vb_empty($data,'story_box_max_height'),
				'story_box_max_height_tablet'	=> vb_empty($data,'story_box_max_height_tablet'),
				'story_box_max_height_mobile'	=> vb_empty($data,'story_box_max_height_mobile'),
 				'story_box_ratio'				=> vb_elementor_data_unit($data,'story_box_ratio'),
 				'story_box_ratio_tablet'		=> vb_elementor_data_unit($data,'story_box_ratio_tablet'),
 				'story_box_ratio_mobile'		=> vb_elementor_data_unit($data,'story_box_ratio_mobile'),
			);    
			$css_args['data'] = $css;
 
			echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-story_carousel vb-aw">';
				vb_story_carousel_config($config_args);
				vb_elementor_inline_script($this);			
				vb_elementor_inline_css($css_args);
			echo '</aside>';
 		}
	}

	\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_story_carousel() );
}

 