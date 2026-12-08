<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Page Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_page_settings' ) ) {
add_filter('vb_element_global', 'vb_page_settings');
function vb_page_settings($global) { 
	
	$global['page_settings'] = 
	[
		'name'					=> 	esc_html__('Page Settings','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/settings.png',
 		'type'					=>  'settings',
     ]; 
	
  
	
	$option['post_title']=
	[
		"name"					=> __('Title','visual-builder'),
   		"type"					=> "text",
   		"input_width"					=> "100%",
    ];
	
	$option['post_status']=
	[
		"name"					=> __('Post Status','visual-builder'),
   		"type"					=> "select",
		"options" 				=>get_post_statuses(),
    ];
	 
	
 	$template=array('default'=>__('Default template','visual-builder'));
	foreach (get_page_templates(null, 'page') as $template_name => $template_file) {
	if(!empty($template_name) && $template_file){
		 $template[$template_file]=$template_name;
		}
	}	
	$option['page_template']=
	[
		"name"					=> __('Page Template','visual-builder'),
   		"type"					=> "select",
   		"options"				=> $template,
    ];
	
	$option['page_homepage']=
	[
		"name"					=> __('Page in Homepage Displays','visual-builder'),
   		"type"					=> "checkbox",
     ];
	 
    
	$global['page_settings']['options']=$option;
     return $global;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Page Settings Data
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_page_settings_data' ) ) {
add_filter('vb_element_data', 'vb_page_settings_data');
function vb_page_settings_data($global_data) { 
	global $post;

   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
  	$post_id=!empty($_POST['post_id'])?absint($_POST['post_id']):'';
	 if (!current_user_can('edit_post', $post_id)) return;
   
 	
	$page_on_front = get_option('page_on_front');
	$global_data['page_settings'] = 
	[
		'post_title'					=> 	get_the_title($post_id),
		'post_status'					=> 	get_post_status($post_id),
		'page_template'					=> 	get_page_template_slug($post_id),
		'page_homepage'					=> $post_id==$page_on_front?1:0,
	]; 
  
     return $global_data;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Page Settings Save
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_save_page_settings_save' ) ) {
add_filter('vb_element_save_page_settings', 'vb_save_page_settings_save');
function  vb_save_page_settings_save( $args=array() ) {
	$post_id =vb_empty($args,'post_id');
	$data=vb_empty($args,'data');
	$post_title =vb_empty($data,'post_title');
	$post_status =vb_empty($data,'post_status');
	$page_template =vb_empty($data,'page_template');
	$page_homepage =vb_empty($data,'page_homepage');
	$page_on_front = get_option('page_on_front');
	$element =vb_empty($data,'element');
 	
    $post_data = array(
		'ID'            => $post_id,
		'post_status'   => $post_status,
		'post_title' 	=>	wp_strip_all_tags($post_title),	
 	);	 
	$post_update= wp_update_post($post_data); 
  	if (!empty($post_id) && !empty($page_template)) {
		update_post_meta($post_id, '_wp_page_template', $page_template);
	} 
	
 
  	if (!empty($page_homepage)) {
		 
		update_option('show_on_front', 'page');
		update_option('page_on_front', $post_id);
	}else{
		if($page_on_front===$post_id){
		update_option('page_on_front', '');
		}
	}
}
}