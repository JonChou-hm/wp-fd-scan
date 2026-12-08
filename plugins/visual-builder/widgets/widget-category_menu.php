<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Register Widget Category menu
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if ( !function_exists ( "vb_register_widget_category_menu" )){
add_action( 'widgets_init', 'vb_register_widget_category_menu' );
function vb_register_widget_category_menu() {
    register_widget( 'vb_widget_category_menu' );
}
}
if ( ! class_exists( 'vb_widget_category_menu' ) ) {
class vb_widget_category_menu extends WP_Widget {
 	function __construct() {
		if(has_filter('vb_theme_slug')){
			$slug=__('Theme','visual-builder');
		}else{
			$slug=__('Visual Builder','visual-builder');	
		}
		parent::__construct(
			'vb_category_menu',
			 $slug.' - '.  __('Category Menu', 'visual-builder') 
		);
	}
 
	
   /********** Update the widget info from the admin panel *******/
 	public function update( $new_instance, $old_instance ) {
	 $new_instance['title']= sanitize_text_field($new_instance['tbox_text']);
       return vb_removeEmptyValues($new_instance);
  	}
 	/********** Display the widget update form *******/
 	public function form( $instance ) { 
 		vb_widget_form('category_menu',$instance,$this->id_base,$this->number);
  	}	
    /**********  The widget For Display *******/
 	public function widget( $args, $instance ) {
		extract( $args );
		$key='widget_'.$this->id_base.'_'.$this->number;
		$args=array(
			'key'					=> $key,
			'id'					=> 'category_menu',
			'type'					=> 'element',
			'data'					=> vb_decode(vb_empty($instance,'data'),'dt'),
			'wrapper'				=> 'body:is(body)',
			'inline'				=> true,
		 );
		
   			 
		vb_config_item($args);		 
		
 
 	}
}
}