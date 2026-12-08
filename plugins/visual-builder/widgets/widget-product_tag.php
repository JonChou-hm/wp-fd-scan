<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Register Widget product
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if ( !function_exists ( "vb_register_widget_product_tag" )){
add_action( 'widgets_init', 'vb_register_widget_product_tag' );
function vb_register_widget_product_tag() {
	if ( function_exists( "WC" ) ) {
    register_widget( 'vb_widget_product_tag' );
	}
}
}
if ( ! class_exists( 'vb_widget_product_tag' ) ) {
class vb_widget_product_tag extends WP_Widget {
 	function __construct() {
		if(has_filter('vb_theme_slug')){
			$slug=__('Theme','visual-builder');
		}else{
			$slug=__('Visual Builder','visual-builder');	
		}
		parent::__construct(
			'vb_product_tag',
			 $slug.' - '.  __('Product Tags', 'visual-builder') 
		);
	}


	
   /********** Update the widget info from the admin panel *******/
 	public function update( $new_instance, $old_instance ) {
	 $new_instance['title']= sanitize_text_field($new_instance['tbox_text']);
       return vb_removeEmptyValues($new_instance);
  	}
 	/********** Display the widget update form *******/
 	public function form( $instance ) { 
 		vb_widget_form('product_tag',$instance,$this->id_base,$this->number);
  	}	
    /**********  The widget For Display *******/
 	public function widget( $args, $instance ) {
		extract( $args );
		$key='widget_'.$this->id_base.'_'.$this->number;

		$args=array(
			'key'					=> $key,
			'id'					=> 'product_tag',
			'type'					=> 'element',
			'data'					=> vb_decode(vb_empty($instance,'data'),'dt'),
			'wrapper'				=> 'body:is(body)',
				'inline'				=> true,
		
		 );
		vb_config_item($args);	
 	}
}
}