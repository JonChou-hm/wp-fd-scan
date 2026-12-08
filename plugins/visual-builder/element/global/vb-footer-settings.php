<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	footer Settings Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_footer_settings' ) ) {
add_filter('vb_element_global_vb_footer', 'vb_footer_settings',1);
function vb_footer_settings($global) { 
 	$global['footer_settings'] = 
	[
		'name'					=> 	esc_html__('Footer Settings','visual-builder'),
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
	$option['footer_default']=
	[
		"name"					=> __('Footer on Site Default','visual-builder'),
   		"type"					=> "checkbox",
     ];
	 			
    
	$global['footer_settings']['options']=$option;
     return $global;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	footer Settings Data
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_footer_settings_data' ) ) {
add_filter('vb_element_data', 'vb_footer_settings_data');
function vb_footer_settings_data($global_data) { 
	global $post;
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
  	$post_id=!empty($_POST['post_id'])?absint($_POST['post_id']):'';
	 if (!current_user_can('edit_post', $post_id)) return;
   
	$footer_default = vb_option('vb_admin_footer','footer');
  	$footer_default_id = vb_post_id_by_slug($footer_default,'vb_footer');
	
 	$global_data['footer_settings'] = 
	[
		'post_title'					=> 	get_the_title($post_id),
		'post_status'					=> 	get_post_status($post_id),
		'footer_default'					=>$post_id==$footer_default_id?1:0,
	];  			
    
     return $global_data;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	footer Settings Save
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_save_footer_settings_save' ) ) {
add_filter('vb_element_save_footer_settings', 'vb_save_footer_settings_save');
function  vb_save_footer_settings_save( $args=array() ) {
	
	
	$post_id =vb_empty($args,'post_id');
	$data=vb_empty($args,'data');
	$post_title =vb_empty($data,'post_title');
	$post_status =vb_empty($data,'post_status');
	$footer_default =vb_empty($data,'footer_default');
	$main_footer= vb_option('vb_admin_footer','footer');
	$footer_slug = vb_post_slug_by_id($post_id,'vb_footer');
	$element =vb_empty($data,'element');
 
    $post_data = array(
        'ID'            => $post_id,
         'post_status'   => $post_status,
		'post_title' 	=>	wp_strip_all_tags($post_title),	
        			 
	);	 
	$post_update= wp_update_post($post_data); 
	
	
 	if(!empty($footer_default)){
  		if (!empty($footer_slug)) {
			vb_update_option('vb_admin_footer','footer', $footer_slug);
		} 
	}else{
  		if($footer_slug===$main_footer){
			 vb_update_option('vb_admin_footer','footer','');
		}

	}
	
   	  
	
}
}