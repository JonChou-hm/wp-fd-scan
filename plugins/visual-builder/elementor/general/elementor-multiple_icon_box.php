<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor multiple_icon_box
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_multiple_icon_box' ) ) {
class vb_elementor_multiple_icon_box extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_multiple_icon_box';
	}

	public function get_title() {
		return __( 'Multiple Icon Box', 'visual-builder' );
	}
 
	public function get_icon() {
		return 'vb_elementor_multiple_icon_box';
	}

	public function get_categories() {
		return [ 'visual-builder' ];
	}

	protected function register_controls() {
		$second=true;
   	 	include VISUALBUILDER_PATH . 'elementor/general/icon_box/elementor-multiple_icon_box-general.php';
   	 	include VISUALBUILDER_PATH . 'elementor/general/icon_box/elementor-icon_box-layout.php';
   		include VISUALBUILDER_PATH . 'elementor/general/icon_box/elementor-multiple_icon_box-style.php';
 	}

	protected function render() {
		$data = $this->get_settings_for_display();
		$args=[
			'key'	=> $this->get_id(),
			'id'	=>'multiple_icon_box' 
		] ;
		$config_args=$args; 
		$css_args=$args; 
		$config = [];
			$config['box_background_shape']=['shape'=>''];
			if(!empty($data['box_background_shape_shape'])){
				$config['box_background_shape']['shape']=$data['box_background_shape_shape'];		  
			}		
			
 
		$config_args['data'] = array_replace($data, $config);
 		$css = array(
			'between_border'				=> vb_elementor_data_between_border($data,'between_border'),
			'icon_box_list'				=> $data['icon_box_list'],
			
 		); 
  		$css_args['data'] = $css;
		$preview='';
		global $preview;
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
		$preview=true;	
		}
 		echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-multiple_icon_box vb-aw">';
		 	vb_multiple_icon_box_config($config_args);
			vb_elementor_inline_script($this);	
  			vb_elementor_inline_css($css_args);
		echo '</aside>';
		$preview='';
	}
}
\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_multiple_icon_box() );
}

 