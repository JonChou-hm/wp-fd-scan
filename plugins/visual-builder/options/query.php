<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Sidebar Options Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_sidebar_options' ) ) {
add_filter('vb_control_options', 'vb_sidebar_options');
function vb_sidebar_options($control,$return='') {
	global $wp_registered_sidebars;
 	$sidebar_options = array();
 	$sidebar_options[''] = esc_html__('Default','visual-builder'); 
  	$sidebar_options_obj = $wp_registered_sidebars;
  	if(!empty($sidebar_options_obj)){
		foreach ($sidebar_options_obj as $side) {
			$sidebar_options[$side['id']] = $side['name'];
		}
	}	
	$control['sidebar'] = $sidebar_options;
	
  	 return !empty($return)?$control['sidebar']:$control; 
} 
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Menu
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_nav_menu_array_options' ) ) {
add_filter('vb_nav_menu_array_options', 'vb_nav_menu_array_options');
function vb_nav_menu_array_options($control,$return='') {
 	$menu = array();
	$menu_obj = wp_get_nav_menus();
	if(!empty($menu_obj) && is_array($menu_obj) ){
 	foreach ($menu_obj as $menu_item) {
		$menu[$menu_item->slug] = $menu_item->name;
	}
	}
 
	$control['nav_menus'] = $menu;	
  	 return !empty($return)?$control['nav_menus']:$control; 

		
} 
}
if( ! function_exists( 'vb_header_post_type' ) ) {
add_filter('vb_control_options', 'vb_header_post_type');
function vb_header_post_type($control,$return='') {
	$header_args = array(
			'sort_order' => 'asc',
			'sort_column' => 'post_title',
			'numberposts'      => -1,
			'post_type' => 'vb_header',
			'post_status' => 'publish'
		); 
		 
		$options_header = array(''=>__('None','visual-builder'));
		$options_header_obj =get_posts($header_args); 
 
		if(!empty($options_header_obj) && is_array($options_header_obj) ){
		foreach ($options_header_obj as $header) {
			$options_header[$header->post_name] = $header->post_title.' - '.$header->ID;
		}
	}			 
	
	
	$control['vb_header_post_type'] = $options_header;
	
  	 return !empty($return)?$control['vb_header_post_type']:$control; 
} 
}
  
if( ! function_exists( 'vb_footer_post_type' ) ) {
add_filter('vb_control_options', 'vb_footer_post_type');
function vb_footer_post_type($control,$return='') {
	$footer_args = array(
			'sort_order' => 'asc',
			'sort_column' => 'post_title',
			'numberposts'      => -1,
			'post_type' => 'vb_footer',
			'post_status' => 'publish'
		); 
		 
		$options_footer = array(''=>__('None','visual-builder'));
		$options_footer_obj =get_posts($footer_args); 
 
		if(!empty($options_footer_obj) && is_array($options_footer_obj) ){
		foreach ($options_footer_obj as $footer) {
			$options_footer[$footer->post_name] = $footer->post_title.' - '.$footer->ID;
		}
	}			 
	
	
	$control['vb_footer_post_type'] = $options_footer;
	
  	 return !empty($return)?$control['vb_footer_post_type']:$control; 
} 
}
  
