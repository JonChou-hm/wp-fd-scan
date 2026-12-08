<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element Global
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_builder_element_global' ) ) {
function vb_builder_element_global($elements=array()) {
  
 
	if(!empty(vb_element_options())){ 
	foreach(vb_element_options()  as $id => $properties):
	
 		$type =vb_empty($properties,'type');
		$page = wp_unslash(filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ));

		if($type=='settings' && $page==='vb_frontend'){ 
			
			if(empty($elements)){
				$elements=array();
				$elements[esc_html($id)]['data']='';
 			}
		
			$elements[esc_html($id)]['id']=$id;
			$elements[esc_html($id)]['type']=$type;
			
  			vb_builder_element(vb_empty($id),vb_empty($elements,vb_empty($id)),true);
							
		}
		if($type=='options'){ 
			
			if(empty($elements)){
				$elements=array();
				$elements[esc_html($id)]['data']=vb_builder_element_default($id);
 			}
		
			$elements[esc_html($id)]['id']=$id;
			$elements[esc_html($id)]['type']=$type;
			
  			vb_builder_element(vb_empty($id),vb_empty($elements,vb_empty($id)));
							
		}
		
		
		 
			
	endforeach;
	}
	 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_builder_element_list' ) ) {
function vb_builder_element_list($elements=array()) {

	if(!empty($elements)){ 
	foreach($elements  as $element_key => $element_value):
					
		$element_type =vb_empty($element_value,'type');
 		if($element_type !== 'settings' && $element_type !== 'global') {

 			vb_builder_element(vb_empty($element_key),vb_empty($element_value));
			
		}
				
	endforeach;
	}
	 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_builder_element' ) ) {
function vb_builder_element($key=false,$value=false,$settings=false) {
	global $post;
   
	$id = vb_empty($value,'id');
	$type = vb_empty($value,'type');
	$data = vb_empty($value,'data');
	$element = vb_empty($value,'element');
  	$element_options_id = vb_element_options($id);
	$element_data= vb_empty(vb_decode($data,'dt'));
    	
  	if(!empty($style)){
		$style=  'style="'.$style.'"';
 	}
 

	echo '<li  class="vb_element" data-key="'.esc_attr($key).'" data-id="'.esc_attr($id).'"  data-type="'.esc_attr($type).'"  '.wp_kses(vb_builder_css_preview($element_options_id,$element_data),vb_kses()).' >';
		
 		echo '<vb_data>'.wp_kses($data,vb_kses()).'</vb_data>';
			echo '<div class="vb_element_wrap"  >';
			echo '<div class="vb_element_middle"  >';


				echo '<div class="vb_element_heading"  >';
				echo '<div class="vb_element_title"  >';
 				if(!empty($element_options_id['img'])){
 					$img='img';
		 			 echo wp_kses("<{$img} class='vb_element_img' src='{$element_options_id['img']}' >",vb_kses());
				}
				if(!empty($element_options_id['name'])){
					echo '<span class="vb_element_name" >';
					echo esc_html($element_options_id['name']);
					echo '</span>';
				}
					echo '<span class="vb_element_description" >';
					echo wp_kses(vb_builder_html_preview($element_options_id,$element_data),vb_kses());
					echo '</span>';
					  
				echo '</div>';
			
				echo '<div class="vb_element_setting">';
					echo '<a class="vb_element_options vb_icn_options" title="'.esc_html__('Options','visual-builder').'"></a>';
					echo '<a class="vb_element_contextmenu vb_icn_contextmenu" title="'.esc_html__('Menu','visual-builder').'"></a>';
					echo '<a class="vb_element_remove vb_icn_remove" title="'.esc_html__('Delete','visual-builder').'"></a>';
					if(!empty($element_options_id['column']) || !empty($element_options_id['container'])){
 					echo '<a class="vb_element_toggle vb_icn_top" title="'.esc_html__('Toggle','visual-builder').'"></a>';
					}
				echo '</div>';	
			echo '</div>';
			
			echo '<div class="vb_element_scroll"  >';
			if(!empty($element_options_id['column'])){
	
				  echo '<ul class="vb_column_list ">'; 
					
						vb_builder_column_list($element_options_id['column'],$element);
				echo '</ul>'; 
				
			}
			if(!empty($element_options_id['container'])||!empty($element_options_id['element'])){	
				 
				 $sortable='vb_sortable_list';
				 
				if(!empty($element_options_id['element'])){
					$sortable='';
					 
				} 
				echo '<ul class="vb_element_list '.esc_attr($sortable).'">'; 
					
					if(!empty($element)){
						vb_builder_element_list($element);
					}
				echo '</ul>'; 
				if(!empty($sortable) ){		
					echo '<div class="vb_element_additives">'; 
					echo '<a class="vb_element_add vb_icn_add" title="'.esc_attr__('Add Element','visual-builder').'"></a>';
					echo '</div>'; 
				}
				 
			}
 			echo '</div>'; 
			
 		echo '</div>'; 
 		echo '</div>'; 

 	 
		
		
	echo '</li>';	
 
	 
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element Settings
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_builder_element_settings' ) ) {
add_action('wp_ajax_vb_builder_element_settings', 'vb_builder_element_settings');
function vb_builder_element_settings() {

	 if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post',$post_id) && !current_user_can('manage_options')){
 		 return;
	}  
	
	
	$id = !empty($_POST['id']) ? wp_unslash(filter_input( INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
   	$element_options = vb_element_options($id);
 	$settings = !empty($element_options['options'])?$element_options['options']:'';
	$data = vb_element_data($id);
 	echo '<form id="vb_options_'.esc_attr($id).'" class="vb_options vb_options_element vb_options_element_settings " data-id="'.esc_attr($id).'" >';
 	
		echo '<div class="vb_options_middle" >';
 			echo '<div class="vb_options_title" >';
			if(!empty($element_options['name'])){
				echo '<h3>'.esc_html($element_options['name']).'</h3>';
			}
			echo'<i class="vb_options_close vb_icn_close"></i>';
				vb_admin_builder_tabs($settings);
			echo '</div>';
			
			
			echo '<ul class="vb_options_scroll">';
			echo '<div class="vb_options_content">';
					vb_admin_builder_content($data, $settings);
			echo '</div>';
			echo '</ul>';
		
		      echo 	'<div class="vb_options_bottom">';
				echo '<a class="vb_btn vb_options_cancel">'.esc_html__('Cancel','visual-builder').'</a>';
				echo'<a class="vb_btn vb_options_save">'.esc_html__('Save All Changes','visual-builder').'</a>';
 			echo '</div>';
		echo '</div>';
			
	echo '</form>';
	if(!empty($_POST['key'])){
 	wp_die();
	}
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Element  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_builder_element_default' ) ) {
function vb_builder_element_default($id=false) {
 			
	$value_default = array();
	$element_options_id = vb_element_options($id);
 	$value_default = array();
		
 	if(!empty($element_options_id['options'])) :
	foreach ($element_options_id['options'] as $option ):
				
		if(!empty($option['default']) && !empty($option['id'])){
			$value_default[$option['id']] = $option['default'];
		}
					
	endforeach;
	endif;
	return vb_encode($value_default);
}
}
		
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Global Options Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_element_options' ) ) {
function vb_element_options($id=false,$post_type='') { 
 
 	global $global;
 	if(!empty(filter_input( INPUT_POST, 'post_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS ))){
		$post_type=sanitize_text_field(wp_unslash(filter_input( INPUT_POST, 'post_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS )));
	}
 
	
	if(!empty(get_post_type())){
		$post_type =get_post_type();	
	} 
 	$global=array();
	
	if (in_array($post_type, vb_page_builder_only_post_types())) {
  		if(has_filter('vb_element_options_'.$post_type)) {
			$global = apply_filters('vb_element_options_'.$post_type, $global);
  		}	
	 }	
	 
  	if(has_filter('vb_element_options')) {
		 $global = apply_filters('vb_element_options', $global);
  	}
	 
 
	if (in_array($post_type, vb_page_builder_only_post_types())) {
		 if(has_filter('vb_element_global_'.$post_type)) {
			$global = apply_filters('vb_element_global_'.$post_type, $global);
		}  
	}else{
		 if(has_filter('vb_element_global')) {
		 	$global = apply_filters('vb_element_global', $global);
		 }
	}
	 
		
	
	
	if(!empty($id)){
		return vb_empty($global,$id);
	}else{
		return $global;
	}
}
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Global Options Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_element_data' ) ) {
	
function vb_element_data($id) { 
 	global $global_data;
   
  	if(has_filter('vb_element_data')) {
		 $global_data = apply_filters('vb_element_data', $global_data);
  	}
	  
	if(!empty($id)){
		return vb_empty($global_data,$id);
	}else{
		return $global_data;
	}
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Global Options Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 
if( ! function_exists( 'vb_element_save' ) ) {
add_action('wp_ajax_vb_element_save', 'vb_element_save');	
function vb_element_save() { 
 
	 if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post',$post_id) && !current_user_can('manage_options')){
 		 return;
	}  
	

	$id = !empty($_POST['id']) ? wp_unslash(filter_input( INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
  	$data =!empty($_POST['data']) ? stripslashes(vb_validate_decode_code(filter_input(INPUT_POST, 'data', FILTER_UNSAFE_RAW))):'';
  	$data = vb_decode($data,'dt');	
 	$element =!empty($_POST['element'])?stripslashes(vb_validate_decode_code(filter_input(INPUT_POST, 'element', FILTER_UNSAFE_RAW))):'';
 	$args=array(
		'id'		=>$id,
		'post_id'	=>$post_id,
		'data'		=>$data,
		'element'	=>$element,
	);
	
  
	if (!empty($post_id) ) {
		update_post_meta($post_id, 'visualbuilder', true);
	} 
	
	if (!empty($post_id)&& !empty($element) ) {
		update_post_meta($post_id, 'vb_builder', $element);
	}else{
		delete_post_meta($post_id, 'vb_builder');
	}
	delete_post_meta($post_id, '_elementor_edit_mode');
	delete_post_meta($post_id, '_wpb_vc_js_status');
 
   	if(has_filter('vb_element_save_'.$id)) {
		  apply_filters('vb_element_save_'.$id, $args);
  	} 
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Module Template  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_module_template' ) ) {
 function vb_module_template() { 
  	$module=array();
	$element_options = vb_element_options();
	foreach($element_options as $id => $key){
    if(has_filter('vb_library_'.$id)) {
 		$module[$id] = vb_library_array($id);
	}
	}
	
	return $module;
}
}
 