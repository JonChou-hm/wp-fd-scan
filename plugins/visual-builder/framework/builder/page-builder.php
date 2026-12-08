<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Header Builder Metabox
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_page_buider_metabox' ) ) {
add_action('add_meta_boxes', 'vb_page_builder_metabox');
function vb_page_builder_metabox($post_type) {
 
  	add_meta_box(
        'vb_page_builder',
         __('Visual Page Builder','visual-builder'),
        'vb_page_builder',
   	 	 vb_page_builder_post_types(),
		'normal',
        'high'
	);
    
}
}
if( ! function_exists( 'vb_meta_boxes_in_gutenberg' ) ) {
add_action('add_meta_boxes', 'vb_meta_boxes_in_gutenberg', 10, 99999);
function vb_meta_boxes_in_gutenberg($post_type, $post) {
    if (function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post($post)) {
        remove_meta_box('vb_page_builder', $post_type, 'normal');
    }
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Page Builder Post Types
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_page_builder_post_types' ) ) {
function vb_page_builder_post_types() {
	$post_type=vb_page_builder_only_post_types();
	$post_type_array = vb_option('vb_admin_general','post_types');
 	if(!empty($post_type_array)){
	foreach($post_type_array as $key => $value){
		if($value=='enable'){
		$post_type[]=$key;	
		}
	} 	
	}
 	return $post_type;
}
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														HB Panel Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_page_builder' ) ) {
function vb_page_builder() {
	wp_nonce_field( 'vb_page_builder_nonce', 'vb_page_builder_nonce' );
	
	global $post;
	$post_type='';
	if(!empty(get_post_type())){
		$post_type =get_post_type();	
	}
   	$builder = get_post_meta($post->ID, 'vb_builder', true);
	
	if($post_type==='vb_header'){    
   
     	 echo '<div id="vb_panel" class="vb_page_builder vb_header_builder vb_panel">';
	//	vb_header_builder($builder);
		echo '</div>';
	}else{
	
		 echo '<div id="vb_panel"  class="vb_page_builder vb_panel">';
		//vb_builder($builder);
		echo '</div>';
	}
	
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Page Builder Save
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_page_builder_save' ) ) {
add_action('save_post', 'vb_page_builder_save',999999); 
function vb_page_builder_save($post_id) {
	
 	if ( ! isset( $_POST['vb_page_builder_nonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['vb_page_builder_nonce'])), 'vb_page_builder_nonce' ) )
	return;
	 
    if (!current_user_can('edit_post', $post_id)) return;

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
	
 	$post_type=get_post_type($post_id);
  
	if(!empty($_POST['visualbuilder']) ) {
		
		$visualbuilder = wp_unslash(filter_input( INPUT_POST, 'visualbuilder', FILTER_SANITIZE_FULL_SPECIAL_CHARS ));
       	update_post_meta($post_id, 'visualbuilder', $visualbuilder);
       	delete_post_meta($post_id, '_elementor_edit_mode');
       	delete_post_meta($post_id, '_wpb_vc_js_status');
		 
    } else {
     	 delete_post_meta($post_id, 'visualbuilder');
    }
  
  	if(!empty($_POST['vb_builder'])) {
		
		
  		$element = vb_validate_decode_code(wp_unslash(filter_input(INPUT_POST, 'vb_builder', FILTER_UNSAFE_RAW)));
  
       	update_post_meta($post_id, 'vb_builder', $element);
    } else {
     	 delete_post_meta($post_id, 'vb_builder');
    }
 
 
 	
 	$post_type=get_post_type($post->ID);
 
}
}
if( ! function_exists( 'vb_elementor_page_builder_save' ) ) {

function vb_elementor_page_builder_save( $post_id, $editor_data ) {
 
	delete_post_meta($post_id, 'visualbuilder');


}
}
add_action( 'elementor/editor/after_save', 'vb_elementor_page_builder_save', 10, 2 );