<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Default
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_admin_reset' ) ) {
function vb_admin_reset($panel='',$id=''){
	$default= array(
		 //Logo------------------------------------------------------------------------------------------------------
 		"vb_admin_general"						=>	array(
														'post_types' => array(
																				'post'	=>	'enable',
																				'page'	=>	'enable',
																				'product'	=>	'enable',
																			),
														'story_post_type' => 'enable',
							
													),
	 
  	);
	

 		
 
if(function_exists( 'nc_slug' )) {
	$core=array();
	if(has_filter('vb_admin_reset_core')){
		$core=apply_filters('vb_admin_reset_core',$core);
	} 
	if(!empty($core) && is_array($core)){
 		$default = array_replace_recursive($default, $core);
	}
	}	
	
	$theme=array();  	
	if(has_filter('vb_admin_reset')){
		$theme=apply_filters('vb_admin_reset',$theme);
	} 
	if(is_array($theme)){
		$default = array_replace_recursive($default, $theme);
	}
	
	
	
	if(empty($id)){
		return isset($default[$panel])?$default[$panel]:'';
	}else{
 		return isset($default[$panel][$id])?$default[$panel][$id]:'';
 	}
} 
} 