if( ! function_exists( 'vb_single_blog_post_type' ) ) {
add_filter('vb_control_options', 'vb_single_blog_post_type');
function vb_single_blog_post_type($control,$return='') {
	$single_post_args = array(
			'sort_order' => 'asc',
			'sort_column' => 'post_title',
			'numberposts'      => -1,
			'post_type' => 'vb_single_blog',
			'post_status' => 'publish'
		); 
		 
		$options_single_post = array(''=>__('None','visual-builder'));
		$options_single_post_obj =get_posts($single_post_args); 
 
		if(!empty($options_single_post_obj) && is_array($options_single_post_obj) ){
		foreach ($options_single_post_obj as $single_post) {
			$options_single_post[$single_post->post_name] = $single_post->post_title.' - '.$single_post->ID;
		}
	}			 
	
	
	$control['vb_single_blog_post_type'] = $options_single_post;
	
  	 return !empty($return)?$control['vb_single_blog_post_type']:$control; 
} 
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Category
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_blog_category_options' ) ) {
add_filter('vb_control_options', 'vb_blog_category_options');
function vb_blog_category_options($control,$return='') {
	$options_categories = array();
	$options_categories_obj = get_categories('hide_empty=0');
	$options_categories[0]= esc_html__('All Categories','visual-builder');  

 	if(!empty($options_categories_obj) && is_array($options_categories_obj) ){
 	foreach ($options_categories_obj as $category) {
		$options_categories[$category->slug] =$category->cat_name . ' (' . $category->count . ')';
	}
	}
 	$control['blog_category'] = $options_categories;
	
  	 return !empty($return)?$control['blog_category']:$control; 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Product
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_post_type' ) ) {
add_filter('vb_control_options', 'vb_single_product_post_type');
function vb_single_product_post_type($control,$return='') {
	$single_post_args = array(
			'sort_order' => 'asc',
			'sort_column' => 'post_title',
			'numberposts'      => -1,
			'post_type' => 'vb_single_product',
			'post_status' => 'publish'
		); 
		 
		$options_single_post = array(''=>__('None','visual-builder'));
		$options_single_post_obj =get_posts($single_post_args); 
 
		if(!empty($options_single_post_obj) && is_array($options_single_post_obj) ){
		foreach ($options_single_post_obj as $single_post) {
			$options_single_post[$single_post->post_name] = $single_post->post_title.' - '.$single_post->ID;
		}
	}			 
	
	
	$control['vb_single_product_post_type'] = $options_single_post;
	
  	 return !empty($return)?$control['vb_single_product_post_type']:$control; 
} 
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Category
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_category_options' ) ) {
add_filter('vb_control_options', 'vb_product_category_options');
function vb_product_category_options($control,$return='') {
  	$options_categories = array();
	$options_categories_obj = get_terms( array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
      ));
	$options_categories[0]= esc_html__('All Categories','visual-builder');  

 	if(!empty($options_categories_obj) && is_array($options_categories_obj) ){
 	foreach ($options_categories_obj as $category) {
		$options_categories[$category->slug] =$category->name . ' (' . $category->count . ')';
	}
	}
 	$control['product_category'] = $options_categories;	
	
	
	
  	 return !empty($return)?$control['product_category']:$control; 
} 
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Category
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_cat_id_options' ) ) {
add_filter('vb_control_options', 'vb_product_cat_id_options');
function vb_product_cat_id_options($control,$return='') {
  	$options_categories = array();
	$options_categories_obj = get_terms( array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
      ));
	$options_categories[0]= esc_html__('All Categories','visual-builder');  

 	if(!empty($options_categories_obj) && is_array($options_categories_obj) ){
 	foreach ($options_categories_obj as $category) {
		$options_categories[$category->term_id] =$category->name . ' (' . $category->count . ')';
	}
	}
 	$control['product_cat_id'] = $options_categories;	
	
	
	
  	 return !empty($return)?$control['product_cat_id']:$control; 
} 
} 
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Category
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_visualslider_options' ) ) {
add_filter('vb_control_options', 'vb_visualslider_options');
function vb_visualslider_options($control,$return='') {
	$slider_args = array(
			'sort_order' => 'asc',
			'sort_column' => 'post_title',
			'numberposts'      => -1,
			'post_type' => 'visualslider',
			'post_status' => 'publish'
		); 
	
		$options_slider = array();
		$options_slider_obj =get_posts($slider_args); 
 
		if(!empty($options_slider_obj) && is_array($options_slider_obj) ){
		foreach ($options_slider_obj as $visualslider) {
			$options_slider[$visualslider->ID] = $visualslider->post_title;
		}
	}			 
 	$control['visualslider'] = $options_slider;	
	
  	 return !empty($return)?$control['visualslider']:$control; 
} 
} 
 
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Category
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_blog_date_options' ) ) {
add_filter('vb_control_options', 'vb_blog_date_options');
function vb_blog_date_options($control,$return='') {
  
 	$control['blog_date'] =array(
		'' => __('Default','visual-builder'),
		'anytime' => __('All','visual-builder'),
		'today' => __('Past Day','visual-builder'),
		'week' => __('Past Week','visual-builder'),
		'month' => __('Past Month','visual-builder'),
		'quarter' => __('Past Quarter','visual-builder'),
		'year' => __('Past Year','visual-builder'),
	 );
	
 	
  	 return !empty($return)?$control['blog_date']:$control; 
} 
}
  
