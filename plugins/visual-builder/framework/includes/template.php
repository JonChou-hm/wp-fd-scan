<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Mytemplate
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_mytemplate' ) ) {
add_action('wp_ajax_vb_mytemplate', 'vb_mytemplate');
function vb_mytemplate(){
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
   	 if (!current_user_can('edit_post',$post_id) && !current_user_can('manage_options')){
 		 return;
	}
	 
  
	$template_id =!empty($_POST['template_id']) ? wp_unslash(filter_input( INPUT_POST, 'template_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'page';
	$template_name =!empty($_POST['template_name']) ? wp_unslash(filter_input( INPUT_POST, 'template_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
	 
	echo '<div class="vb_mytemplate_content">';
		vb_mytemplate_add($template_name);
		vb_mytemplate_list($template_id,true);
	echo '</div>';
		
		
 	die('');
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Mytemplate Add
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_mytemplate_add' ) ) {
function vb_mytemplate_add($template_name=''){
	
 	echo '<div class="vb_mytemplate_add">';
		echo '<div class="vb_mytemplate_massage">'.esc_html__('Save Your template to','visual-builder').esc_html($template_name).' '.esc_html__('Library','visual-builder').'</div>';
 		echo '<div class="vb_control_item">';
			echo '<input id="vb_mytemplate_name" type="text" class="vb_form_text" placeholder="'.esc_html__('Enter template Name','visual-builder').'" name="vb_mytemplate_name"  value=""  >';
			echo '<a class="vb_mytemplate_save">'.esc_html__('Save','visual-builder').'</a>';
		echo '</div>';
	echo '</div>';
 }
}  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Mytemplate List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_mytemplate_list' ) ) {
add_action('wp_ajax_vb_mytemplate_list', 'vb_mytemplate_list');
function vb_mytemplate_list($template_id='',$ajax=false){
	if(empty($ajax)){

   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post', $post_id) && !current_user_can('manage_options')){
 		 return;
	}   	
	}
	$old_data =	get_option( 'vb_template_'.$template_id);
 	
 
	echo '<div class="vb_mytemplate_list" >';
  	
		if (!empty($old_data)) :
		foreach($old_data as $id => $value ):
			echo '<li class="vb_mytemplate_item" >';
				echo '<div class="vb_mytemplate_name">'.esc_attr($value['name']).'</div>';
				echo '<a class="vb_mytemplate_delete" data-id="'.esc_attr($id).'">'.esc_html__('Delete','visual-builder').'</a>';
				echo '<a class="vb_mytemplate_import vb_template_import" data-id="'.esc_attr($id).'" builder-type="mytemplate">'.esc_html__('Import','visual-builder').'</a>';
 			echo '</li>';
		
		endforeach;
		endif;		
			    
	echo '</div>';
		
	if(empty($ajax)){
		die('');
	}
 }  
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Mytemplate Save
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_mytemplate_save' ) ) {
add_action('wp_ajax_vb_mytemplate_save', 'vb_mytemplate_save');
function vb_mytemplate_save() {
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post', $post_id) && !current_user_can('manage_options')){
 		 return;
	}
 	
	$template_id =!empty($_POST['template_id']) ? wp_unslash(filter_input( INPUT_POST, 'template_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
  	$old_data =	get_option( 'vb_template_'.$template_id );
	if( !is_array($old_data)){
		$old_data=array();
	}

	$id =!empty($_POST['id']) ? wp_unslash(filter_input( INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
	$old_data[$id]['name'] =!empty($_POST['name']) ? wp_unslash(filter_input( INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
	$old_data[$id]['element'] =!empty($_POST['element']) ?stripslashes(vb_validate_decode_code(filter_input(INPUT_POST, 'element', FILTER_UNSAFE_RAW))):'';
  	   	 
	update_option( 'vb_template_'.$template_id, $old_data );
	die(0);
    
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Template Import
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_template_import' ) ) {
add_action('wp_ajax_vb_template_import', 'vb_template_import');
function vb_template_import() {
	 if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post',$post_id) && !current_user_can('manage_options')){
 		 return;
	}   
	$builder_type =!empty($_POST['builder_type']) ? wp_unslash(filter_input( INPUT_POST, 'builder_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
	$template_id =!empty($_POST['template_id']) ? wp_unslash(filter_input( INPUT_POST, 'template_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
	$id =!empty($_POST['id']) ? wp_unslash(filter_input( INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
 
  	if($builder_type=='visualbuilder' ){
		$library =vb_library_array($template_id);
 		$element =  !empty($template[$id]['element'])?stripslashes(vb_validate_decode_code($template[$id]['element'])):'';
		
 	}else if($builder_type=='mytemplate' ){
 		$template =	get_option( 'vb_template_'.$template_id);
 		$element =  !empty($template[$id]['element'])?stripslashes(vb_validate_decode_code($template[$id]['element'])):'';
		 
	} 
	echo wp_kses($element,vb_kses());

	die(''); 
}
} 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Template Detete
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if( ! function_exists( 'vb_mytemplate_delete' ) ) {
add_action('wp_ajax_vb_mytemplate_delete', 'vb_mytemplate_delete');
function vb_mytemplate_delete() {
	   if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post', $post_id) && !current_user_can('manage_options')){
 		 return;
	}   
	$template_id='';
 
	$template_id =!empty($_POST['template_id']) ? wp_unslash(filter_input( INPUT_POST, 'template_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
	$id =!empty($_POST['id']) ? wp_unslash(filter_input( INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
	$old_data =	get_option( 'vb_template_'.$template_id);
	if(!empty($old_data[sanitize_key($id)])){
	unset($old_data[sanitize_key($id)]);
	}
 	update_option( 'vb_template_'.$template_id, $old_data );
	die(0);
	
}  
}
 
 