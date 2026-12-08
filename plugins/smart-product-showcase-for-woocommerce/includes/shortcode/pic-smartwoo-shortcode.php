<?php
    if( !defined( 'ABSPATH' ) ){
        exit;
    }  // if direct access

	/**
	 * Shortcode registration function for 'pic_smartwoo'.
	 * 
	 * @param array $atts Shortcode attributes.
	 * @return string The generated HTML content.
	 */
	function pic_smartwoo_shortcode_reg( $atts, $content = null ) {
		global $post, $product, $paged, $query;

		// Register shortcode function
		$atts = shortcode_atts(
			array(
				'id' => '',
		), $atts);

		// Retrieve the ID attribute from the shortcode
		$postid = $atts['id'];
		
		// Fetch various custom field values related to the post ID
		$pic_smartwoo_cats                     = get_post_meta($postid, 'pic_smartwoo_cats', true);
		$pic_smartwoo_themes                   = get_post_meta($postid, 'pic_smartwoo_themes', true);
		$pic_smartwoo_product_type             = get_post_meta($postid, 'pic_smartwoo_product_type', true);
		$pic_smartwoo_grid_type                = get_post_meta($postid, 'pic_smartwoo_grid_type', true);
		$pic_smartwoo_columns                  = get_post_meta($postid, 'pic_smartwoo_columns', true) ?: '4';
		$pic_laptop_columns                    = get_post_meta($postid, 'pic_laptop_columns', true) ?: '3';
		$pic_tablet_columns                    = get_post_meta($postid, 'pic_tablet_columns', true) ?: '2';
		$pic_mobile_columns                    = get_post_meta($postid, 'pic_mobile_columns', true) ?: '1';
		$pic_smartwoo_total_items              = get_post_meta($postid, 'pic_smartwoo_total_items', true);
		$pic_smartwoo_orderby                  = get_post_meta($postid, 'pic_smartwoo_orderby', true);
		$pic_smartwoo_order                    = get_post_meta($postid, 'pic_smartwoo_order', true);
		$pic_smartwoo_title_hide               = get_post_meta($postid, 'pic_smartwoo_title_hide', true);
		$pic_smartwoo_title_font_size          = get_post_meta($postid, 'pic_smartwoo_title_font_size', true);
		$pic_smartwoo_title_color              = get_post_meta($postid, 'pic_smartwoo_title_color', true);
		$pic_smartwoo_hover_title_color        = get_post_meta($postid, 'pic_smartwoo_hover_title_color', true);
		$pic_smartwoo_title_transform          = get_post_meta($postid, 'pic_smartwoo_title_transform', true);
		$pic_smartwoo_title_fontstyle          = get_post_meta($postid, 'pic_smartwoo_title_fontstyle', true);
		$pic_smartwoo_price_font_size          = get_post_meta($postid, 'pic_smartwoo_price_font_size', true);
		$pic_smartwoo_price_font_color         = get_post_meta($postid, 'pic_smartwoo_price_font_color', true);
		$pic_smartwoo_price_fontstyle          = get_post_meta($postid, 'pic_smartwoo_price_fontstyle', true);
		
		// designation options settings
		$pic_smartwoo_cartbutton_hide          = get_post_meta($postid, 'pic_smartwoo_cartbutton_hide', true);
		$pic_smartwoo_cartbutton_style         = get_post_meta($postid, 'pic_smartwoo_cartbutton_style', true);
		$pic_smartwoo_cart_font_size           = get_post_meta($postid, 'pic_smartwoo_cart_font_size', true);
		$pic_smartwoo_cart_color               = get_post_meta($postid, 'pic_smartwoo_cart_color', true);
		$pic_smartwoo_cart_transform           = get_post_meta($postid, 'pic_smartwoo_cart_transform', true);
		$pic_smartwoo_cart_fontstyle           = get_post_meta($postid, 'pic_smartwoo_cart_fontstyle', true);
		$pic_smartwoo_cart_bg_color            = get_post_meta($postid, 'pic_smartwoo_cart_bg_color', true);
		$pic_smartwoo_cart_border_color        = get_post_meta($postid, 'pic_smartwoo_cart_border_color', true);
		$pic_smartwoo_cart_htitle_color        = get_post_meta($postid, 'pic_smartwoo_cart_htitle_color', true);
		$pic_smartwoo_cart_hbg_color           = get_post_meta($postid, 'pic_smartwoo_cart_hbg_color', true);
		$pic_smartwoo_cart_hborder_color       = get_post_meta($postid, 'pic_smartwoo_cart_hborder_color', true);
		$pic_smartwoo_quick_view_color         = get_post_meta($postid, 'pic_smartwoo_quick_view_color', true);
		$pic_smartwoo_quick_icon_color         = get_post_meta($postid, 'pic_smartwoo_quick_icon_color', true);
		$pic_smartwoo_quick_hview_color        = get_post_meta($postid, 'pic_smartwoo_quick_hview_color', true);
		$pic_smartwoo_quick_hicon_color        = get_post_meta($postid, 'pic_smartwoo_quick_hicon_color', true);
		$pic_smartwoo_wishlist_bg_color        = get_post_meta($postid, 'pic_smartwoo_wishlist_bg_color', true);
		$pic_smartwoo_wishlist_icon_color      = get_post_meta($postid, 'pic_smartwoo_wishlist_icon_color', true);
		$pic_smartwoo_wishlist_hbg_color       = get_post_meta($postid, 'pic_smartwoo_wishlist_hbg_color', true);
		$pic_smartwoo_wishlist_hicon_color     = get_post_meta($postid, 'pic_smartwoo_wishlist_hicon_color', true);
		$pic_smartwoo_wishlist_active_color    = get_post_meta($postid, 'pic_smartwoo_wishlist_active_color', true);
		
		// Filter menu options
		$pic_smartwoo_filter_menu_style        = get_post_meta($postid, 'pic_smartwoo_filter_menu_style', true);
		$pic_smartwoo_filter_menu_position     = get_post_meta($postid, 'pic_smartwoo_filter_menu_position', true);
		$pic_smartwoo_filter_menu_color        = get_post_meta($postid, 'pic_smartwoo_filter_menu_color', true);
		$pic_smartwoo_filter_menu_bgcolor      = get_post_meta($postid, 'pic_smartwoo_filter_menu_bgcolor', true);
		$pic_smartwoo_filter_menu_hovercolor   = get_post_meta($postid, 'pic_smartwoo_filter_menu_hovercolor', true);
		$pic_smartwoo_filter_menubg_hovercolor = get_post_meta($postid, 'pic_smartwoo_filter_menubg_hovercolor', true);
		$pic_smartwoo_quickview_hide           = get_post_meta($postid, 'pic_smartwoo_quickview_hide', true);
		$pic_smartwoo_quickview_style          = get_post_meta($postid, 'pic_smartwoo_quickview_style', true);
		$pic_smartwoo_wishlist_hide            = get_post_meta($postid, 'pic_smartwoo_wishlist_hide', true);
		$pic_smartwoo_saleribbon_hide          = get_post_meta($postid, 'pic_smartwoo_saleribbon_hide', true);
		$pic_smartwoo_saleribbon_style         = get_post_meta($postid, 'pic_smartwoo_saleribbon_style', true);
		$pic_smartwoo_saleribbon_text          = get_post_meta($postid, 'pic_smartwoo_saleribbon_text', true);
		$pic_smartwoo_saleribbon_text_color    = get_post_meta($postid, 'pic_smartwoo_saleribbon_text_color', true);
		$pic_smartwoo_saleribbon_bg_color      = get_post_meta($postid, 'pic_smartwoo_saleribbon_bg_color', true);
		$pic_smartwoo_salestock_hide           = get_post_meta($postid, 'pic_smartwoo_salestock_hide', true);
		$pic_smartwoo_salestock_text           = get_post_meta($postid, 'pic_smartwoo_salestock_text', true);
		$pic_smartwoo_salestock_text_color     = get_post_meta($postid, 'pic_smartwoo_salestock_text_color', true);
		$pic_smartwoo_salestock_bg_color       = get_post_meta($postid, 'pic_smartwoo_salestock_bg_color', true);
		
		// all pagination options
		$pic_smartwoo_ratingicons_hide         = get_post_meta($postid, 'pic_smartwoo_ratingicons_hide', true);
		$pic_smartwoo_rating_display           = get_post_meta($postid, 'pic_smartwoo_rating_display', true);
		$pic_smartwoo_ratings_icon_color       = get_post_meta($postid, 'pic_smartwoo_ratings_icon_color', true);
		$pic_smartwoo_ratings_icon_size        = get_post_meta($postid, 'pic_smartwoo_ratings_icon_size', true);
		$pic_smartwoo_cat_display              = get_post_meta($postid, 'pic_smartwoo_cat_display', true);
		$pic_smartwoo_cat_text_color           = get_post_meta($postid, 'pic_smartwoo_cat_text_color', true);
		$pic_smartwoo_cat_hover_color          = get_post_meta($postid, 'pic_smartwoo_cat_hover_color', true);
		$pic_smartwoo_cat_text_size            = get_post_meta($postid, 'pic_smartwoo_cat_text_size', true);
		$pic_smartwoo_items_bgcolors           = get_post_meta($postid, 'pic_smartwoo_items_bgcolors', true);
		$pic_smartwoo_border_style             = get_post_meta($postid, 'pic_smartwoo_border_style', true);
		$pic_smartwoo_items_border_size        = get_post_meta($postid, 'pic_smartwoo_items_border_size', true);
		$pic_smartwoo_items_border_color       = get_post_meta($postid, 'pic_smartwoo_items_border_color', true);
		$pic_smartwoo_items_border_hcolor      = get_post_meta($postid, 'pic_smartwoo_items_border_hcolor', true);
		$item_no                               = get_post_meta($postid, 'item_no', true );
		$loop                                  = get_post_meta($postid, 'loop', true );
		$margin                                = get_post_meta($postid, 'margin', true );
		$navigation                            = get_post_meta($postid, 'navigation', true );
		$autoplay                              = get_post_meta($postid, 'autoplay', true );
		$autoplay_speed                        = get_post_meta($postid, 'autoplay_speed', true );
		$stop_hover                            = get_post_meta($postid, 'stop_hover', true );
		$autoplaytimeout                       = get_post_meta($postid, 'autoplaytimeout', true );
		$itemsdesktop                          = get_post_meta($postid, 'itemsdesktop', true );
		$itemsdesktopsmall                     = get_post_meta($postid, 'itemsdesktopsmall', true );
		$itemsmobile                           = get_post_meta($postid, 'itemsmobile', true );
		$pagination                            = get_post_meta($postid, 'pagination', true);
		$autoheight                            = get_post_meta($postid, 'autoheight', true);
		$pic_smartwoo_navigation_position      = get_post_meta($postid, 'pic_smartwoo_navigation_position', true);
		$pic_smartwoo_paginationsposition      = get_post_meta($postid, 'pic_smartwoo_paginationsposition', true);
		$pic_smartwoo_navtextcolors            = get_post_meta($postid, 'pic_smartwoo_navtextcolors', true);
		$pic_smartwoo_navtextcolors_hover      = get_post_meta($postid, 'pic_smartwoo_navtextcolors_hover', true);
		$pic_smartwoo_navbgcolors              = get_post_meta($postid, 'pic_smartwoo_navbgcolors', true);
		$pic_smartwoo_navbghovercolors         = get_post_meta($postid, 'pic_smartwoo_navbghovercolors', true);
		$pic_smartwoo_paginations_color        = get_post_meta($postid, 'pic_smartwoo_paginations_color', true);
		$pic_smartwoo_paginations_bgcolor      = get_post_meta($postid, 'pic_smartwoo_paginations_bgcolor', true);
		$pic_smartwoo_paginations_style        = get_post_meta($postid, 'pic_smartwoo_paginations_style', true);

		if( is_array( $pic_smartwoo_cats ) ){
			$pic_smartwoo_query_cats =  array();
			$num = count($pic_smartwoo_cats);
			for($j=0; $j<$num; $j++){
				array_push($pic_smartwoo_query_cats, $pic_smartwoo_cats[$j]);
			}

			$args = array(
				'post_type' 	 	=> 'product',
				'post_status'	 	=> 'publish',
				'posts_per_page'	=> 8,
				'orderby'	   	   	=> $pic_smartwoo_orderby,
				'order'			 	=> $pic_smartwoo_order,
				    'tax_query' => [
				        'relation' => 'OR',
				        [
				            'taxonomy' => 'product_cat',
				            'field' => 'id',
				            'terms' => $pic_smartwoo_query_cats,
				        ],
				    ],
			);
	    }else{
			$args = array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 8,
				'orderby'        => $pic_smartwoo_orderby,
				'order'          => $pic_smartwoo_order,
			);
	    }

	    // Execute the query to fetch products
		$picsmartwoo = new WP_Query( $args );

		// Start output buffering
		ob_start();

		switch ($pic_smartwoo_themes) {
		    case 1: 
				include __DIR__ . '/template/theme-1.php';
		    break;
		    case 2:
		    	include __DIR__ . '/template/theme-2.php';
		    break;
		    case 3:
		    	include __DIR__ . '/template/theme-3.php';
		    break;
		}
		// End output buffering and return content
		return ob_get_clean();
    }

    // Register shortcode with WordPress
	add_shortcode( 'picsmartwoo', 'pic_smartwoo_shortcode_reg' );