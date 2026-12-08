<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Element Default
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_element_default' ) ) {
function vb_element_default($id='',$id_2=''){
	$default= array(
		/*****************************************************************************************************************************************************
		Icon Box
		*****************************************************************************************************************************************************/
   		"icon_box_layout"				=>	'top',  
  		"icon_box_box"					=>	'none',  
  		"icon_box_item_box"					=>	'none',  
		/*****************************************************************************************************************************************************
		Image Box
		*****************************************************************************************************************************************************/
		"image_box_layout"				=>	'top',  
  		"image_box_box"					=>	'none', 
  		"image_box_item_box"			=>	'none',  
		/*****************************************************************************************************************************************************
		Icon List Box
		*****************************************************************************************************************************************************/	
		"icon_list_box"					=>	'none',  
		/*****************************************************************************************************************************************************
		Slider
		*****************************************************************************************************************************************************/
		"slider_speed"					=>500,
		"slider_pause"					=>10000,
		"arrows_position"				=>'content',
		"arrows_visibility"				=>'hover',
		"pager_position"				=>'top',
		"pager_visibility"				=>'hover',
		/*****************************************************************************************************************************************************
		Social
		*****************************************************************************************************************************************************/
  		"social_list"					=>	'custom',  
  		"social_style"					=>	'main',  
		
		/*****************************************************************************************************************************************************
		Share
		*****************************************************************************************************************************************************/
		"share_label_type"				=>	'text', 
		"share_icon_type"				=>	'none', 
		"share_icon"					=>	'vbicon-share-1', 
		"share_view"					=>	'icon', 
		"share_icon_box"				=>	'none', 
		"share_style"					=>	'main', 
		"share_target_url"					=>	'current_page', 
		/*****************************************************************************************************************************************************
		Category Menu
		*****************************************************************************************************************************************************/
		"category_menu_label_type"		=>	'text', 
		"category_menu_icon_type"		=>	'none', 
		"category_menu_icon"			=>	'vbicon-meta-category-1', 
  		
		
		
 		/*****************************************************************************************************************************************************
  																 Title Box
		******************************************************************************************************************************************************/
   		"tbox_wrap_align"					=>	'space-between',  
   		"tab_all"					=>	__('All','visual-builder'),  
  		"tab_all_icon"				=>	'none',  
  		"view_all_icon_type"		=>	'icon',  
  		"view_all_icon"				=>	'vbicon-arrow-right',  
 
  		"load_more_icon_type"		=>	'icon',  
  		"load_more_icon"			=>	'vbicon-plus', 
 		/*****************************************************************************************************************************************************
  																 Comment
		******************************************************************************************************************************************************/
 		"no_comments"					=> vb_translate_default('no_comments'),
		"one_comment"					=> vb_translate_default('one_comment'),
		"comments"						=> vb_translate_default('comments'),
		"comments_time_position"		=> 'space-between',
		"comments_time_format"			=> 'time_format',
		"comments_box"					=> 'none',
 		"comments_icon_type"			=> 'none',
		"comments_icon"					=> 'vbicon-meta-comments-1',
 		/*****************************************************************************************************************************************************
  																 Blog General
		******************************************************************************************************************************************************/
 
		"blog_meta_separator"			=>	'separator_2', 
   		"blog_meta_author_icon_type"	=>	'icon', 
   		"blog_meta_author_icon"			=>	'vbicon-meta-author-1', 
 
		"blog_meta_category_icon_type"	=>	'icon', 
		"blog_meta_category_icon"		=>	'vbicon-meta-category-1', 
		"blog_meta_category_separator"	=>	'separator_1', 
		"blog_meta_category_count"		=>	1, 
		
		"blog_meta_tag_icon_type"		=>	'icon', 
		"blog_meta_tag_icon"			=>	'vbicon-meta-tag-1', 
		"blog_meta_tag_separator"		=>	'separator_1', 
		"blog_meta_tag_count"			=>	1, 
		 
 		"blog_meta_date_icon_type"		=>	'icon', 
		"blog_meta_date_icon"			=>	'vbicon-meta-date-1', 
		"blog_meta_date_format"			=>	'custom', 
		"blog_meta_date_format_custom"	=>	get_option('date_format'),
		 
		"blog_meta_time_icon_type"		=>	'icon', 
		"blog_meta_time_icon"			=>	'vbicon-meta-time-1', 
		"blog_meta_time_format"			=>	'custom', 
		"blog_meta_time_format_custom"	=>	get_option('time_format'), 
		
		"blog_meta_comments_icon_type"		=>	'icon', 
		"blog_meta_comments_icon"			=> 'vbicon-meta-comments-1',
		 
		 
 
 		/*****************************************************************************************************************************************************
  																 Blog Layout
		******************************************************************************************************************************************************/
		"blog_layout"					=>	'top', 
		"blog_box"						=>	'none', 
		"blog_item_box"					=>	'none',  
 		"blog_image_stretch"			=>	'auto',  


		"navigation_label_type"			=> 'show',
		"navigation_arrows_type"		=> 'icon',
		
		"navigation_previous_icon"				=> 'vbicon-arrow-left',
		"navigation_next_icon"				=> 'vbicon-arrow-right',
		
		"author_bio_box"				=>	'none',  
		"author_bio_layout"				=>	'start',  

		"blog_category_label_type"		=>	'text', 
		"blog_category_icon_type"		=>	'none', 
		"blog_category_icon"		=>	'vbicon-meta-category-1', 
		"blog_category_separator"		=>	'separator_1', 
		 
		"blog_tag_label_type"		=>	'text', 
		"blog_tag_icon_type"		=>	'none', 
		"blog_tag_icon"				=>	'vbicon-meta-tag-1', 
		"blog_tag_separator"		=>	'separator_1', 
		
 		/*****************************************************************************************************************************************************
  																 Product 
		******************************************************************************************************************************************************/
  		"product_image_swap"			 =>	'hover',
  		"product_layout"				=>	'top',  
  		"product_details_top_element_position"				=>	'position_1',  
  		"product_details_start_element_position"				=>	'position_1',  
		
  		"product_box"					=>	'none',
  		"product_item_box"				=>	'boxed',
    	"product_image_stretch"			 =>	'auto',
		
  		"product_details_hover_layout"			 =>	'layout_1',
  
		"product_price_label_type"			=>	'hide', 
 		"product_price_currency_layout"		=>	'layout_2',  
		"product_price_currency_symbol"		=>	'symbol_1',  
  
 		"product_countdown"					=>	'hide',  
		"product_countdown_position"		=>	'details',  		
		"product_countdown_layout"			=>	'layout_1',  


 		"product_progress_layout"			=>	'layout_1',  
		
 		"product_rating_position"			=>	'details',  
		"product_rating_layout"				=>	'layout_3',  
		
 		"product_sale_type"				=>	'percentage',  
		"product_sale_position"			=>	'image',  
		"product_sale_image_layout"		=>	'vb-sample',  
		"product_sale_details_layout"	=>	'vb-sample',  
		"product_sale_image_position"	=>	'inside',  
		"product_sale_ratio"			=>	'auto',  
		
 		"product_featured_type"			=>	'text', 
		"product_featured_position"			=>	'image',  
		"product_featured_image_layout"		=>	'vb-sample',  
		"product_featured_details_layout"	=>	'vb-sample',  
		"product_featured_image_position"	=>	'inside',  
		"product_featured_ratio"			=>	'auto',  
		 
		 
		 
		"product_comingsoon_type"			=>	'text', 
		"product_comingsoon_position"		=>	'image',  
		"product_comingsoon_image_layout"	=>	'vb-sample',  
		"product_comingsoon_details_layout"	=>	'vb-sample',  
		"product_comingsoon_image_position"	=>	'inside',  
		"product_comingsoon_ratio"			=>	'auto',  


		"product_custom_badge"			=>	'show',  
		"product_custom_badge_position"			=>	'image',  
		"product_custom_badge_image_layout"		=>	'vb-sample',  
		"product_custom_badge_details_layout"		=>	'vb-sample',  
		"product_custom_badge_image_position"	=>	'inside',  
		"product_custom_badge_ratio"			=>	'auto',  
		 
		
 		"product_meta_cat_icon"		=>	'', 
 		"product_meta_cat_before_text"	=>	'', 
		"product_meta_cat_separator"	=>	'separator_3', 		
		
 		"product_meta_tag_icon"		=>	'', 
 		"product_meta_tag_before_text"	=>	'', 
		"product_meta_tag_separator"	=>	'separator_3', 		
	
 		"product_meta_brand_icon"		=>	'', 
 		"product_meta_brand_before_text"	=>	'', 
		"product_meta_brand_separator"	=>	'separator_3', 	
			
			
 		"product_addwish_icon"			=> 'vbicon-wish-1',
 		"product_addedwish_icon"			=> 'vbicon-added-wish-1',
  		"product_addcompare_icon"		=>'vbicon-compare-1',		
  		"product_addcart_icon"		=>'vbicon-cart-1',		
  		"product_addedcart_icon"		=>'vbicon-added-cart-1',		
			
			
			
		"product_button_position"		=>	'image-center', 		
		"product_addcart_icon_type"		=>	'icon', 		
		"product_countdown_layout"		=>	'layout_1', 		
		"product_countdown_label_type"	=>	'hide', 		

		"product_instockquantity"	=>	'99', 	
			
 		"product_stock_position"	=>	'image', 
 		
		
		"product_cat_label_type"	=>	'text', 
 		"product_cat_icon_type"		=>	'none', 
 		"product_cat_icon"			=>	'vbicon-meta-category-1', 
		"product_cat_separator"		=>	'separator_1', 
		"product_cat_count"			=>	1, 
		 
		"product_tag_label_type"	=>	'text', 
 		"product_tag_icon_type"		=>	'none', 
 		"product_tag_icon"			=>	'vbicon-meta-tag-1', 
		"product_tag_separator"		=>	'separator_1', 
		"product_tag_count"			=>	1, 
		
		"product_brand_label_type"	=>	'text', 
 		"product_brand_icon_type"	=>	'none', 
 		"product_brand_icon"		=>	'', 
		"product_brand_separator"	=>	'separator_1', 		
		"product_brand_count"			=>	1, 



		"product_sku_label_type"	=>	'text', 
		"product_sku_icon_type"		=>	'none', 
		"product_sku_icon"			=>	'', 
 
 
  		"product_cat_layout"				=>	'top',  		
		"product_cat_image_stretch"  => 'auto',	
		
		"product_brand_layout"				=>	'top',  		
		"product_brand_image_stretch"  => 'auto',			
		


		"single_product_box" 						=>'boxed',
		
		"single_product_image_fallback_image"		=>'',		
		"single_product_image_size"					=>'full',
  		"single_product_image_layout"				=>'vertical-start',
		"single_product_image_stretch"				=>'auto',
		"single_product_object_fit"					=>'contain',
 		"single_product_thumbnail_item"				=> 5,
		"single_product_thumbnail_object_fit"		=>'contain',
		
		"single_product_lightbox_button_icon"	 =>'vbicon-zoom-1',
 
		"single_product_image_button_position"		=>'inside-bottom',
		
		"single_product_image_effect"				=>'fade',
		"single_product_image_arrows_visibility"	=>'hover',
		"single_product_thumbnail_arrows_visibility"=>'hover',
		
		
		"single_product_details_divider_1"			=>'show',
		"single_product_details_divider_2"			=>'show',
		"single_product_details_divider_3"			=>'show',
		"single_product_details_divider_4"			=>'show',



		"single_product_buy_box_divider_1"			=>'hide',
		"single_product_buy_box_divider_2"			=>'hide',
		"single_product_buy_box_divider_3"			=>'hide',
		"single_product_buy_box_divider_4"			=>'hide',
		"single_product_buy_box_divider_5"			=>'hide',
			
			
   		'single_product_price_position'			=> 'details',
   		'single_product_price_label_type'			=> 'hide',
			
		"single_product_add_to_cart_position" 		=>'details',
 		"single_product_addcart_icon_type"			=>	'icon', 		
		"single_product_addcart_icon"				=>	'vbicon-cart-1', 	
		"single_product_addcart_width"				=>	'auto', 	
		"single_product_variable_width"				=>	'auto', 	
								
   		'single_product_excerpt_position'			=> 'details',
		
   		'single_product_countdown_position'			=> 'details',
		"single_product_countdown_label_type"		=>'hide',
			
		"single_product_rating_position"			=>'details',
		"single_product_rating_layout"				=>'layout_1',
		"single_product_rating_label_type"			=>'hide',
 


		"single_product_sku_position"			=>'details',
		"single_product_cat_position"			=>'details',
		"single_product_brand_position"			=>'details',
		"single_product_tag_position"			=>'details',
		"single_product_meta_label_type" 		=>'text',
		 
		"single_product_share_position"			=>'details',
		"single_product_share_label_type"			=>'text',
		
		"single_product_button_position"		=>'details',
 		"single_product_button_view"			=>'icon-text',  
		"single_product_addwish"		 =>'show',
		"single_product_addcompare"		 =>'show',

 		"single_product_stock_label_type"			=>'hide',
 		"single_product_stock_icon_type"			=>'none',

		"single_product_attributes_position"			=>'details',
		"single_product_attributes_column"			=>	 3, 		
		"single_product_attributes_layout"			=>	'boxed', 		
		"single_product_attributes_label_type"			=>'text',

		"single_product_note_position"			=>'details',
		"single_product_note_icon_type"		=>	'icon', 	
 		"single_product_note_icon"			=>	'vbicon-alert', 

		"single_product_preparation_time_position"			=>'details',
		"single_product_preparation_time_icon_type"		=>	'icon', 		
 		"single_product_preparation_time_icon"  => 'vbicon-shipment',	
 		

		"single_product_benefit_position"	=> 'below_product',
		"single_product_benefit_box"		=> 'boxed', 		
 		"single_product_benefit_item_box"	=> 'none',	
  		"single_product_benefit_layout"		=> 'start',  


 
 
		"story_layout"				=>	'top',  
  		"story_box"					=>	'none', 
  		"story_item_box"			=>	'none',  
 		"story_image_stretch"		=>	'ratio',  
 		"widget_box"				  => 'none',	




		//"single_product_share"		 =>'show',
 
   	);
	$action=array();
	if(has_filter('vb_element_default')){
		$action=apply_filters('vb_element_default',$action);
	} 
	if(is_array($action)){	
		$default = array_replace($default, $action);
	}
	if(empty($id)){
		return $default;
	}
	
	if(!empty($default[$id])){
		return $default[$id];
	}
	
	if(!empty($default[$id_2])){
		return $default[$id_2];
	}
	
	return '';
 } 
}