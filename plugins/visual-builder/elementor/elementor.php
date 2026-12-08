<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
include_once VISUALBUILDER_PATH . 'elementor/elementor-control/elementor-control.php';

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Elementor Widgets
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elementor_widgets' ) ) {
function vb_elementor_widgets() { 
 
 	 require_once(VISUALBUILDER_PATH . '/elementor/general/elementor-multiple_image_box.php' );  
 	 require_once(VISUALBUILDER_PATH . '/elementor/general/elementor-multiple_icon_box.php' );  
	if( function_exists( 'wpcf7_init' ) ) {	 
	require_once(VISUALBUILDER_PATH . '/elementor/general/elementor-contact_form_7.php' ); 
	}
 
	require_once(VISUALBUILDER_PATH . '/elementor/general/elementor-social.php' ); 
 
	 require_once(VISUALBUILDER_PATH . '/elementor/blog/elementor-blog.php' ); 
	require_once(VISUALBUILDER_PATH . '/elementor/blog/elementor-blog_carousel.php' ); 

	if ( function_exists( "is_woocommerce" ) ) {
		require_once(VISUALBUILDER_PATH . '/elementor/woocommerce/elementor-product.php' ); 
		 
		require_once(VISUALBUILDER_PATH . '/elementor/woocommerce/elementor-product_carousel.php' ); 
		require_once(VISUALBUILDER_PATH . '/elementor/woocommerce/elementor-product_cat.php' ); 
		require_once(VISUALBUILDER_PATH . '/elementor/woocommerce/elementor-product_brand.php' ); 
	}
 	if(vb_option('vb_admin_general','story_post_type')==='enable'){
 	require_once(VISUALBUILDER_PATH . '/elementor/post-type/elementor-story_carousel.php' ); 
	} 
}
add_action( 'elementor/widgets/register', 'vb_elementor_widgets' );
}
 
add_action( 'elementor/editor/before_enqueue_scripts', function () {

	$array=array(
		'multiple_image_box'			=> 'multiple_image_box.png',
			'multiple_icon_box'					=> 'multiple_icon_box.png' ,
	
		'contact_form_7'				=> 'contact_form_7.png' ,
		'social'						=> 'social.png' ,
		'category_menu'					=> 'header/nav_category_menu.png' ,
  		'blog'							=> 'blog/blog.png' ,
		'blog_carousel'					=> 'blog/blog_carousel.png' ,
		'product'						=> 'woocommerce/product.png' ,
		'product_carousel'				=> 'woocommerce/product_carousel.png' ,
		'product_cat'					=> 'woocommerce/product_cat.png' ,
		'product_brand'					=> 'woocommerce/product_brand.png' ,
		'story_carousel'					=> 'post-type/story_carousel.png' ,
		
		
	
	); 
	foreach($array as $key=> $value){
  	vb_elementor_icon_image('vb_elementor_'.$key, VISUALBUILDER_DIR.'framework/assets/image/element/'.$value);
	}
	
});
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Elementor Widgets Categories
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elementor_widget_categories' ) ) {
function vb_elementor_widget_categories( $elements_manager ) {
	if(has_filter('vb_theme_slug')){
		$title=__('Theme','visual-builder');
	}else{
		$title=__('Visual Builder','visual-builder');	
	}
	$elements_manager->add_category(
		'visual-builder',
		[
			'title' =>__('Theme','visual-builder') ,
			'icon' => 'fa fa-plug',
		]
	);
 

}
add_action( 'elementor/elements/categories_registered', 'vb_elementor_widget_categories' );
}
 