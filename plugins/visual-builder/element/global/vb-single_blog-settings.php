<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	single_blog Settings Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_settings' ) ) {
add_filter('vb_element_global_vb_single_blog', 'vb_single_blog_settings');
function vb_single_blog_settings($global) { 
 	$global['single_blog_settings'] = 
	[
		'name'					=> 	esc_html__('Single Blog Settings','visual-builder'),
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
	$option['single_blog_default']=
	[
		"name"					=> __('Single Blog Template on Site Default','visual-builder'),
   		"type"					=> "checkbox",
     ];
	 			
    
	$global['single_blog_settings']['options']=$option;
     return $global;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	single_blog Settings Data
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_settings_data' ) ) {
add_filter('vb_element_data', 'vb_single_blog_settings_data');
function vb_single_blog_settings_data($global_data) { 
	global $post;
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
  	$post_id=!empty($_POST['post_id'])?absint($_POST['post_id']):'';
	 if (!current_user_can('edit_post', $post_id)) return;
   
	$single_blog_default = vb_option('vb_admin_blog','single_blog');
  	$single_blog_default_id = vb_post_id_by_slug($single_blog_default,'vb_single_blog');
	
 	$global_data['single_blog_settings'] = 
	[
		'post_title'					=> 	get_the_title($post_id),
		'post_status'					=> 	get_post_status($post_id),
		'single_blog_default'			=>$post_id==$single_blog_default_id?1:0,
	];  			
    
     return $global_data;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	single_blog Settings Save
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_save_single_blog_settings_save' ) ) {
add_filter('vb_element_save_single_blog_settings', 'vb_save_single_blog_settings_save');
function  vb_save_single_blog_settings_save( $args=array() ) {
	$post_id =vb_empty($args,'post_id');
	$data=vb_empty($args,'data');
	$post_title =vb_empty($data,'post_title');
	$post_status =vb_empty($data,'post_status');
	$single_blog_default =vb_empty($data,'single_blog_default');
	$main_single_blog= vb_option('vb_admin_single_blog','single_blog');
	$single_blog_slug = vb_post_slug_by_id($post_id,'vb_single_blog');
	$element =vb_empty($data,'element');
 
    $post_data = array(
        'ID'            => $post_id,
         'post_status'   => $post_status,
		'post_title' 	=>	wp_strip_all_tags($post_title),	
        			 
	);	 
	$post_update= wp_update_post($post_data); 
	
	
 	if(!empty($single_blog_default)){
  		if (!empty($single_blog_slug)) {
			vb_update_option('vb_admin_blog','single_blog', $single_blog_slug);
		} 
	}else{
  		if($single_blog_slug===$main_single_blog){
			 vb_update_option('vb_admin_blog','single_blog','');
		}

	}
	
   	  
	
}
}