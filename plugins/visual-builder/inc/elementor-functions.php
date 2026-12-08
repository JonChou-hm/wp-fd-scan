<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Elemontor Data
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_elementor_data' ) ) {
function vb_elementor_data($data,$id=false,$yes=1,$no=0){
	$data_id=isset( $data[ $id] )? $data[$id] : '';
	if($data_id=='yes' || $data_id==1||  $data_id=='show'){
		 return $yes;
	 }else{
		 return $no;
	 }
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Elemontor Select 2
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_elementor_data_select_2' ) ) { 
function vb_elementor_data_select_2($data,$id){
	$data_id=isset( $data[ $id] )? $data[$id] : '';

	$new_array=array();
	if(!empty($data_id) && is_array($data_id)){
	foreach($data_id as $key => $value){
		$new_array[esc_html($value)]=1;
	}
	}
	return $new_array;
 
}    
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Elemontor Date Shadow
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elementor_data_shadow' ) ) {
function vb_elementor_data_shadow( $data, $id = 'shadow' ) {
	$box_shadow=[];
	if(vb_empty($data,$id.'_popover')=='yes'){

	if(vb_isset_2($data,$id.'_horizontal','size')){
		$box_shadow['horizontal']=$data[$id.'_horizontal']['size'];
	}
	
	if(vb_isset_2($data,$id.'_vertical','size')){
		$box_shadow['vertical']=$data[$id.'_vertical']['size'];
	}
	
	if(vb_isset_2($data,$id.'_blur','size')){
		$box_shadow['blur']=$data[$id.'_blur']['size'];
	}
	
	if(vb_isset_2($data,$id.'_spread','size')){
		$box_shadow['spread']=$data[$id.'_spread']['size'];
	}
	
	if(vb_empty($data,$id.'_color')){
		$box_shadow['color']=$data[$id.'_color'];
	}
	
	if(vb_empty($data,$id.'_inset')=='yes'){
		$box_shadow['position']='inset';
	}
	}
	return $box_shadow;
}
		 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Elemontor Date Between Border
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elementor_data_between_border' ) ) {
function vb_elementor_data_between_border( $data, $id = 'shadow' ) {
	$border=[];
	if(vb_empty($data,$id.'_popover')=='yes'){
	
		if(vb_isset_2($data,$id.'_width','size')){
			$border['width']=$data[$id.'_width']['size'];
		}
	}
 	return $border;
}
		 
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Elemontor Date Between Border
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elementor_data_unit' ) ) {
function vb_elementor_data_unit($data, $id = '' ) {
	$array=[];
 	if(vb_isset_2($data,$id,'size')){
		$array[$id]=$data[$id]['size'];
	}
  	return $array;
}
		 
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Elemontor Date Between Border
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elementor_inline_css' ) ) {
function vb_elementor_inline_css( $args) {
	extract(vb_extract($args));
	$args['wrapper'] = 'body.visual-builder .elementor-element '; 

 	$css=[];
	$css['css']='';
	$css['tablet_css']='';
	$css['mobile_css']='';
 				
	if(has_filter('vb_element_css_'.$id)) {
		$args['responsive']='';
		$item_css= apply_filters('vb_element_css_'.$id, $args);
		if(!empty($item_css)){
			$css['css'].= $item_css;
		}
					
		$args['responsive']='_tablet';
		$tablet_item_css= apply_filters('vb_element_css_'.$id, $args);
		if(!empty( $tablet_item_css)){
			$css['tablet_css'].= $tablet_item_css;
		}
					
 
		$args['responsive']='_mobile';
		$mobile_item_css= apply_filters('vb_element_css_'.$id, $args);
		if(!empty( $mobile_item_css)){
			$css['mobile_css'].=$mobile_item_css;
		}	
	}
 	if(has_filter('vb_element_css_element')) {
		$args['responsive']='';
		$element_item_css= apply_filters('vb_element_css_element', $args);
		if(!empty($element_item_css)){
			$css['css'].= $element_item_css;
		}
 		
		$args['responsive']='_tablet';
		$tablet_element_item_css= apply_filters('vb_element_css_element', $args);
		if(!empty( $tablet_element_item_css)){
			$css['tablet_css'].= $tablet_element_item_css;
		}
		
		
		$args['responsive']='_mobile';
		$mobile_element_item_css= apply_filters('vb_element_css_element', $args);
 		if(!empty( $mobile_element_item_css)){
			$css['mobile_css'].=$mobile_element_item_css;
		}	
 
	} 
	if(!empty($css['css']) || !empty( $css['tablet_css'])  || !empty( $css['mobile'])){

		echo '<style class="vb_preview_css" type="text/css">';
					 
		if(!empty($css['css'])){
			echo wp_kses($css['css'],vb_kses());
		}
		if(!empty( $css['tablet_css'])){
			echo wp_kses('@media (max-width: 1024px)  {'.$css['tablet_css'].'}',vb_kses());
		}
		if(!empty( $css['mobile'])){
			echo wp_kses('@media (max-width: 750px)  {'.$css['tablet_css'].'}',vb_kses());
		}	 
		echo '</style>';
	}
	if(has_filter('vb_element_style_'.$id)) {
		$style= apply_filters('vb_element_style_'.$id, $args);
 		if (!empty($style)) {
			echo '<div class="vb_preview_style"  >';
			foreach ($style as $id => $href) {
				$link='link';
				echo  '<'.esc_attr($link).' rel="stylesheet" id="vb_' . esc_attr($id) . '-css" href="' . esc_url($href) . '" '.esc_attr('media').'="all" />';
			}
			echo '</div>';
		}
	}
}				
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Elemontor Inline Script
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elementor_inline_script' ) ) {
function vb_elementor_inline_script( $widget ) {
	if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
 		$script='script';
		$javascript='type="text/javascript"';
		echo '<div class="vb-elementor-script">';
		echo '<'.esc_attr($script).' src="' . esc_url( VISUALBUILDER_DIR . '/assets/js/preview.js' ) . '" id="vb_preview-js"></'.esc_attr($script).'>';
		echo '<'.esc_attr($script).' type="text/javascript">';
		echo '(function($) {
				"use strict";
				jQuery(document).ready(function() {
					$("body .vb-el-' . esc_html( $widget->get_id() ) . '").vb_element_preview();
				});
			})(jQuery);';
		echo '</'.esc_attr($script).'>';
		echo '</div>';
	}
}
}
if( ! function_exists( 'vb_elementor_icon_image' ) ) {
function vb_elementor_icon_image( $widget_icon, $icon_url ) {
 	?>
		<style>
			
		.elementor-element .icon <?php echo '.'.esc_html($widget_icon);?> {
		   background-size: contain;
		  width: 100%;
		 
		  height: 42px;
		  display: block;
		  background-position: center;
		  background-repeat: no-repeat;
		
		}
		
		<?php echo '.'.esc_html($widget_icon);?>{
		   background-image: url('<?php echo esc_url($icon_url);?>');
		}
 
		</style>
		<?php
 
}
}
 