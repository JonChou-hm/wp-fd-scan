<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
include_once VISUALBUILDER_PATH . 'options/array.php';
include_once VISUALBUILDER_PATH . 'options/background.php';
include_once VISUALBUILDER_PATH . 'options/items.php';
include_once VISUALBUILDER_PATH . 'options/typography.php';
include_once VISUALBUILDER_PATH . 'options/element_space.php';
include_once VISUALBUILDER_PATH . 'options/element_background.php';
include_once VISUALBUILDER_PATH . 'options/element_overlay.php';
include_once VISUALBUILDER_PATH . 'options/element_border.php';
include_once VISUALBUILDER_PATH . 'options/element_responsive.php';
include_once VISUALBUILDER_PATH . 'options/element_motioneffects.php';
include_once VISUALBUILDER_PATH . 'options/element_attributes.php';
 include_once VISUALBUILDER_PATH . 'options/element.php';
include_once VISUALBUILDER_PATH . 'options/prefix_style.php';
include_once VISUALBUILDER_PATH . 'options/text_style.php';
include_once VISUALBUILDER_PATH . 'options/image_style.php';
include_once VISUALBUILDER_PATH . 'options/icon_style.php';
include_once VISUALBUILDER_PATH . 'options/button_style.php';
include_once VISUALBUILDER_PATH . 'options/box_style.php';
include_once VISUALBUILDER_PATH . 'options/module.php';
include_once VISUALBUILDER_PATH . 'options/thumbnail_style.php';
include_once VISUALBUILDER_PATH . 'options/global_style.php';
include_once VISUALBUILDER_PATH . 'options/menu_style.php';

include_once VISUALBUILDER_PATH . 'options/menu_box_style.php';
include_once VISUALBUILDER_PATH . 'options/menu_text_style.php';
include_once VISUALBUILDER_PATH . 'options/search_style.php';
include_once VISUALBUILDER_PATH . 'options/slider.php';
include_once VISUALBUILDER_PATH . 'options/arrows.php';
include_once VISUALBUILDER_PATH . 'options/pager.php';
include_once VISUALBUILDER_PATH . 'options/social_icons.php';
include_once VISUALBUILDER_PATH . 'options/share_buttons_style.php';
 include_once VISUALBUILDER_PATH . 'options/tbox.php';
include_once VISUALBUILDER_PATH . 'options/tbox_style.php';
include_once VISUALBUILDER_PATH . 'options/query.php';
include_once VISUALBUILDER_PATH . 'options/blog_meta.php';
include_once VISUALBUILDER_PATH . 'options/details_style.php';
include_once VISUALBUILDER_PATH . 'options/meta_style.php';
include_once VISUALBUILDER_PATH . 'options/pagination.php';
include_once VISUALBUILDER_PATH . 'options/avatar_style.php';
include_once VISUALBUILDER_PATH . 'options/comment_style.php';
include_once VISUALBUILDER_PATH . 'options/form_style.php';
include_once VISUALBUILDER_PATH . 'options/product_layout.php';
include_once VISUALBUILDER_PATH . 'options/price_style.php';
include_once VISUALBUILDER_PATH . 'options/countdown_style.php';
include_once VISUALBUILDER_PATH . 'options/rating_style.php';
include_once VISUALBUILDER_PATH . 'options/product_meta.php';
 include_once VISUALBUILDER_PATH . 'options/product_button_style.php';
include_once VISUALBUILDER_PATH . 'options/product_progress_style.php';
include_once VISUALBUILDER_PATH . 'options/product_badge_style.php';
include_once VISUALBUILDER_PATH . 'options/stock_style.php';
include_once VISUALBUILDER_PATH . 'options/table_style.php';
include_once VISUALBUILDER_PATH . 'options/taxonomy.php';
include_once VISUALBUILDER_PATH . 'options/featured_image.php';

include_once VISUALBUILDER_PATH . 'options/recommended-icon.php';
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Responsive Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_repsonsive_array' ) ) {
function vb_repsonsive_array($return='') {
	 if($return=='elementor'){
		 	return array(
	 	'' =>'desktop',
	 
	);
	  
	 }
	return array(
	 	'' =>'desktop',
		 '_tablet' =>'tablet',
		 '_mobile' =>'mobile'
	);
	  
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Hover Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_hover_array' ) ) {
function vb_hover_array() {
	 
	return array(
		'' =>'normal',
		'hover_' =>'hover',
	);
	  
}
}/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Hover Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_hover_notread_array' ) ) {
function vb_hover_notread_array() {
	 
	return array(
		'' =>'normal',
		'hover_' =>'hover',
		'notread_' =>'notread',
	);
	  
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Active Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_active_array' ) ) {
function vb_active_array() {
	 
	 return array(
		 '' =>'normal',
		 'active_' =>'active',
 	 );
	  
}
}