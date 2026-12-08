<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor social_icons
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_social' ) ) {
class vb_elementor_social extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_social';
	}

	public function get_title() {
		return __( 'Social Profiles', 'visual-builder' );
	}
 
	public function get_icon() {
		return 'vb_elementor_social';
	}
	
	
	public function get_categories() {
		return [ 'visual-builder' ];
	}

	protected function register_controls() {
		
		$elementor["social_icons_start"]= 
		[
			"label"					=>  __( 'General', 'visual-builder' ), 
			"type"					=> "section_start",
		];	
		
		$elementor['is_external' ]=
		[
			"label"					=> __('Open in new window','visual-builder'),			
			'type'					=> 'switcher',
 			'return_value'			=> 1,
		];
		
		$elementor['nofollow' ]=
		[
			"label"					=> __('Add nofollow','visual-builder'),			
			'type'					=> 'switcher',
 			'return_value'			=> 1,
		];	
		$elementor['social_icons_end' ]=
		[
 			"type"					=> "section_end",
		];	
		vb_element_builder( $this,$elementor);
		$elementor=[];
		$social_icons_style= vb_social_icons_style_elementor();
		vb_element_builder( $this,$social_icons_style);

 	vb_element_builder( $this,vb_global_style_elementor());
 	}

	protected function render() {
  
		$data = $this->get_settings_for_display();
		$args=[
			'key'	=> $this->get_id(),
			'id'	=>'social' 
		] ;
		$config_args=$args; 
		$css_args=$args; 
		$config = ['social_list'=>'default'];
		$config_args['data'] = array_replace($data, $config);
 		$css = array(
			'social_list'=>'default'
    		); 
 		$css_args['data'] = $css;
		
		echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-social vb-aw">';
			vb_social_config($config_args);
			vb_elementor_inline_script($this);			
			vb_elementor_inline_css($css_args);
		echo '</aside>'; 
	}
}
\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_social() );
}

 