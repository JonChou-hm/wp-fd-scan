<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
if( ! function_exists( 'vb_element_aw_class' ) ) {
	
add_filter('vb_element_class_heading', 'vb_element_aw_class');
add_filter('vb_element_class_button', 'vb_element_aw_class');
add_filter('vb_element_class_image', 'vb_element_aw_class');
add_filter('vb_element_class_icon', 'vb_element_aw_class');
add_filter('vb_element_class_text_editor', 'vb_element_aw_class');

add_filter('vb_element_class_icon_box', 'vb_element_aw_class');
add_filter('vb_element_class_multiple_icon_box', 'vb_element_aw_class');

add_filter('vb_element_class_image_box', 'vb_element_aw_class');
add_filter('vb_element_class_multiple_image_box', 'vb_element_aw_class');
add_filter('vb_element_class_icon_list', 'vb_element_aw_class');
add_filter('vb_element_class_counter', 'vb_element_aw_class');
add_filter('vb_element_class_pie_chart', 'vb_element_aw_class');
add_filter('vb_element_class_progress_bar', 'vb_element_aw_class');

add_filter('vb_element_class_tabs', 'vb_element_aw_class');
add_filter('vb_element_class_accordion', 'vb_element_aw_class');
add_filter('vb_element_class_social_icons', 'vb_element_aw_class');

add_filter('vb_element_class_share_buttons', 'vb_element_aw_class');
add_filter('vb_element_class_html', 'vb_element_aw_class');
add_filter('vb_element_class_sidebar', 'vb_element_aw_class');
add_filter('vb_element_class_shortcode', 'vb_element_aw_class');
add_filter('vb_element_class_breadcrumbs', 'vb_element_aw_class');
add_filter('vb_element_class_contact_form_7', 'vb_element_aw_class');
 


add_filter('vb_element_class_blog', 'vb_element_aw_class');
add_filter('vb_element_class_blog_carousel', 'vb_element_aw_class');
add_filter('vb_element_class_blog_tag', 'vb_element_aw_class');

 
add_filter('vb_element_class_single_blog_title', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_excerpt', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_content', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_meta', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_tags', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_category', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_author_box', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_related', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_related_carousel', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_comments', 'vb_element_aw_class');
add_filter('vb_element_class_single_blog_tag', 'vb_element_aw_class');



 
add_filter('vb_element_class_single_product_title', 'vb_element_aw_class');
add_filter('vb_element_class_single_product_subtitle', 'vb_element_aw_class');
add_filter('vb_element_class_single_product_short_description', 'vb_element_aw_class');
add_filter('vb_element_class_single_product_price', 'vb_element_aw_class');
add_filter('vb_element_class_single_product_meta', 'vb_element_aw_class');
 


add_filter('vb_element_class_single_product_sku', 'vb_element_aw_class');


add_filter('vb_element_class_single_product_add_to_cart', 'vb_element_aw_class');
add_filter('vb_element_class_category_menu', 'vb_element_aw_class');
   
   
function  vb_element_aw_class( $args=array() ) {
 	return  array('vb-aw');
}
}


if( ! function_exists( 'vb_preview_element_aw' ) ) {
add_action('vb_preview_main_element','vb_preview_element_aw');
function  vb_preview_element_aw() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
	
		function vb_element_aw($object_args) {
			return ['vb-aw'];
		};
		
    	 vb_preview_element_class['heading'] =vb_element_aw;  
    	 vb_preview_element_class['image'] =vb_element_aw;  
    	 vb_preview_element_class['button'] =vb_element_aw;  
    	 vb_preview_element_class['icon'] =vb_element_aw;  
    	 vb_preview_element_class['text_editor'] =vb_element_aw;  
    	 vb_preview_element_class['icon_box'] =vb_element_aw;  
    	 vb_preview_element_class['multiple_icon_box'] =vb_element_aw;  
    	 vb_preview_element_class['image_box'] =vb_element_aw;  
    	 vb_preview_element_class['multiple_image_box'] =vb_element_aw;  
    	 vb_preview_element_class['multiple_icon_list'] =vb_element_aw;  
    	 vb_preview_element_class['counter'] =vb_element_aw;  
    	 vb_preview_element_class['pie_chart'] =vb_element_aw;  
    	 vb_preview_element_class['progress_bar'] =vb_element_aw;  
    	 vb_preview_element_class['tabs'] =vb_element_aw;  
    	 vb_preview_element_class['accordion'] =vb_element_aw;  
    	 vb_preview_element_class['social_icons'] =vb_element_aw;  
    	 vb_preview_element_class['share_buttons'] =vb_element_aw;  
    	 vb_preview_element_class['html'] =vb_element_aw;  
    	 vb_preview_element_class['sidebar'] =vb_element_aw;  
    	 vb_preview_element_class['shortcode'] =vb_element_aw;  
    	 vb_preview_element_class['breadcrumbs'] =vb_element_aw;  
    	 vb_preview_element_class['contact_form_7'] =vb_element_aw;  
		 
		 
		  
    	 vb_preview_element_class['blog'] =vb_element_aw;  
    	 vb_preview_element_class['blog_carousel'] =vb_element_aw;  
    	 vb_preview_element_class['blog_tags'] =vb_element_aw;  
		 
    	 vb_preview_element_class['single_blog_title'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_excerpt'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_content'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_meta'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_tags'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_category'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_author_box'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_related'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_related_carousel'] =vb_element_aw;  
    	 vb_preview_element_class['single_blog_comments'] =vb_element_aw;  
		 
    	 vb_preview_element_class['single_product_title'] =vb_element_aw;  
    	 vb_preview_element_class['single_product_short_description'] =vb_element_aw;  
    	 vb_preview_element_class['single_product_price'] =vb_element_aw;  
    	 vb_preview_element_class['single_product_meta'] =vb_element_aw;  
 

		  
		 
    	 vb_preview_element_class['single_product_add_to_cart'] =vb_element_aw;  
    
 
   
	});
		 
    
	</script>
    <?php
}
}