if( ! function_exists( 'vb_blog_orderby_options' ) ) {
add_filter('vb_control_options', 'vb_blog_orderby_options');
function vb_blog_orderby_options($control,$return='') {
  
 	$control['blog_orderby'] =  array(
		'' => __('Default','visual-builder'),
		'post_date' => __('Date','visual-builder'),
		'post_title' => __('Title','visual-builder'),
		'menu_order' => __('Menu Order','visual-builder'),
		'modified' => __('Last Modified','visual-builder'),
		'comment_count' => __('Comment Count','visual-builder'),
		'rand' => __('Random','visual-builder'),
	); 
		
 	
  	 return !empty($return)?$control['blog_orderby']:$control; 
} 
}
if( ! function_exists( 'vb_blog_order_options' ) ) {
add_filter('vb_control_options', 'vb_blog_order_options');
function vb_blog_order_options($control,$return='') {
  
 	$control['blog_order'] =  array(
		'' => __('Default','visual-builder'),
		'ASC' => __('ASC','visual-builder'),
		'DESC' => __('DESC','visual-builder'), 
	); 
		
 	
  	 return !empty($return)?$control['blog_order']:$control; 
} 
}
 
 
if( ! function_exists( 'vb_product_orderby_options' ) ) {
add_filter('vb_control_options', 'vb_product_orderby_options');
function vb_product_orderby_options($control,$return='') {
	$control['product_orderby'] =array(
		'' 					=> __('Default','visual-builder'),
        'date' 				=> __( 'Latest Products', 'visual-builder' ),
		'popularity' 		=> __( 'Popularity', 'visual-builder' ),
        'rating' 			=> __( 'Rating', 'visual-builder' ),
        'price' 			=> __( 'Price', 'visual-builder' ),  
  		'rand'  			=> __( 'Random', 'visual-builder' ),
		'onsale' 			=> __( 'On Sales', 'visual-builder' ),
		'onsale_variation' 	=> __( 'On Sales Variation', 'visual-builder' ),
		'featured' 			=> __( 'Featured', 'visual-builder' ),
  		'stock' 			=> __( 'In Stock', 'visual-builder' ),

	);	 

  	 return !empty($return)?$control['product_orderby']:$control; 
} 
}
if( ! function_exists( 'vb_product_brand_options' ) ) {
add_filter('vb_control_options', 'vb_product_brand_options');
function vb_product_brand_options($control,$return='') {
  	$options_categories = array();
	$options_categories_obj = get_terms( array(
            'taxonomy'   => 'product_brand',
            'hide_empty' => false,
      ));
	$options_categories[0]= esc_html__('All Brands','visual-builder');  

 	if(!empty($options_categories_obj) && is_array($options_categories_obj) ){
 	foreach ($options_categories_obj as $category) {
		$options_categories[$category->slug] =$category->name . ' (' . $category->count . ')';
	}
	}
 	$control['product_brand'] = $options_categories;	
	
	
	
  	 return !empty($return)?$control['product_brand']:$control; 
} 
} 	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Category
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_brand_id_options' ) ) {
add_filter('vb_control_options', 'vb_product_brand_id_options');
function vb_product_brand_id_options($control,$return='') {
  	$options_brands = array();
	$options_brands_obj = get_terms( array(
            'taxonomy'   => 'product_brand',
            'hide_empty' => false,
      ));
	$options_brands[0]= esc_html__('All Brands','visual-builder');  

 	if(!empty($options_brands_obj) && is_array($options_brands_obj) ){
 	foreach ($options_brands_obj as $brand) {
		$options_brands[$brand->term_id] =$brand->name . ' (' . $brand->count . ')';
	}
	}
 	$control['product_brand_id'] = $options_brands;	
	
	
	
  	 return !empty($return)?$control['product_brand_id']:$control; 
} 
} 
if( ! function_exists( 'vb_contactform_7_options' ) ) {
add_filter('vb_control_options', 'vb_contactform_7_options');
function vb_contactform_7_options($control,$return='') {
   $contactform_args = array('post_type' => 'wpcf7_contact_form', 'posts_per_page' => -1);
 
		 
	$options_contactform= array();
	$options_contactform_obj =get_posts($contactform_args); 
 
	if(!empty($options_contactform_obj) && is_array($options_contactform_obj) ){
		foreach ($options_contactform_obj as $contactform) {
			if(!empty($contactform)){
			$options_contactform[$contactform->post_name] = $contactform->post_title;
		}}
	}	
	
 	$control['contactform_7'] = $options_contactform;	
  	 return !empty($return)?$control['contactform_7']:$control; 
} 
} 	

if( ! function_exists( 'vb_page_builder_options' ) ) {
function vb_page_builder_options() {
  	$page_args = array(
		'sort_order' => 'asc',
		'sort_column' => 'post_title',
		'hierarchical' => 1,
		'child_of' => 0,
		'parent' => -1,
		'post_type' => 'page',
		'post_status' => 'publish'
	); 
	$options_page = array();
	$options_page_obj =get_pages($page_args); 
	$options_page[''] = __('Default','visual-builder');

	if(!empty($options_page_obj) && is_array($options_page_obj) ){
	foreach ($options_page_obj as $page) {
			$options_page[$page->post_name] = $page->post_title;
		}
	}	
	return $options_page;	
} 
} 	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Menus Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_nav_menus_options' ) ) {
function vb_nav_menus_options() {
	
		$menu = array();
	$menu_obj = wp_get_nav_menus();
	if(!empty($menu_obj) && is_array($menu_obj) ){
 	foreach ($menu_obj as $menu_item) {
		$menu[$menu_item->slug] = $menu_item->name;
	}
	} 
	return $menu;

} 
} 	
 