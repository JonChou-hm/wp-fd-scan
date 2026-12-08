<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor contact_form_7
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_contact_form_7' ) ) {
class vb_elementor_contact_form_7 extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_contact_form_7';
	}

	public function get_title() {
		return __( 'Contact Form 7', 'visual-builder' );
	}


	public function get_icon() {
		return 'vb_elementor_contact_form_7';
	}

	public function get_categories() {
		return [ 'visual-builder' ];
	}

	protected function register_controls() {
		
		$elementor['general_start']= 
		[
			"label"					=>  __('General','visual-builder'),
			"type"					=> "section_start",
		];		
		$elementor['contactform']=
		[
			'label'			=>__('Contact Form','visual-builder'),
			'type'			=> 'select' ,
			"options"		=> vb_contactform_7_options([],true),			
		];
	 
		$elementor['general_end']= 
		[
			"type"					=> "section_end",
		];	
		vb_element_builder( $this,$elementor);
		$elementor=[];
		$form_style = vb_form_style_elementor();
		unset($form_style['form_space']);
		vb_element_builder( $this,$form_style);
		
		 	vb_element_builder( $this,vb_global_style_elementor());

 
 	}

	protected function render() {
		$data = $this->get_settings_for_display();
		$args=[
			'key'	=> $this->get_id(),
			'id'	=>'contact_form_7' 
		] ;
		$config_args=$args; 
		$css_args=$args; 
		$config = [];
		$css = array(); 
 		
		$config_args['data'] = array_replace($data, $config);
   		$css_args['data'] = $css;
		
		echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-contact_form_7 vb-aw">';
			vb_contact_form_7_config($config_args);
			vb_elementor_inline_script($this);			
			vb_elementor_inline_css($css_args);
		echo '</aside>';
	}
}
\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_contact_form_7() );
}

 