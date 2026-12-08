<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Header Settings Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_header_settings' ) ) {
add_filter('vb_element_global_vb_header', 'vb_header_settings');
function vb_header_settings($global) { 
 	$global['header_settings'] = 
	[
		'name'					=> 	esc_html__('Header Settings','visual-builder'),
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
	$option['header_default']=
	[
		"name"					=> __('Header on Site Default','visual-builder'),
   		"type"					=> "checkbox",
     ];
	 			
    
	$global['header_settings']['options']=$option;
     return $global;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Header Settings Data
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_header_settings_data' ) ) {
add_filter('vb_element_data', 'vb_header_settings_data');
function vb_header_settings_data($global_data) { 
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
  	$post_id=!empty($_POST['post_id'])?absint($_POST['post_id']):'';
	 if (!current_user_can('edit_post', $post_id)) return;
   
	$header_default = vb_option('vb_admin_header','header');
  	$header_default_id = vb_post_id_by_slug($header_default,'vb_header');
	
 	$global_data['header_settings'] = 
	[
		'post_title'					=> 	get_the_title($post_id),
		'post_status'					=> 	get_post_status($post_id),
		'header_default'					=>$post_id==$header_default_id?1:0,
	];  			
    
     return $global_data;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Header Settings Save
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_save_header_settings_save' ) ) {
add_filter('vb_element_save_header_settings', 'vb_save_header_settings_save');
function  vb_save_header_settings_save( $args=array() ) {
	$post_id =vb_empty($args,'post_id');
	$data=vb_empty($args,'data');
	$post_title =vb_empty($data,'post_title');
	$post_status =vb_empty($data,'post_status');
	$header_default =vb_empty($data,'header_default');
	$main_header= vb_option('vb_admin_header','header');
	$header_slug = vb_post_slug_by_id($post_id,'vb_header');
	$element =vb_empty($data,'element');
 
    $post_data = array(
        'ID'            => $post_id,
         'post_status'   => $post_status,
		'post_title' 	=>	wp_strip_all_tags($post_title),	
        			 
	);	 
	$post_update= wp_update_post($post_data); 
	
	
 	if(!empty($header_default)){
  		if (!empty($header_slug)) {
			vb_update_option('vb_admin_header','header', $header_slug);
		} 
	}else{
  		if($header_slug===$main_header){
			 vb_update_option('vb_admin_header','header','');
		}

	}
	
   	  
	
}
}