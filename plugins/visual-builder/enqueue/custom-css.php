<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Custom Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_custom_css' ) ) {
function vb_custom_css() {
	
	wp_reset_postdata();
 	global $post;
	
	/*
	$css='';
	$theme_css=vb_theme_css();
	
	if(!empty($theme_css)){	
 		wp_add_inline_style( 'vb_theme_style', $theme_css);
 	}
        */
	
//	$var = rand(0,999999);
 //	$upload_dir = wp_upload_dir();
//	$post_css = $upload_dir['baseurl'].'/visualbuilder/visualbuilder-'.$post_id.'.css';
// 	$destination = $upload_dir['basedir'] . '/visualbuilder/visualbuilder-'.$post_id.'.css';	
 	//$css.=vb_css_list($post->ID);
	//if (file_exists($destination)) {
 	//wp_enqueue_style( 'visual_builder_'.$post_id ,$post_css,'',$var);
	//}else{
 
	//Header Builder
	$post_id= !empty($post->ID)?$post->ID:'';
 	$post_type= get_post_type($post_id);

  	$default_header_slug = vb_option('vb_admin_header','header');
	
	
 	$developer_theme_data =  get_post_meta($post_id,'developer_theme_options',true);
	$developer_theme = ! empty( $developer_theme_data ) ? vb_decode( $developer_theme_data, 'dt' ) : array();
 	if(!empty($developer_theme['header'])){
 		$default_header_slug= $developer_theme['header'];
  	} 
	
 	//$header_data = vb_decode($default_header_slug,'dt');
  	$header_post= get_page_by_path($default_header_slug, OBJECT, 'vb_header');
	$header_post_id= !empty($header_post->ID)?$header_post->ID:''; 
	if(!empty($header_post_id) && $post_type !=='vb_header' ){
		 wp_add_inline_style( 'vb_element', vb_css($header_post_id)); 
	}
	
	
	$footer_data = vb_decode(get_option('visualbuilder_vb_admin_footer'),'dt');
  	$footer_post= get_page_by_path(vb_empty($footer_data,'footer'), OBJECT, 'vb_footer');
	$footer_post_id= !empty($footer_post->ID)?$footer_post->ID:''; 
	if(!empty($footer_post_id) && $post_type !=='vb_footer' ){
		 wp_add_inline_style( 'vb_element', vb_css($footer_post_id)); 
	}
	
 	 
	$single_blog_data = vb_decode(get_option('visualbuilder_vb_admin_blog'),'dt');
  	$single_blog_post= get_page_by_path(vb_empty($single_blog_data,'single_blog'), OBJECT, 'vb_single_blog');
	$single_blog_post_id= !empty($single_blog_post->ID)?$single_blog_post->ID:''; 
	if(!empty($single_blog_post_id) && $post_type !=='vb_single_blog' ){
		 wp_add_inline_style( 'vb_element', vb_css($single_blog_post_id)); 
	}
 	
 	 
	$single_product_data = vb_decode(get_option('visualbuilder_vb_admin_product'),'dt');
  	$single_product_post= get_page_by_path(vb_empty($single_product_data,'single_product'), OBJECT, 'vb_single_product');
	$single_product_post_id= !empty($single_product_post->ID)?$single_product_post->ID:''; 
	if(!empty($single_product_post_id) && $post_type !=='vb_single_product' ){
		 wp_add_inline_style( 'vb_element', vb_css($single_product_post_id)); 
	}
	
	if(!empty($post_id) && !vb_is_preview()){	
  	 		wp_add_inline_style( 'vb_element', vb_css($post_id));
 	}
	
         
}
}
  
  
 
   
 
	
 