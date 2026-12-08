<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
include_once VISUALBUILDER_PATH . 'element/element-aw.php';
include_once VISUALBUILDER_PATH . 'element/element-taxonomy.php';
 
include_once VISUALBUILDER_PATH . 'element/global/vb-global-style.php';
include_once VISUALBUILDER_PATH . 'element/global/vb-page-settings.php';
include_once VISUALBUILDER_PATH . 'element/global/vb-header-style.php';
include_once VISUALBUILDER_PATH . 'element/global/vb-header-settings.php';
include_once VISUALBUILDER_PATH . 'element/global/vb-footer-settings.php';
include_once VISUALBUILDER_PATH . 'element/global/vb-single_blog-settings.php';
include_once VISUALBUILDER_PATH . 'element/global/vb-single_product-settings.php';
 
 /********************************************* Container ***********************************************/
include_once VISUALBUILDER_PATH . 'element/container/vb-section.php';
include_once VISUALBUILDER_PATH . 'element/container/vb-column.php';
  
/********************************************* Basic ***********************************************/
include_once VISUALBUILDER_PATH . 'element/basic/vb-heading.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-image.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-icon.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-button.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-video.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-text_editor.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-google_map.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-divider.php';
include_once VISUALBUILDER_PATH . 'element/basic/vb-divider_vertical.php';
/********************************************* General ***********************************************/
include_once VISUALBUILDER_PATH . 'element/general/vb-text_box.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-icon_box.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-multiple_icon_box.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-image_box.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-multiple_image_box.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-image_gallery.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-image_carousel.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-image_slider.php'; 
include_once VISUALBUILDER_PATH . 'element/general/vb-icon_list.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-counter.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-progress_bar.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-pie_chart.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-accordion.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-tabs.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-social.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-share_buttons.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-html.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-shortcode.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-sidebar.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-breadcrumbs.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-category_menu.php';
include_once VISUALBUILDER_PATH . 'element/general/vb-nemad.php';

if( function_exists( 'wpcf7_init' ) ) {
include_once VISUALBUILDER_PATH . 'element/general/vb-contact_form_7.php';
}
/********************************************* Header ***********************************************/
include_once VISUALBUILDER_PATH . 'element/header/vb-navbar.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-navbar_single.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-dropdown_style.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-sidebar_style.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-nav_logo.php';
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_menu.php';
 
 
include_once VISUALBUILDER_PATH . 'element/header/vb-nav_mobile_menu.php';

include_once VISUALBUILDER_PATH . 'element/header/vb-nav_category_menu.php';

include_once VISUALBUILDER_PATH . 'element/header/vb-nav_account.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-nav_social.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-nav_search.php';
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_suggestion.php';

include_once VISUALBUILDER_PATH . 'element/header/vb-nav_cart.php';
 
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_contact_us.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-nav_call.php';
include_once VISUALBUILDER_PATH . 'element/header/vb-nav_wish.php';
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_text.php';
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_shortcode.php';
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_sidebar.php';
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_image.php';
 include_once VISUALBUILDER_PATH . 'element/header/vb-nav_html.php';
/********************************************* blog ***********************************************/
 
include_once VISUALBUILDER_PATH . 'element/blog/vb-blog.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-blog_carousel.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-blog_tag.php';
 
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_title.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_excerpt.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_content.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_meta.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_image.php'; 
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_category.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_tag.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_navigation.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_author_bio.php';

include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_comments.php';

include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_related.php';
include_once VISUALBUILDER_PATH . 'element/blog/vb-single_blog_related_carousel.php';
 



include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-product.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-product_carousel.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-product_cat.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-product_brand.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-product_tag.php';

/* START NOT TEST */
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-woocommerce_notices.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-woocommerce_breadcrumbs.php';
 
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_add_to_cart.php';
 
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_price.php';

include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_title.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_subtitle.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_images.php';

include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_short_description.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_note.php'; 
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_meta.php';

include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_stock.php';
 
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_rating.php';
                                     
								
								
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_countdown.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_badge.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_button.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_preparation_time.php';
   
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_data_tabs.php';

include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_content.php'; 

include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_additional_information.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_attributes.php';

include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_reviews.php';
 
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_related.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_related_carousel.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_upsells.php';
include_once VISUALBUILDER_PATH . 'element/woocommerce/vb-single_product_upsells_carousel.php';





 include_once VISUALBUILDER_PATH . 'element/post-type/vb-story_carousel.php';
 
