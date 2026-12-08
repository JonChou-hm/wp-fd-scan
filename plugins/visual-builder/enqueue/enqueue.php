<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Style Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 


if( ! function_exists( 'vb_style_array' ) ) {
function vb_style_array() {
	return array(

 		'default'							=> 'default' ,
		'vbicon'							=> 'vbicon' ,
		'element'							=> 'element' ,
 		
		
		'container/container'				=> 'container' ,
		'container/section'					=> 'Section' ,
		'container/column'					=> 'Column' ,
		 
		'basic/heading'						=> 'Heading' ,
	 	'basic/image'						=> 'Image' , 
		'basic/icon'						=> 'Icon' ,
		'basic/button'						=> 'Button' , 
		'basic/video'						=> 'Video' ,
		'basic/text_editor'					=> 'Text Editor' ,
		'basic/google_map'					=> 'google_map' ,
		'basic/divider'						=> 'divider' ,
		 
		'general/icon_box'					=> 'icon_box' ,
		'general/image_box'					=> 'image_box' ,
		'general/icon_list'					=> 'icon_box' ,
		'general/counter'					=> 'counter' ,
		'general/tabs'						=> 'tabs' ,
		'general/social'					=> 'social',
		'general/share'						=> 'share',
		'general/breadcrumbs'				=> 'breadcrumbs',
		'general/contactform'				=> 'contactform',
		'general/category_menu'				=> 'category_menu',
	
		'misc/tl' 							=> 'tl' ,
		'misc/btn' 							=> 'btm' ,
		'misc/txt'							=> 'txt' ,
		'misc/icn'							=> 'icn' ,
		'misc/img'							=> 'img' ,
 		'misc/form'							=> 'form' ,
		'misc/thumbnail'					=> 'Thumbnail' ,
		'misc/responsive' 					=> 'responsive' ,
 		'misc/boxed'						=> 'boxed' ,
		
		'misc/grid'							=> 'grid' ,
		'misc/glider'							=> 'glider' ,
		'misc/grid-columns'					=> 'grid-columns' ,
		
		'misc/item'							=> 'items' ,
 		'misc/slider'						=> 'slider' ,
 		'misc/dragscroll'						=> 'dragscroll' ,
  		'misc/excerpt'						=> 'excerpt' ,
 		'misc/lightbox'						=> 'lightbox' ,
		'misc/search'						=> 'search' ,
		'misc/label'						=> 'label' ,
  		'misc/table'						=> 'table' ,
		'misc/title-box'			=> 'title-box',
		'misc/popup'			=> 'popup',
		'misc/shape'			=> 'shape',
	
 

 		'header/navbar'					 	=> 'navbar',
 		'header/nav-global'					=> 'nav-global',
		'header/nav-element'				=> 'nav-element',
		'header/nav-suggestion'				=> 'nav-suggestion',
		'header/nav-cat-menu'				=> 'nav-cat-menu',
		'header/nav-search'					=> 'nav-search',
		'header/nav-logo'					=> 'nav-logo',
		'header/nav-cart'					=> 'nav-cart',
		'header/nav-social'					=> 'nav-social',
		'header/nav-responsive'				=> 'nav-responsive',
		'header/nav-image'					=> 'nav-image',
		'header/nav-html'					=> 'nav-html',
		'header/drop'						=> 'drop',
		'header/sub-menu'					=> 'sub-menu',		
		'header/side'						=> 'side',
		'header/mobile'				=> 'mobile',
		 
		'header/mega-menu'					=> 'mega-menu' ,
 
 
		'post/module'						=> 'module',
		'post/details'						=> 'details',
		'post/module-center'						=> 'module-center',

	
		'post/blog'							=> 'blog',
		'post/ajax'							=> 'ajax',
 		'post/tbox'							=> 'title-box',
 
	 	'post/meta'							=> 'meta',
 		'post/read-more'					=> 'read-more',
  		'post/category'						=> 'category',
 	 	'post/pagenavi'						=> 'pagenavi',
  	 	'post/taxonomy'						=> 'taxonomy' ,
 	 	'post/blog_navigation'				=> 'blog_navigation',
  		'post/author'			=> 'author',
		'post/comments'						=> 'comments' ,
		'post/featured-image'						=> 'featured-image' ,
		'post/story'						=> 'story' ,
		'post/like'						=> 'like' ,

		'woocommerce/product'			=> 'product',
		'woocommerce/subtitle'			=> 'subtitle',
  		'woocommerce/price'						=> 'price' ,
  		'woocommerce/countdown'						=> 'countdown' ,
  		'woocommerce/rating'						=> 'rating' ,
  		'woocommerce/product-badge'						=> 'product-badge' ,
  		'woocommerce/featured'						=> 'featured' ,
  		'woocommerce/product-button'						=> 'product-button' , 
  		'woocommerce/stock'						=> 'stock' , 
  		'woocommerce/single-add-to-cart'						=> 'single-add-to-cart' , 
  		'woocommerce/single-product-images'						=> 'single-product-images' ,
  		'woocommerce/additional-information'						=> 'additional-information' ,
		'woocommerce/notices'						=> 'notices' ,
		'woocommerce/product-meta'						=> 'product_meta' ,
		'woocommerce/product-category'						=> 'product_category' ,
   		'woocommerce/single-product-button'						=> 'single-product-button' , 
  		'woocommerce/product-data-tabs'						=> 'product-data-tabs' , 
  		'woocommerce/product-progress'						=> 'product-progress' , 
 		 
		 
 
  	); 
 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Scripts Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_scripts_array' ) ) {
function vb_scripts_array() {
	return array(
		'lib/isset'						=> 'isset' ,
		'lib/code'						=> 'code' ,
   		'lib/rtl'				=> 'rtl' ,
   		'lib/responsive'				=> 'responsive' ,
    		'lib/nav-responsive'			=> 'nav-responsive' ,
   		'lib/header'					=> 'header' ,
   		'lib/search'					=> 'search' ,
   		'lib/mini-cart'					=> 'mini-cart' ,
		'lib/sticky-container'			=> 'Sticky Container' ,
   		'lib/aos'						=> 'AOS' ,
  		'lib/lightbox'					=> 'lightbox' ,
  		'lib/video'						=> 'video' ,
  		 'lib/image-swap'					=> 'image-swap' ,
  		'lib/auto-width'				=> 'auto-width' ,
  		'lib/lightslider'				=> 'lightslider' ,
  		'lib/story'				=> 'story' ,
  		'lib/slider'					=> 'slider' ,
  		'lib/counter'					=> 'counter' ,
  		'lib/tabs-accordion'			=> 'tabs-accordion' ,
  		'lib/ajax'						=> 'ajax' ,
  		 'lib/countdown'					=> 'countdown' ,
   		'lib/box-style'				=> 'box-style' ,
  		 'lib/product-button'					=> 'product-button' ,
  		 'lib/popup'					=> 'popup' ,
  		 'lib/zoomove'					=> 'zoomove' ,
  		 'lib/category-menu'					=> 'category-menu' ,
		'lib/like'						=> 'like' ,
  		 'lib/dragscroll'					=> 'dragscroll' ,
       	'scripts'						=> 'scripts' ,
  		
 	);
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Preview Scripts Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_preview_scripts_array' ) ) {
function vb_preview_scripts_array() {
	return array(
 		'lib/header'			=> 'header' ,
 		'lib/lightbox'			=> 'lightbox' ,
 		'lib/search'			=> 'search' ,
  		'lib/code'				=> 'code' ,
   		'lib/rtl'				=> 'rtl' ,
  		'lib/tabs-accordion'	=> 'tabs-accordion' ,
  		 'lib/zoomove'					=> 'zoomove' ,
  		 'lib/popup'					=> 'popup' ,
  		 'lib/story'					=> 'story' ,
  		 'lib/box-style'					=> 'box-style' ,
  		 'lib/product-button'					=> 'product-button' ,
		'preview-active'		=> 'Perview Active' ,
		'preview-deactive'		=> 'Perview Deactive' ,
  	);
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Register Enqueue
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_enqueue_register' ) ) {
add_action( 'wp_enqueue_scripts', 'vb_enqueue_register' ); 

function vb_enqueue_register() {
 	global $minify,$post;
	$post_id= !empty($post->ID)?$post->ID:'';
   
   	if(vb_developer()){
	$var = wp_rand(0,999999);
		foreach(vb_style_array() as $key => $value){
			wp_enqueue_style( 'vb_'.str_replace('/','_',$key), VISUALBUILDER_DIR.'assets/css/'.$key.'.css','',$var);
		}  
		 
		foreach(vb_scripts_array() as $key => $value){
			wp_enqueue_script( 'vb_'.str_replace('/','_',$key), VISUALBUILDER_DIR.'assets/js/'.$key.'.js',array('jquery'),$var,false);
		}
	}else{
		$var = vb_version();
 
		wp_enqueue_style( 'vb_element', VISUALBUILDER_DIR.'assets/css/vb-style-all.min.css','',$var);
 		wp_register_script( 'vb_scripts', VISUALBUILDER_DIR.'assets/js/vb-script-all.min.js',array('jquery'),$var,false);
 		
	}
 	vb_custom_css();
	//vb_theme_style();
	if(vb_is_preview()){
		wp_enqueue_style('vb_preview', VISUALBUILDER_DIR .'assets/css/preview.css','',$var);
  		wp_enqueue_style('vb_preview_icon', VISUALBUILDER_DIR .'framework/assets/css/icon.css','',$var);		
		wp_enqueue_script('vb_preview', VISUALBUILDER_DIR .'assets/js/preview.js','',$var,false);
 		
	} 
  		
	$array = array(
	 	'ajaxurl' => admin_url( 'admin-ajax.php'),
 		'nonce'		 => wp_create_nonce( 'vb_nonce' ),
 		'rtl'		 => is_rtl()?true:'',
 
	);
	$array['vb_preview'] =  '';  
	$array['vb_elementor_preview'] =  '';  
	if(vb_is_preview()){
	$array['vb_preview_nonce'] =  wp_create_nonce( 'vb_preview_nonce' );  
	$array['vb_preview'] =  'true';  
	}
	if ( class_exists( '\Elementor\Plugin' ) ) { 
	if( \Elementor\Plugin::$instance->preview->is_preview_mode()){
	$array['vb_elementor_preview'] =  'true';  
 	
	}
	}

	wp_localize_script('vb_scripts', 'vb_js', $array  );
	wp_enqueue_script( 'vb_scripts' );
	  


 
}
}
 
add_action( 'wp_footer', function() {
 
 	$style="style";
	$css=vb_icon_css_enqueue();
	if(!empty($css)){
	echo wp_kses("<{$style}>{$css}</{$style}>",vb_kses()); 
	}
}, 1 );
 