<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	Hide Admin Bar
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
if( ! function_exists( 'vb_hide_admin_bar' ) ) {
add_action('init', 'vb_hide_admin_bar'); 
function vb_hide_admin_bar(){
 	if( sanitize_text_field(!empty($_GET['vb_preview'])) && !vb_developer()){
  		add_filter('show_admin_bar', '__return_false');
	} 
}
}

/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	Is Preview
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
if( ! function_exists( 'vb_is_preview' ) ) {
function vb_is_preview(){
 
	wp_reset_postdata();
	if(!empty($_POST['post_id'])){
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	}
	global $post;
  	$preview = !empty($_GET['vb_preview']) ?wp_unslash(filter_input( INPUT_GET, 'vb_preview', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
   	$ajax_preview = !empty($_POST['preview']) ? wp_unslash(filter_input( INPUT_POST, 'preview', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):$preview;
    $post_id=  get_the_ID();  
   	$ajax_post_id = sanitize_text_field(!empty($_POST['post_id'])) ?absint($_POST['post_id']): $post_id;

  	if( !empty($ajax_preview)){
		
		 $current_user_id = get_current_user_id();
		 if (!$current_user_id) {
			return false;
		}
		 $post = get_post($ajax_post_id);
		 if (!$post) {
			return false;
		}
		if (current_user_can('edit_post', $ajax_post_id)) {
			return true;
		}
	}else{
        return false;
	}
 }
 }
/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	Preview
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
 if( ! function_exists( 'vb_preview' ) ) {
add_action('wp_ajax_vb_preview', 'vb_preview');
function vb_preview($post_id='',$post_type=''){
 
	
 	if(!empty($_POST['element'])){
		
		if ( ! isset( $_POST['_wpnonce'] ) ||
		! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
		return;

		$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))):get_the_ID();
		if (!current_user_can('edit_post', $post_id)) return;
     	
		$post_type = !empty($_POST['post_type'])?wp_unslash(filter_input( INPUT_POST, 'post_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'page';
  	}  
	
	if($post_type=='vb_header'){
	vb_header_preview($post_id);
	}else{
	  vb_page_preview($post_id);
 	}
 }  
 }
/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	 Preview Config List
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
 
 if( ! function_exists( 'vb_preview_config_list_ajax' ) ) {
add_action('wp_ajax_vb_preview_config_list_ajax', 'vb_preview_config_list_ajax'); 
function vb_preview_config_list_ajax(){
	
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))):get_the_ID();
	 if (!current_user_can('edit_post', $post_id)) return;
	 
 
	$element =!empty($_POST['element'])?stripslashes(vb_validate_decode_code(filter_input(INPUT_POST, 'element', FILTER_UNSAFE_RAW))):'';
	$responsive =!empty($_POST['responsive'])?stripslashes(wp_unslash(filter_input(INPUT_POST, 'responsive', FILTER_UNSAFE_RAW))):'';
 	$element = vb_decode($element,'el');	
 	 
	$args= array(
		 'element'=>$element,
		 'inline'=>true,
		 'wrapper'=> 'body #vb-wrapper-'.$post_id.'.vb_wrapper_preview',
		 'custom_class'=> 'vb_element_preview',
		 'container_class'=> 'vb_container_preview',
		 'column_class'=> 'vb_column_preview',
		 'preview'=> true,
		 'preview_editor'=> true,
		 'post_id'=> $post_id,
		 'responsive'=> $responsive,
	);
 	
	if($type==='global'){
		 vb_global_config_list($args);
	}else{
		  vb_config_list($args);
	}
 	 
	die('');
 
	

}
} 

