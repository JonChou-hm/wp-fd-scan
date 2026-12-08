<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Register Post Type
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_register_post_type' ) ) {
function vb_register_post_type($array=array(),$new_labels=array(),$new_args=array()) {
	$id = !empty($array['id'])?$array['id']:'';
	$name = !empty($array['name'])?$array['name']:'';
	$plural = !empty($array['plural'])?$array['plural']:$name;
	$content = !empty($array['content'])?'content':'';
	
 
	$labels = array(
		'name' 					=> $plural,
		'singular_name'			=> $name,
		'add_new'				=> __('Add New','visual-builder'),
		'add_new_item'			=>__('Add New','visual-builder').' '.$name,
		'edit_item'				=> __('Edit','visual-builder').' '.$name,
		'new_item'				=> __('New','visual-builder').' '.$name,
		'view_item'				=> __('View','visual-builder').' '.$plural,
 		'all_items'				=>__('All','visual-builder').' '.$plural,
 		'search_items'			=> __('Search','visual-builder').' '.$name,
		'not_found'				=> $name.' '.__('Not Found','visual-builder'),
		'not_found_in_trash'	=> $name.' '.__('was found in the trash','visual-builder'),
		'parent_item_colon'		=> '',
		'menu_name'				=> $plural
	);
	if(is_array($new_labels) && !empty($new_labels)){
 		$labels = array_replace($labels, $new_labels);
	}
	$args = array(
		'labels'				=> $labels,
		'public'              => true,
		'show_ui'             => true,
		'show_in_menu'        => false,
		'show_in_nav_menus'   => false,
		'exclude_from_search' => true,
		'capability_type'     => 'post',
		'hierarchical'        => false,
		'menu_position'			=> null,
		'supports' => array( 'title',$content )
	); 
	if(is_array($new_args) && !empty($new_args)){
 		$args = array_replace($args, $new_args);
	}
	
	 
	register_post_type( $id , $args );
 }
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Header Builder 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
include_once VISUALBUILDER_PATH . 'framework/post-type/vb_header.php';
include_once VISUALBUILDER_PATH . 'framework/post-type/vb_footer.php';
// include_once VISUALBUILDER_PATH . 'framework/post-type/vb_blog.php';
//include_once VISUALBUILDER_PATH . 'framework/post-type/vb_product.php';
 
 include_once VISUALBUILDER_PATH . 'framework/post-type/vb_story.php';
