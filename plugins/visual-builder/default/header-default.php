<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Default
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_header_default' ) ) {
function vb_header_default($id=false){
	$default= array(
		 //Logo------------------------------------------------------------------------------------------------------
 		"logo"						=>	VISUALBUILDER_DIR.'assets/image/logo.png',
		/*************************************************************************************************************************************************************************
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Menu
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
		**************************************************************************************************************************************************************************/  
 		"menu_position"					=>	'fixed', 
 		"menu_icon_type"					=>	'icon', 
 		"menu_icon"							=>	'vbicon-menu-1', 
  		"menu_label_type"					=>	'text', 
  		"menu_label_text"					=>	vb_translate_default('menu'),
 		"menu_description_type"				=>	'text', 
 		"menu_pointer"						=>	'show', 
 		"menu_sub_type"						=>	'dropdown', 
 		"menu_sub_heading_text"				=>	vb_translate_default('menu'), 
 		"menu_sub_heading_icon_type"		=>	'icon',
 		"menu_sub_heading_icon"				=>	'vbicon-menu-1',
  		"menu_nav_layout"					=>	'start', 
 		"menu_nav_item_box"					=>	'none', 
 		"menu_nav_icon_box"					=>	'none', 	 
 		"menu_sub_icon_box"					=>	'none', 	 

 		/*************************************************************************************************************************************************************************
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Mobile Menu
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
		**************************************************************************************************************************************************************************/ 
  		"mobile_menu_icon_type"					=>	'icon', 
 		"mobile_menu_icon"							=>	'vbicon-menu-1', 
  		"mobile_menu_label_type"					=>	'text', 
  		"mobile_menu_label_text"					=>	vb_translate_default('menu'),
  		"mobile_menu_pointer"						=>	'hide', 
 		"mobile_menu_sub_type"						=>	'dropdown', 
 		"mobile_menu_sub_heading_text"				=>	vb_translate_default('menu'), 
 		"mobile_menu_sub_heading_icon_type"			=>	'icon',
 		"mobile_menu_sub_heading_icon"				=>	'vbicon-menu-1',
   		"mobile_menu_nav_layout"					=>	'start', 
 		"mobile_menu_nav_item_box"					=>	'none', 
 		"mobile_menu_nav_icon_box"					=>	'none', 	 
 		"mobile_menu_sub_icon_box"					=>	'none', 	 

		/*************************************************************************************************************************************************************************
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Category
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
		**************************************************************************************************************************************************************************/ 
		"category_menu_icon_type"						=>	'icon',
		"category_menu_icon"								=>	'vbicon-category-1',
		"category_menu_label_type"						=>	'text',
		"category_menu_label_text"						=>	vb_translate_default('allcategories'),
 		"category_menu_description_type"					=>	'hide',
 		"category_menu_description_text"					=>	'', 
 		"category_menu_pointer"							=>	'show', 
 		"category_menu_homepage"							=>	'hide', 
 		"category_menu_sub_type"						=>	"dropdown", 
 		"category_menu_sub_heading_text"						=>	vb_translate_default('allcategories'), 
 		"category_menu_sub_heading_icon_type"						=>	'icon',
 		"category_menu_sub_heading_icon"						=>	'vbicon-category-1',
		
 		"category_menu_nav_layout"						=>	'start', 
 		"category_menu_nav_layout_width"					=>	'auto', 
 		"category_menu_nav_item_box"						=>	'boxed', 
 		"category_menu_nav_icon_box"						=>	'none', 	 
  		"category_menu_cat_icon_box"						=>	'none', 	 
 		"category_menu_sub_icon_box"						=>	'none', 	 
	 
		/*************************************************************************************************************************************************************************
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Mobile Category
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
		**************************************************************************************************************************************************************************/ 
  
			/*************************************************************************************************************************************************************************
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Account
		--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
		**************************************************************************************************************************************************************************/ 
		"account_icon_type"						=>	'icon',
		"account_icon"						=>	'vbicon-account-1',
		"account_label_type"						=>	'text',
		"account_label_text"						=>	vb_translate_default('myaccount'),
		
 		"account_description_type"					=>	'hide',
 		"account_description_text"					=>vb_translate_default('username'),
 		"account_pointer"							=>	'hide',
 		"account_link_to"							=>  function_exists ( "is_woocommerce" ) ?'woocommerce_account':'wordpress_profile',
 		"account_sub_menu"							=> function_exists ( "is_woocommerce" ) ?'woocommerce_account':'wordpress_account',

 		"account_sub_type"						=>	'dropdown', 
 		"account_sub_heading_text"					=>	vb_translate_default('account'), 



  		"login_icon_type"						=>	'icon',
		"login_icon"							=>	'vbicon-account-1',
		"login_label_type"						=>	'text',
		"login_label_text"						=>	vb_translate_default('singin'),
 		"login_description_type"				=>	'hide',
 		"login_description_text"				=>	vb_translate_default('orregister'),
  		"login_link_to"							=>   function_exists ( "is_woocommerce" ) ?'woocommerce_login':'wordpress_login',
   		"account_nav_layout"					=>	'start', 
  		"account_nav_item_box"					=>	'none', 
 		"account_nav_icon_box"					=>	'none', 	 
 		"account_sub_icon_box"					=>	'none', 	

		 //Socail------------------------------------------------------------------------------------------------------
  		"social_position"						=> 'fixed',
  		"social_icon_type"						=> 'icon',
  		"social_icon"							=> 'vbicon-social-1',
		"social_label_type"						=> 'hide',
		"social_label_text"						=> vb_translate_default('social'),
 		"social_sub_type"						=>	'dropdown', 
 		"social_sub_heading_text"					=>	vb_translate_default('social'), 
 		"social_sub_heading_icon_type"			=>	'icon',
 		"social_sub_heading_icon"				=>	'vbicon-social-1',
  		"social_nav_layout"						=>	'start', 
  		"social_nav_item_box"					=>	'none', 
 		"social_nav_icon_box"					=>	'none', 
  		"social_list"							=>	'custom',
		
		
		
		 //Search------------------------------------------------------------------------------------------------------
		"search_position"							=> 'fixed',
		
		
  		"search_icon_type"							=> 'icon',
  		"search_icon"								=> 'vbicon-search-1',
		"search_label_type"							=> 'hide',
		"search_label_text"							=> __('Search','visual-builder'),

 		"search_sub_type"						=>	"dropdown", 
 		"search_sub_heading_text"						=>	 vb_translate_default('search'),
 		"search_sub_heading_icon_type"						=>	'vbicon-search-1',
 		"search_sub_heading_icon"						=>	'vbicon-search-1',
		 
 		"search_post_type"							=>  function_exists ( "is_woocommerce" ) ?'product':'post',
 		"search_placeholder"							=>  'show',
 		"search_placeholder_text"							=>  vb_translate_default('search_'),
 		"search_category"								=>   function_exists ( "is_woocommerce" )?'show':'',
 		"search_category_text"							=>  __('All Categories','visual-builder'),
 		"search_button"								=>  'icon',
  		"search_button_icon"								=> 'vbicon-search-1',
 		"search_button_text"							=>  vb_translate_default('search'),
		 "search_ajax"							=>  "show",
		 "search_nav_layout"						=>	'start', 
  		"search_nav_item_box"						=>	'none', 
 		"search_nav_icon_box"						=>	'none', 		  
		  
		  
		"suggestion_label_type"							=> 'text',
		"suggestion_label_text"							=>  __('Most Searched:','visual-builder'),		   
		  
		 //Cart------------------------------------------------------------------------------------------------------
		"cart_icon_type"							=> 'icon',
  		"cart_icon"							=> 'vbicon-cart-1',
		"cart_label_type"							=> 'text',
		"cart_label_text"							=> vb_translate_default('mycart'),

 		"cart_description_type"						=>	'price',
		"cart_description_text"						=>	vb_translate_default('mycart'),
		"cart_pointer"								=>	'hide',
		"cart_count"								=>	'show',
 		"cart_sub_type"						=>	"dropdown", 
 		"cart_sub_heading_text"						=>	vb_translate_default('mycart'),
 		"cart_sub_heading_icon_type"						=>	'icon',
 		"cart_sub_heading_icon"						=>	'vbicon-cart-1',
		
		"cart_remove_product"						=>	'show',
		"cart_subtotal"								=>	'show',
		"cart_viewcart"							=>	'show',
		"cart_checkout"								=>	'show',
		"cart_button_width"							=>	'full', 
   		"cart_nav_layout"							=>	'start', 
  		"cart_nav_item_box"							=>	'none', 
 		"cart_nav_icon_box"							=>	'none', 	 
 		"cart_sub_icon_box"							=>	'none', 	


		 //Call------------------------------------------------------------------------------------------------------
		"call_icon_type"								=>	'icon',
		"call_icon"									=>	'vbicon-call-1',
		"call_label_type"								=>	'text',
		"call_label_text"								=>	__('0944 5848 5848','visual-builder'),

		"call_description_type"						=>	'hide',
 		"call_description_text"						=> '',
     	"call_nav_layout"							=>	'start', 
  		"call_nav_item_box"							=>	'none', 
 		"call_nav_icon_box"							=>	'none', 	 
 		"call_sub_icon_box"							=>	'none', 	 	
	
		 //Contact us------------------------------------------------------------------------------------------------------	
		"contact_us_icon_type"						=>	'icon',
		"contact_us_icon"						=>	'vbicon-email-1',
		"contact_us_label_type"						=>	'text',
		"contact_us_label_text"						=>	__('example@gmail.com','visual-builder'),
		"contact_us_description_type"						=>	'hide',
 		"contact_us_description_text"						=>	'',
     	"contact_us_nav_layout"								=>	'start', 
  		"contact_us_nav_item_box"							=>	'none', 
 		"contact_us_nav_icon_box"							=>	'none', 	 
 		"contact_us_sub_icon_box"							=>	'none', 	 			
		 //Wish------------------------------------------------------------------------------------------------------
 		"wish_icon_type"						=>	'icon',
		"wish_icon"						=>	'vbicon-wish-1',
		"wish_label_type"						=>	'text',
		"wish_label_text"						=>	vb_translate_default('wishlist'),
 		"wish_description_type"						=>	'hide',
		"wish_description_text"						=>	'',
		"wish_count"						=>	'show',
    	 "wish_nav_layout"							=>	'start', 
  		"wish_nav_item_box"							=>	'none', 
 		"wish_nav_icon_box"							=>	'none', 	 
 		"wish_sub_icon_box"							=>	'none', 	
 
 		 //Wish------------------------------------------------------------------------------------------------------
 		"text_icon_type"						=>	'none',
		"text_icon"						=>	'vbicon-text-1',
		"text_label_type"						=>	'text',
		"text_label_text"						=>	vb_translate_default('text'),
 		"text_description_type"						=>	'hide',
		"text_description_text"						=>	'',
     	 "text_nav_layout"							=>	'start', 
  		"text_nav_item_box"							=>	'none', 
 		"text_nav_icon_box"							=>	'none', 	 
 		"text_sub_icon_box"							=>	'none', 	
  	);
	$action=array();
 	
	if(has_filter('vb_header_default')){
		$action=apply_filters('vb_header_default',$action);
	} 
	if(is_array($action)){	
	$default = array_replace($default, $action);
	}
	if(empty($id)){
		return $default;
	}else{
 
	return isset($default[$id])?$default[$id]:'';
 	}
} 
}