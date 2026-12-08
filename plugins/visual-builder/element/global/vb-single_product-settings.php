<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	single_product Settings Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_settings' ) ) {
add_filter('vb_element_global_vb_single_product', 'vb_single_product_settings');
function vb_single_product_settings($global) { 
 	$global['single_product_settings'] = 
	[
		'name'					=> 	esc_html__('Single Product Settings','visual-builder'),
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
	$option['single_product_default']=
	[
		"name"					=> __('Single Product Template on Site Default','visual-builder'),
   		"type"					=> "checkbox",
     ];
	 			
    
	$global['single_product_settings']['options']=$option;
     return $global;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	single_product Settings Data
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_settings_data' ) ) {
add_filter('vb_element_data', 'vb_single_product_settings_data');
function vb_single_product_settings_data($global_data) { 
	global $post;
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
  	$post_id=!empty($_POST['post_id'])?absint($_POST['post_id']):'';
	 if (!current_user_can('edit_post', $post_id)) return;
   
	$single_product_default = vb_option('vb_admin_product','single_product');
  	$single_product_default_id = vb_post_id_by_slug($single_product_default,'vb_single_product');
	
 	$global_data['single_product_settings'] = 
	[
		'post_title'					=> 	get_the_title($post_id),
		'post_status'					=> 	get_post_status($post_id),
		'single_product_default'			=>$post_id==$single_product_default_id?1:0,
	];  			
    
     return $global_data;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	single_product Settings Save
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_save_single_product_settings_save' ) ) {
add_filter('vb_element_save_single_product_settings', 'vb_save_single_product_settings_save');
function  vb_save_single_product_settings_save( $args=array() ) {
	$post_id =vb_empty($args,'post_id');
	$data=vb_empty($args,'data');
	$post_title =vb_empty($data,'post_title');
	$post_status =vb_empty($data,'post_status');
	$single_product_default =vb_empty($data,'single_product_default');
	$main_single_product= vb_option('vb_admin_single_product','single_product');
	$single_product_slug = vb_post_slug_by_id($post_id,'vb_single_product');
	$element =vb_empty($data,'element');
 
    $post_data = array(
        'ID'            => $post_id,
         'post_status'   => $post_status,
		'post_title' 	=>	wp_strip_all_tags($post_title),	
        			 
	);	 
	$post_update= wp_update_post($post_data); 
	
	
 	if(!empty($single_product_default)){
  		if (!empty($single_product_slug)) {
			vb_update_option('vb_admin_product','single_product', $single_product_slug);
		} 
	}else{
  		if($single_product_slug===$main_single_product){
			 vb_update_option('vb_admin_product','single_product','');
		}

	}
	
   	  
	
}
}