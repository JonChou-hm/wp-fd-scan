<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 translate Default
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_translate_default' ) ) {
function vb_translate_default($id='',$no_translate=''){
	$default= array(
	
	 
	
	
  		"menu"				=>	__('Menu','visual-builder'),  
  		"allcategories"				=>	__('All Categories','visual-builder'),  
  		"account"				=>	__('Account','visual-builder'),  
  		"myaccount"				=>	__('My Account','visual-builder'),  
  		"username"				=>	__('User Name','visual-builder'),
  		"singin"				=>	__('Sing In','visual-builder'),
  		"orregister"				=>	__('or Register','visual-builder'),
  		"close"				=>	__('Close','visual-builder'),
  		"dashbord"				=>	__('Dashbord','visual-builder'),
  		"profile"				=>	__('Profile','visual-builder'),
  		"logout"				=>	__('Logout','visual-builder'),
			
  		"social"				=>	__('Social','visual-builder'),
 		 
  		"mycart"				=>	__('My Cart','visual-builder'),
  		"wishlist"				=>	__('Wishlist','visual-builder'),
   		"text"				=>	__('Text','visual-builder'),
  		"search"				=>	__('Search','visual-builder'),
  		"search_"				=>	__('Search...','visual-builder'), 
	 
	
  		"blog"				=>	__('Blog','visual-builder'),  
  		"blog_related"				=>	__('Related Blog','visual-builder'),  
  		"blog_tag"			=>	__('Blog Tags','visual-builder'),  
  		"all"				=>	__('All','visual-builder'),  
  		"tab"				=>	__('Tab','visual-builder'),  
 		'view_all'			=>  __('View All','visual-builder'),  
		'page'						=>  __('Page','visual-builder'),  
 		'of'						=>  __('of','visual-builder'),  
		'first'						=>  __('First','visual-builder'),  
		'last'						=>  __('Last','visual-builder'),  
		'load_more'						=>  __('Load More','visual-builder'),  
		'view'						=>   __('View','visual-builder'),  
		'views'						=>   __('Views','visual-builder'),  
		'0'						=>   __('0','visual-builder'),  
		'1'						=>   __('1','visual-builder'),  
 		'read_more'			=>  __('Read More »','visual-builder'), 
 		'subtotal'					=>  __('Subtotal', 'visual-builder'), 
		'noproducts'				=>   __('No products in the cart.','visual-builder'),  
		
		"no_comments"			=> __('No Comments','visual-builder'),
		"one_comment"			=> __('1 Comment','visual-builder'),  
		"comments"				=> __('% Comments','visual-builder'),
		"comments_off"				=> __('Comments Off','visual-builder'),
		'yourcomment'				=>   __('Your Comment is Awaiting Moderation.','visual-builder'),
		
		'at'						=> 	__('at','visual-builder'),
		'yourcomment'				=>  __('Your Comment is Awaiting Moderation.','visual-builder'),
		'pingback'					=>  __('Pingback','visual-builder'),
		'years'						=>  __('Years','visual-builder'),
		'year'						=>  __('Year','visual-builder'),
		'months'					=>  __('Months','visual-builder'),
		'month'						=>  __('Month','visual-builder'),
		'days'						=>  __('Days','visual-builder'),
		'day'						=>  __('Day','visual-builder'),
		'hours'						=>  __('Hours','visual-builder'),
		'hour'						=>  __('Hour','visual-builder'),
		'minutes'					=>  __('Minutes','visual-builder'),
		'mins'						=>  __('Mins','visual-builder'),
		'minute'					=>  __('Minute','visual-builder'),
		'seconds'					=>  __('Seconds','visual-builder'),
		'secs'						=>  __('Secs','visual-builder'),
		'second'					=>  __('Second','visual-builder'),
		'ago'						=>  __('ago','visual-builder'),
		'edit'						=>  __('Edit','visual-builder'),
		
		'next'						=>  __('Next','visual-builder'),
		'previous'						=>  __('Previous','visual-builder'),


		'category'						=>  __('Category:','visual-builder'),
		'categories'						=>  __('Categories:','visual-builder'),
		'tags'						=>  __('Tags:','visual-builder'),
		'tag'						=>  __('Tag:','visual-builder'),
		'share'						=>  __('Share:','visual-builder'),
		'brand'						=>  __('Brand:','visual-builder'),
		'brands'						=>  __('Brands:','visual-builder'),
		'homepage'					=>   __('Homepage','visual-builder'),
		'archives'					=>  __('Archives','visual-builder'),
		'author'					=>  __('Author','visual-builder'),
		'page'						=>  __('Page','visual-builder'),
		'404'						=>  __('Error 404','visual-builder'),
		'search_for'				=> __('Search Results for','visual-builder'),
		'breadcrumbs_separator'		=> __('>','visual-builder'),
  		'products'					=> __('Products','visual-builder'),
  		'products_related'			=> __('Related Products','visual-builder'),
  		'products_upsells'			=> __('You may also like…','visual-builder'),
		'products_cross_sells'			=> __('You may be interested in…','visual-builder'), 
  		'product_categories'			=> __('Product Categories','visual-builder'),
  		'product_brands'			=> __('Product Brands','visual-builder'),
  		'product_tag'			=> __('Product Tags','visual-builder'),
		
		
		
  		'sku'						=> __('SKU:','visual-builder'),
		'sale'						=> __('Sale','visual-builder'),
		'featured'					=> __('Featured','visual-builder'),
		'instock'					=> __('in Stock','visual-builder'),
		'outofstock'					=> __('Out of Stock','visual-builder'),
		'backorder'					=> __('Available on backorder','visual-builder'),
 		'instockitemavailable'		 => __('%d in Stock', 'visual-builder'),
		'otherstock'				=> __('Other in Stock','visual-builder'),
		'addtocart'					=> __('Add to Cart','visual-builder'),

  
		"no_reviews"				=> __('No Reviews','visual-builder'),
		"one_review"				=> __('1 Review','visual-builder'),  
		"reviews"					=> __('% Reviews','visual-builder'),
		"reviews_off"				=> __('Reviews Off','visual-builder'),
 		'customer_review' 			=> __('(%s customer review)', 'visual-builder'),
  		"customer_reviews"			=> __('(%s customer reviews)','visual-builder'),
		"compare"					=> __('Compare','visual-builder'),
	
  		
		"404"						=> __('404','visual-builder'),
		"pagenotfound"				=> __('Page Not Found','visual-builder'),
		"itlookslikenothing"		=> __('It looks like nothing was found at this location.','visual-builder'),
		// translators: %s is the number of customer reviews
 		"searchresults"		=> __('Search results for: %s','visual-builder'),
 		
		"nothingfound"		=> __('Nothing found','visual-builder'),
		"sorrynoresults"		=> __('Sorry, no results matched your search. Try again.','visual-builder'),
		"buyoneofthisitem"		=> __('Buy one of this item','visual-builder'),
		"more_categories"		=> __('More Categories','visual-builder'),
		"comingsoon"		=> __('Coming Soon','visual-builder'),
	 
 		'fake'	=>	__('Fake','visual-builder'), 
 		'price'	=>	__('Price:','visual-builder'), 
 		'rating'	=>	__('Rating:','visual-builder'), 
	
	
 		'specialsale' => __('Special Sale', 'visual-builder'),
	
 		'shipinbusiness' => __('Ships in %s Business Days', 'visual-builder'),
 		'readtoship' => __('Ready to Ship', 'visual-builder'), 
 		'attributes' => __('Attributes', 'visual-builder'),
 		'availability' => __('Availability:', 'visual-builder'),
 		'sold' => __('Sold:', 'visual-builder'),
 		'available' => __('Available:', 'visual-builder'),
		 
				 
	);
	$action=array();
	if(has_filter('vb_translate_default')){
		$action=apply_filters('vb_translate_default',$action);
	} 
	if(has_filter('vb_translation_default')){
		$action=apply_filters('vb_translation_default','array');
	} 	
	if(is_array($action)){
 		$default = array_replace($default, $action);
	}
	if(empty($no_translate)){
		$action_change=array();
		if(has_filter('vb_translate_change')){
			$action_change=apply_filters('vb_translate_change',$action_change);
		} 
		if(is_array($action_change)){
			$default = array_replace($default, $action_change);
		}
	}
	 
	if(empty($id)){
		return $default;
 	}else{	
		 return isset($default[$id])?$default[$id]:'';		
		 
	}
 } 
}
