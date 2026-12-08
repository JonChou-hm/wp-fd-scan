<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Single Post Builder Config
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_single_blog_builder_config' ) ) {
 function vb_single_blog_builder_config(){
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
	$post_type= get_post_type($post_id);
   	$main_footer_slug = vb_option('vb_admin_blog','single_blog');
   	$main_footer_id= vb_post_id_by_slug($main_footer_slug, 'vb_single_blog');
 	$visualbuilder = !empty($main_footer_id)?get_post_meta($main_footer_id, 'visualbuilder',false):'';
 	$elementor = !empty($main_footer_id)?get_post_meta($main_footer_id, '_elementor_edit_mode',false):'';
 
 
   	if( vb_is_preview() && $post_type=='vb_single_blog'  ){
		
    		  vb_page_preview($post_id,'vb-single-blog-wrapper');
 
	} else if( (!empty($visualbuilder[0]) || vb_isset($elementor,'0')=='builder')  && $post_type!=='vb_single_blog' ){
 		
 
	  vb_page_config($main_footer_id,'vb-single-blog-wrapper');
		
 	 
 	}else if(!empty($post_id) && $post_type=='vb_single_blog') {
 		vb_page_single_config('vb-single-blog-wrapper');
 	 
	}
   
}
} 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Single Blog
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_is_single_blog' ) ) {

 function vb_is_single_blog(){
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
	$post_type= get_post_type($post_id);
		 
	 if(is_single($post_id) && $post_type==='post'){
		 return true; 
	 }else{
		 return false; 
	 }
	 
	 
 }
 }
  
 