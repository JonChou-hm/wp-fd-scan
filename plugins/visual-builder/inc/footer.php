<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 footer Builder Config
																 
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_footer_builder_config' ) ) {
 function vb_footer_builder_config(){
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
	$post_type= get_post_type($post_id);
	
   	$default_footer_slug = vb_option('vb_admin_footer','footer');
   	$default_footer_id= vb_post_id_by_slug($default_footer_slug, 'vb_footer');
 	$visualbuilder = !empty($default_footer_id)?get_post_meta($default_footer_id, 'visualbuilder',false):'';
 	$elementor = !empty($default_footer_id)?get_post_meta($default_footer_id, '_elementor_edit_mode',false):'';
 
 
   	if( vb_is_preview() && $post_type=='vb_footer'){
		
		vb_page_preview($post_id,'vb-footer-wrapper');
 
	} else if( (!empty($visualbuilder[0]) || vb_isset($elementor,'0')=='builder')  && $post_type!=='vb_footer' ){
 		
 	  vb_page_config($default_footer_id,'vb-footer-wrapper');
		
 	 
 	}else if(!empty($post_id) && $post_type=='vb_footer') {
 		vb_page_single_config('vb-footer-wrapper');
 	 
	}
   
}
} 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Footer Builder Config
																 
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_has_footer_builder' ) ) {
 function vb_has_footer_builder(){
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
	$post_type= get_post_type($post_id);
	
   	$main_footer_slug = vb_option('vb_admin_footer','footer');
   	$main_footer_id= vb_post_id_by_slug($main_footer_slug, 'vb_footer');
 	$visualbuilder = !empty($main_footer_id)?get_post_meta($main_footer_id, 'visualbuilder',false):'';
 	$elementor = !empty($main_footer_id)?get_post_meta($main_footer_id, '_elementor_edit_mode',false):'';
 
 
   	if( vb_is_preview() && $post_type=='vb_footer'){
	 	return true;
 
	} else if( (!empty($visualbuilder[0]) || vb_isset($elementor,'0')=='builder')  && $post_type!=='vb_footer' ){
	 	return true;
  	 
 	}else if(!empty($post_id) && $post_type=='vb_footer') {
	 	return true;
 	 
	}else{
		return false;
	
	}
   
}
} 
 
 