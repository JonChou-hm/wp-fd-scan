<?php 

    if( !defined( 'ABSPATH' ) ){
        exit;
    }  // if direct access 	

	function pic_smartwoo_metaboxes_register(){
		add_meta_box(
			'picwoo_review_scode_post_message', 								# Metabox
			__( 'Smart Product Showcase Settings', 'smart-product-showcase' ),  # Title
			'pic_smartwoo_pro_scode_inner_custom_boxes', 						# $callback
			'smartproductshowcase', 											# $page
			'normal'
		);
		add_meta_box(
			'picwoo_review_scode_display_message', 								# Metabox
			__( 'Product Shortcode', 'smart-product-showcase' ),  				# Title
			'pic_smartwoo_main_scode_display_boxes', 							# $callback
			'smartproductshowcase', 											# $page
			'side'
		);
	}
	add_action('add_meta_boxes', 'pic_smartwoo_metaboxes_register');

	# Product Showcase Shortcode Page MetaBox Options
	function pic_smartwoo_pro_scode_inner_custom_boxes( $post, $args ) {
		$pic_smartwoo_cats                     = get_post_meta($post->ID, 'pic_smartwoo_cats', true);
		if(empty($pic_smartwoo_cats)){
		$pic_smartwoo_cats                     = array();
		}
		$pic_smartwoo_productshowcase_navs     = get_post_meta($post->ID, 'pic_smartwoo_productshowcase_navs', true);
		$pic_smartwoo_themes                   = get_post_meta($post->ID, 'pic_smartwoo_themes', true);
		$pic_smartwoo_product_type             = get_post_meta($post->ID, 'pic_smartwoo_product_type', true);
		$pic_smartwoo_grid_type                = get_post_meta($post->ID, 'pic_smartwoo_grid_type', true);
		$pic_smartwoo_orderby                  = get_post_meta($post->ID, 'pic_smartwoo_orderby', true);
		$pic_smartwoo_order                    = get_post_meta($post->ID, 'pic_smartwoo_order', true);
		$pic_smartwoo_total_items              = get_post_meta($post->ID, 'pic_smartwoo_total_items', true);
		$pic_smartwoo_columns                  = get_post_meta($post->ID, 'pic_smartwoo_columns', true) ?: '4';
		$pic_laptop_columns                    = get_post_meta($post->ID, 'pic_laptop_columns', true) ?: '3';
		$pic_tablet_columns                    = get_post_meta($post->ID, 'pic_tablet_columns', true) ?: '2';
		$pic_mobile_columns                    = get_post_meta($post->ID, 'pic_mobile_columns', true) ?: '1';
		$pic_smartwoo_title_hide               = get_post_meta($post->ID, 'pic_smartwoo_title_hide', true);
		$pic_smartwoo_title_font_size          = get_post_meta($post->ID, 'pic_smartwoo_title_font_size', true);
		$pic_smartwoo_title_color              = get_post_meta($post->ID, 'pic_smartwoo_title_color', true);
		$pic_smartwoo_hover_title_color        = get_post_meta($post->ID, 'pic_smartwoo_hover_title_color', true);
		$pic_smartwoo_title_transform          = get_post_meta($post->ID, 'pic_smartwoo_title_transform', true);
		$pic_smartwoo_title_fontstyle          = get_post_meta($post->ID, 'pic_smartwoo_title_fontstyle', true);
		$pic_smartwoo_price_font_size          = get_post_meta($post->ID, 'pic_smartwoo_price_font_size', true);
		$pic_smartwoo_price_font_color         = get_post_meta($post->ID, 'pic_smartwoo_price_font_color', true);
		$pic_smartwoo_price_fontstyle          = get_post_meta($post->ID, 'pic_smartwoo_price_fontstyle', true);
		$pic_smartwoo_cartbutton_hide          = get_post_meta($post->ID, 'pic_smartwoo_cartbutton_hide', true);
		$pic_smartwoo_cartbutton_style         = get_post_meta($post->ID, 'pic_smartwoo_cartbutton_style', true);
		$pic_smartwoo_cart_font_size           = get_post_meta($post->ID, 'pic_smartwoo_cart_font_size', true);
		$pic_smartwoo_cart_color               = get_post_meta($post->ID, 'pic_smartwoo_cart_color', true);
		$pic_smartwoo_cart_transform           = get_post_meta($post->ID, 'pic_smartwoo_cart_transform', true);
		$pic_smartwoo_cart_fontstyle           = get_post_meta($post->ID, 'pic_smartwoo_cart_fontstyle', true);
		$pic_smartwoo_cart_bg_color            = get_post_meta($post->ID, 'pic_smartwoo_cart_bg_color', true);
		$pic_smartwoo_cart_border_color        = get_post_meta($post->ID, 'pic_smartwoo_cart_border_color', true);
		$pic_smartwoo_cart_htitle_color        = get_post_meta($post->ID, 'pic_smartwoo_cart_htitle_color', true);
		$pic_smartwoo_cart_hbg_color           = get_post_meta($post->ID, 'pic_smartwoo_cart_hbg_color', true);
		$pic_smartwoo_cart_hborder_color       = get_post_meta($post->ID, 'pic_smartwoo_cart_hborder_color', true);
		$pic_smartwoo_saleribbon_hide          = get_post_meta($post->ID, 'pic_smartwoo_saleribbon_hide', true);
		$pic_smartwoo_quickview_hide           = get_post_meta($post->ID, 'pic_smartwoo_quickview_hide', true);
		$pic_smartwoo_quickview_style          = get_post_meta($post->ID, 'pic_smartwoo_quickview_style', true);
		$pic_smartwoo_quick_view_color         = get_post_meta($post->ID, 'pic_smartwoo_quick_view_color', true);
		$pic_smartwoo_quick_icon_color         = get_post_meta($post->ID, 'pic_smartwoo_quick_icon_color', true);
		$pic_smartwoo_quick_hview_color        = get_post_meta($post->ID, 'pic_smartwoo_quick_hview_color', true);
		$pic_smartwoo_quick_hicon_color        = get_post_meta($post->ID, 'pic_smartwoo_quick_hicon_color', true);
		$pic_smartwoo_wishlist_hide            = get_post_meta($post->ID, 'pic_smartwoo_wishlist_hide', true);
		$pic_smartwoo_wishlist_bg_color        = get_post_meta($post->ID, 'pic_smartwoo_wishlist_bg_color', true);
		$pic_smartwoo_wishlist_icon_color      = get_post_meta($post->ID, 'pic_smartwoo_wishlist_icon_color', true);
		$pic_smartwoo_wishlist_hbg_color       = get_post_meta($post->ID, 'pic_smartwoo_wishlist_hbg_color', true);
		$pic_smartwoo_wishlist_hicon_color     = get_post_meta($post->ID, 'pic_smartwoo_wishlist_hicon_color', true);
		$pic_smartwoo_wishlist_active_color    = get_post_meta($post->ID, 'pic_smartwoo_wishlist_active_color', true);
		$pic_smartwoo_saleribbon_style         = get_post_meta($post->ID, 'pic_smartwoo_saleribbon_style', true);
		$pic_smartwoo_saleribbon_text          = get_post_meta($post->ID, 'pic_smartwoo_saleribbon_text', true);
		$pic_smartwoo_saleribbon_text_color    = get_post_meta($post->ID, 'pic_smartwoo_saleribbon_text_color', true);
		$pic_smartwoo_saleribbon_bg_color      = get_post_meta($post->ID, 'pic_smartwoo_saleribbon_bg_color', true);
		$pic_smartwoo_salestock_hide           = get_post_meta($post->ID, 'pic_smartwoo_salestock_hide', true);
		$pic_smartwoo_salestock_text           = get_post_meta($post->ID, 'pic_smartwoo_salestock_text', true);
		$pic_smartwoo_salestock_text_color     = get_post_meta($post->ID, 'pic_smartwoo_salestock_text_color', true);
		$pic_smartwoo_salestock_bg_color       = get_post_meta($post->ID, 'pic_smartwoo_salestock_bg_color', true);
		$pic_smartwoo_ratingicons_hide         = get_post_meta($post->ID, 'pic_smartwoo_ratingicons_hide', true);
		$pic_smartwoo_rating_display           = get_post_meta($post->ID, 'pic_smartwoo_rating_display', true);
		$pic_smartwoo_ratings_icon_color       = get_post_meta($post->ID, 'pic_smartwoo_ratings_icon_color', true);
		$pic_smartwoo_ratings_icon_size        = get_post_meta($post->ID, 'pic_smartwoo_ratings_icon_size', true);
		$pic_smartwoo_cat_display              = get_post_meta($post->ID, 'pic_smartwoo_cat_display', true);
		$pic_smartwoo_cat_text_color           = get_post_meta($post->ID, 'pic_smartwoo_cat_text_color', true);
		$pic_smartwoo_cat_hover_color          = get_post_meta($post->ID, 'pic_smartwoo_cat_hover_color', true);
		$pic_smartwoo_cat_text_size            = get_post_meta($post->ID, 'pic_smartwoo_cat_text_size', true);
		$pic_smartwoo_items_bgcolors           = get_post_meta($post->ID, 'pic_smartwoo_items_bgcolors', true);
		$pic_smartwoo_border_style             = get_post_meta($post->ID, 'pic_smartwoo_border_style', true);
		$pic_smartwoo_items_border_size        = get_post_meta($post->ID, 'pic_smartwoo_items_border_size', true);
		$pic_smartwoo_items_border_color       = get_post_meta($post->ID, 'pic_smartwoo_items_border_color', true);
		$pic_smartwoo_items_border_hcolor      = get_post_meta($post->ID, 'pic_smartwoo_items_border_hcolor', true);
		$pic_smartwoo_filter_menu_position     = get_post_meta($post->ID, 'pic_smartwoo_filter_menu_position', true );
		$pic_smartwoo_filter_menu_style        = get_post_meta($post->ID, 'pic_smartwoo_filter_menu_style', true );
		$pic_smartwoo_filter_menu_color        = get_post_meta($post->ID, 'pic_smartwoo_filter_menu_color', true );
		$pic_smartwoo_filter_menu_bgcolor      = get_post_meta($post->ID, 'pic_smartwoo_filter_menu_bgcolor', true );
		$pic_smartwoo_filter_menu_hovercolor   = get_post_meta($post->ID, 'pic_smartwoo_filter_menu_hovercolor', true );
		$pic_smartwoo_filter_menubg_hovercolor = get_post_meta($post->ID, 'pic_smartwoo_filter_menubg_hovercolor', true );
		$item_no                               = get_post_meta($post->ID, 'item_no', true) ?: '3';
		$autoplay                              = get_post_meta($post->ID, 'autoplay', true);
		$stop_hover                            = get_post_meta($post->ID, 'stop_hover', true);
		$loop                                  = get_post_meta($post->ID, 'loop', true);
		$autoplaytimeout                       = get_post_meta($post->ID, 'autoplaytimeout', true);
		$autoplay_speed                        = get_post_meta($post->ID, 'autoplay_speed', true);
		$itemsdesktop                          = get_post_meta($post->ID, 'itemsdesktop', true);
		$itemsdesktopsmall                     = get_post_meta($post->ID, 'itemsdesktopsmall', true);
		$itemsmobile                           = get_post_meta($post->ID, 'itemsmobile', true);
		$margin                                = get_post_meta($post->ID, 'margin', true);
		$navigation                            = get_post_meta($post->ID, 'navigation', true);
		$pagination                            = get_post_meta($post->ID, 'pagination', true);
		$autoheight                            = get_post_meta($post->ID, 'autoheight', true);
		$pic_smartwoo_navigation_position      = get_post_meta($post->ID, 'pic_smartwoo_navigation_position', true);
		$pic_smartwoo_navtextcolors            = get_post_meta($post->ID, 'pic_smartwoo_navtextcolors', true);	
		$pic_smartwoo_navtextcolors_hover      = get_post_meta($post->ID, 'pic_smartwoo_navtextcolors_hover', true);
		$pic_smartwoo_navbgcolors              = get_post_meta($post->ID, 'pic_smartwoo_navbgcolors', true);
		$pic_smartwoo_navbghovercolors         = get_post_meta($post->ID, 'pic_smartwoo_navbghovercolors', true);
		$pic_smartwoo_paginations_color        = get_post_meta($post->ID, 'pic_smartwoo_paginations_color', true);
		$pic_smartwoo_paginations_bgcolor      = get_post_meta($post->ID, 'pic_smartwoo_paginations_bgcolor', true);
		$pic_smartwoo_paginations_style        = get_post_meta($post->ID, 'pic_smartwoo_paginations_style', true);
		$pic_smartwoo_paginationsposition      = get_post_meta($post->ID, 'pic_smartwoo_paginationsposition', true);
		?>

		<div class="smart-product-showcase-settings post-grid-metabox">
			<!-- <div class="wrap"> -->
			<ul class="tab-nav">
				<li nav="1" class="nav1 <?php if($pic_smartwoo_productshowcase_navs == 1){echo "active";}?>"><?php _e('Product Query','smart-product-showcase'); ?></li>
				<li nav="2" class="nav2 <?php if($pic_smartwoo_productshowcase_navs == 2){echo "active";}?>"><?php _e('General Settings ','smart-product-showcase'); ?></li>
				<li nav="3" class="nav3 <?php if($pic_smartwoo_productshowcase_navs == 3){echo "active";}?>"><?php _e('Grid & Slider Settings ','smart-product-showcase'); ?></li>
			</ul> <!-- tab-nav end -->
			<?php
				$getNavValue = "";
				if(!empty($pic_smartwoo_productshowcase_navs)){ $getNavValue = $pic_smartwoo_productshowcase_navs; } else { $getNavValue = 1; }
			?>
			<input type="hidden" name="pic_smartwoo_productshowcase_navs" id="pic_smartwoo_productshowcase_navs" value="<?php echo $getNavValue; ?>">

			<ul class="box">
				<!-- Tab 2  -->
				<li style="<?php if($pic_smartwoo_productshowcase_navs == 1){echo "display: block;";} else{ echo "display: none;"; }?>" class="box1 tab-box <?php if($pic_smartwoo_productshowcase_navs == 1){echo "active";}?>">

					<div class="option-box">
						<p class="option-title"><?php _e('Query Product','smart-product-showcase'); ?></p>

						<div class="wrap">
							<div class="pic-smartwoo-customize-area">
								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Choose Categories', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Categories to display Product. If you did not select any categories it shows all the Products.', 'smart-product-showcase'); ?> </span>
									</div>

									<div class="pic-smartwoo-select-items">
										<ul>
										<?php
											$args = array(
												'taxonomy'     => 'product_cat',
												'orderby'      => 'name',
												'show_count'   => 1,
												'pad_counts'   => 1,
												'hierarchical' => 1,
												'echo'         => 0
											);
											$acpluscats = get_categories( $args );
										?>
										<?php
											foreach( $acpluscats as $category ):
											    $cat_id = $category->cat_ID;
											    $checked = ( in_array($cat_id,(array)$pic_smartwoo_cats)? ' checked="checked"': "" );
											    echo'<li id="cat-'.$cat_id.'"><input type="checkbox" name="pic_smartwoo_cats[]" id="'.$cat_id.'" value="'.$cat_id.'"'.$checked.'> <label for="'.$cat_id.'">'.__( $category->cat_name, 'smart-product-showcase' ).'</label></li>';
											endforeach;
										?>
										</ul>
									</div>
								</div><!-- End Categories -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Product Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose your Product styles.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_themes" id="pic_smartwoo_themes" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '1' ); ?>><?php _e('Style 01', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '2' ); ?>><?php _e('Style 02', 'smart-product-showcase'); ?></option>
											<option value="3" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '3' ); ?>><?php _e('Style 03', 'smart-product-showcase'); ?></option>
											<option value="4" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '4' ); ?>><?php _e('Style 04 (Pro)', 'smart-product-showcase'); ?></option>
											<option value="5" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '5' ); ?>><?php _e('Style 05 (Pro)', 'smart-product-showcase'); ?></option>
											<option value="6" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '6' ); ?>><?php _e('Style 06 (Pro)', 'smart-product-showcase'); ?></option>
											<option value="7" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '7' ); ?>><?php _e('Style 07 (Pro)', 'smart-product-showcase'); ?></option>
											<option value="8" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '8' ); ?>><?php _e('Style 08 (Pro)', 'smart-product-showcase'); ?></option>
											<option value="9" <?php if ( isset ( $pic_smartwoo_themes ) ) selected( $pic_smartwoo_themes, '9' ); ?>><?php _e('Style 09 (Pro)', 'smart-product-showcase'); ?></option>
										</select>
										<span class="smart_manager_hint"><?php _e( 'To unlock all Styles,', 'smart-product-showcase' ); ?> <a href="https://pickelements.com/smartproductshowcase/" target="_blank"><?php _e( 'Upgrade To Pro!', 'smart-product-showcase' ); ?></a></span>
									</div>
								</div><!-- End Product Showcase Themes -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Product Layout', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product layout grid or slider. all options available under the grid & slider settings tab.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_product_type" id="pic_smartwoo_product_type" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_product_type ) ) selected( $pic_smartwoo_product_type, '1' ); ?>><?php _e('Grid', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_product_type ) ) selected( $pic_smartwoo_product_type, '2' ); ?>><?php _e('Slider', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Type -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Total Items Display', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase Total items you want to display. default: 12. if you do not want to show Pagination use (-1) ', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="pic_smartwoo_total_items" id="pic_smartwoo_total_items" maxlength="4" class="timezone_string" value="<?php  if($pic_smartwoo_total_items !=''){echo $pic_smartwoo_total_items; }else{ echo '12';} ?>">
										<span class="smart_manager_hint"><?php _e( 'To unlock Unlimited Products,', 'smart-product-showcase' ); ?> <a href="https://pickelements.com/smartproductshowcase/" target="_blank"><?php _e( 'Upgrade To Pro!', 'smart-product-showcase' ); ?></a></span>
									</div>
								</div><!-- End Product Showcase Grid Total Items Display -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Order By', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Order By: Date, Menu Order or Random.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_orderby" id="pic_smartwoo_orderby" class="timezone_string">
											<option value="date" <?php if ( isset ( $pic_smartwoo_orderby ) ) selected( $pic_smartwoo_orderby, 'date' ); ?>><?php _e('Publish Date', 'smart-product-showcase'); ?></option>
											<option value="title" <?php if ( isset ( $pic_smartwoo_orderby ) ) selected( $pic_smartwoo_orderby, 'title' ); ?>><?php _e('Title', 'smart-product-showcase'); ?></option>
											<option value="ID" <?php if ( isset ( $pic_smartwoo_orderby ) ) selected( $pic_smartwoo_orderby, 'ID' ); ?>><?php _e('ID', 'smart-product-showcase'); ?></option>
											<option value="author" <?php if ( isset ( $pic_smartwoo_orderby ) ) selected( $pic_smartwoo_orderby, 'author' ); ?>><?php _e('Author', 'smart-product-showcase'); ?></option>
											<option value="name" <?php if ( isset ( $pic_smartwoo_orderby ) ) selected( $pic_smartwoo_orderby, 'name' ); ?>><?php _e('Name', 'smart-product-showcase'); ?></option>
											<option value="menu_order" <?php if ( isset ( $pic_smartwoo_orderby ) ) selected( $pic_smartwoo_orderby, 'menu_order' ); ?>><?php _e('Order', 'smart-product-showcase'); ?></option>
											<option value="rand" <?php if ( isset ( $pic_smartwoo_orderby ) ) selected( $pic_smartwoo_orderby, 'rand' ); ?>><?php _e('Random', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Order By -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Order', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Order: Descending or Ascending', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_order" id="pic_smartwoo_order" class="timezone_string">
											<option value="DESC" <?php if ( isset ( $pic_smartwoo_order ) ) selected( $pic_smartwoo_order, 'DESC' ); ?>><?php _e('Descending (Z-A)', 'smart-product-showcase'); ?></option>
											<option value="ASC" <?php if ( isset ( $pic_smartwoo_order ) ) selected( $pic_smartwoo_order, 'ASC' ); ?>><?php _e('Ascending (A-Z)', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Order -->
							</div>
						</div>
					</div>
				</li>
				<!-- Tab 2  -->
				<li style="<?php if($pic_smartwoo_productshowcase_navs == 2){echo "display: block;";} else{ echo "display: none;"; }?>" class="box2 tab-box <?php if($pic_smartwoo_productshowcase_navs == 2){echo "active";}?>">

					<div class="option-box">
						<p class="option-title"><?php _e('General Settings','smart-product-showcase'); ?></p>
						<div class="wrap">
							<div class="pic-smartwoo-customize-area">
								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Product Title', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Show/Hide product showcase title. Select hide to disable product showcase title.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_title_hide" id="pic_smartwoo_title_hide" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_title_hide ) ) selected( $pic_smartwoo_title_hide, '1' ); ?>><?php _e('Show', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_title_hide ) ) selected( $pic_smartwoo_title_hide, '2' ); ?>><?php _e('Hide', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Title Text Transform -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Title Font Size', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase title font size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="pic_smartwoo_title_font_size" id="pic_smartwoo_title_font_size" maxlength="4" class="timezone_string" value="<?php  if($pic_smartwoo_title_font_size !=''){echo $pic_smartwoo_title_font_size; }else{ echo '18';} ?>">
									</div>
								</div><!-- End Product Showcase Title Font Size -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Title Font Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase title Text color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_title_color" id="pic_smartwoo_title_color" class="timezone_string" value="<?php  if($pic_smartwoo_title_color !=''){echo $pic_smartwoo_title_color; }else{ echo '#333333';} ?>">
									</div>
								</div><!-- End Product Showcase Title Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Title Hover Font Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase title hover text color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_hover_title_color" id="pic_smartwoo_hover_title_color" class="timezone_string" value="<?php  if($pic_smartwoo_hover_title_color !=''){echo $pic_smartwoo_hover_title_color; }else{ echo '#0d52ad';} ?>">
									</div>
								</div><!-- End Product Showcase Title Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Title Text Transform', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase title Text Transform.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_title_transform" id="pic_smartwoo_title_transform" class="timezone_string">
											<option value="unset" <?php if ( isset ( $pic_smartwoo_title_transform ) ) selected( $pic_smartwoo_title_transform, 'unset' ); ?>><?php _e('Default', 'smart-product-showcase'); ?></option>
											<option value="capitalize" <?php if ( isset ( $pic_smartwoo_title_transform ) ) selected( $pic_smartwoo_title_transform, 'capitalize' ); ?>><?php _e('Capitilize', 'smart-product-showcase'); ?></option>
											<option value="lowercase" <?php if ( isset ( $pic_smartwoo_title_transform ) ) selected( $pic_smartwoo_title_transform, 'lowercase' ); ?>><?php _e('Lowercase', 'smart-product-showcase'); ?></option>
											<option value="uppercase" <?php if ( isset ( $pic_smartwoo_title_transform ) ) selected( $pic_smartwoo_title_transform, 'uppercase' ); ?>><?php _e('Uppercase', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Title Text Transform -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Title Font Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase title Text Style.', 'smart-product-showcase'); ?> </span>
									</div>

									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_title_fontstyle" id="pic_smartwoo_title_fontstyle" class="timezone_string">
											<option value="normal" <?php if ( isset ( $pic_smartwoo_title_fontstyle ) ) selected( $pic_smartwoo_title_fontstyle, 'normal' ); ?>><?php _e('Normal', 'smart-product-showcase'); ?></option>
											<option value="italic" <?php if ( isset ( $pic_smartwoo_title_fontstyle ) ) selected( $pic_smartwoo_title_fontstyle, 'italic' ); ?>><?php _e('Italic', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Title Text Style -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Price Font Size', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Price Font Size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="pic_smartwoo_price_font_size" id="pic_smartwoo_price_font_size" maxlength="4" class="timezone_string" value="<?php if($pic_smartwoo_price_font_size !=''){echo $pic_smartwoo_price_font_size; }else{ echo '15';} ?>">
									</div>
								</div><!-- End Product Showcase Price Text Size -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Price Font Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Price Font Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_price_font_color" id="pic_smartwoo_price_font_color" class="timezone_string" value="<?php  if($pic_smartwoo_price_font_color !=''){echo $pic_smartwoo_price_font_color; }else{ echo '#333333';} ?>">
									</div>
								</div><!-- End Product Showcase Price Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Price Text Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Price Text Style.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_price_fontstyle" id="pic_smartwoo_price_fontstyle" class="timezone_string">
											<option value="normal" <?php if ( isset ( $pic_smartwoo_price_fontstyle ) ) selected( $pic_smartwoo_price_fontstyle, 'normal' ); ?>><?php _e('Normal', 'smart-product-showcase'); ?></option>
											<option value="italic" <?php if ( isset ( $pic_smartwoo_price_fontstyle ) ) selected( $pic_smartwoo_price_fontstyle, 'italic' ); ?>><?php _e('Italic', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Price Font Style -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Cart Button', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Show/Hide product showcase Cart Button. Select Hide to disable product showcase add to cart button.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_cartbutton_hide" id="pic_smartwoo_cartbutton_hide" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_cartbutton_hide ) ) selected( $pic_smartwoo_cartbutton_hide, '1' ); ?>><?php _e('Show', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_cartbutton_hide ) ) selected( $pic_smartwoo_cartbutton_hide, '2' ); ?>><?php _e('Hide', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Cart Button Hide -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Cart Button Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select product showcase Cart Button Style.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_cartbutton_style" id="pic_smartwoo_cartbutton_style" class="timezone_string">
											<option value="0" <?php if ( isset ( $pic_smartwoo_cartbutton_style ) ) selected( $pic_smartwoo_cartbutton_style, '0' ); ?>><?php _e('Default', 'smart-product-showcase'); ?></option>
											<option value="50" <?php if ( isset ( $pic_smartwoo_cartbutton_style ) ) selected( $pic_smartwoo_cartbutton_style, '50' ); ?>><?php _e('Round', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Cart Button Hide -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Font Size', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart Button Font Size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="pic_smartwoo_cart_font_size" id="pic_smartwoo_cart_font_size" maxlength="4" class="timezone_string" value="<?php if($pic_smartwoo_cart_font_size !=''){echo $pic_smartwoo_cart_font_size; }else{ echo '15';} ?>">
									</div>
								</div><!-- End Product Showcase Button Text Size -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Font Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart Button Font Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cart_color" id="pic_smartwoo_cart_color" class="timezone_string" value="<?php  if($pic_smartwoo_cart_color !=''){echo $pic_smartwoo_cart_color; }else{ echo '#333333';} ?>">
									</div>
								</div><!-- End Product Showcase Button Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Text Transform', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart Button Text Transform.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_cart_transform" id="pic_smartwoo_cart_transform" class="timezone_string">
											<option value="unset" <?php if ( isset ( $pic_smartwoo_cart_transform ) ) selected( $pic_smartwoo_cart_transform, 'unset' ); ?>><?php _e('Default', 'smart-product-showcase'); ?></option>
											<option value="capitalize" <?php if ( isset ( $pic_smartwoo_cart_transform ) ) selected( $pic_smartwoo_cart_transform, 'capitalize' ); ?>><?php _e('Capitilize', 'smart-product-showcase'); ?></option>
											<option value="lowercase" <?php if ( isset ( $pic_smartwoo_cart_transform ) ) selected( $pic_smartwoo_cart_transform, 'lowercase' ); ?>><?php _e('Lowercase', 'smart-product-showcase'); ?></option>
											<option value="uppercase" <?php if ( isset ( $pic_smartwoo_cart_transform ) ) selected( $pic_smartwoo_cart_transform, 'uppercase' ); ?>><?php _e('Uppercase', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Button Text Transform -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Text Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart Button Text Style.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_cart_fontstyle" id="pic_smartwoo_cart_fontstyle" class="timezone_string">
											<option value="normal" <?php if ( isset ( $pic_smartwoo_cart_fontstyle ) ) selected( $pic_smartwoo_cart_fontstyle, 'normal' ); ?>><?php _e('Normal', 'smart-product-showcase'); ?></option>
											<option value="italic" <?php if ( isset ( $pic_smartwoo_cart_fontstyle ) ) selected( $pic_smartwoo_cart_fontstyle, 'italic' ); ?>><?php _e('Italic', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Button Font Style -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button BG Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart button background color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cart_bg_color" id="pic_smartwoo_cart_bg_color" class="timezone_string" value="<?php  if($pic_smartwoo_cart_bg_color !=''){echo $pic_smartwoo_cart_bg_color; }else{ echo '#ffffff';} ?>">
									</div>
								</div><!-- End Product Showcase Button BG Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Border Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart button background color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cart_border_color" id="pic_smartwoo_cart_border_color" class="timezone_string" value="<?php  if($pic_smartwoo_cart_border_color !=''){echo $pic_smartwoo_cart_border_color; }else{ echo '#ddd';} ?>">
									</div>
								</div><!-- End Product Showcase Button Border Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Hover Font Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart Button Hover Font Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cart_htitle_color" id="pic_smartwoo_cart_htitle_color" class="timezone_string" value="<?php  if($pic_smartwoo_cart_htitle_color !=''){echo $pic_smartwoo_cart_htitle_color; }else{ echo '#ffffff';} ?>">
									</div>
								</div><!-- End Product Showcase Button Hover Font Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Hover BG Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart Button Hover background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cart_hbg_color" id="pic_smartwoo_cart_hbg_color" class="timezone_string" value="<?php  if($pic_smartwoo_cart_hbg_color !=''){echo $pic_smartwoo_cart_hbg_color; }else{ echo '#cb8161';} ?>">
									</div>
								</div><!-- End Product Showcase Button Hover BG Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Button Hover Border Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Cart Button Hover border Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cart_hborder_color" id="pic_smartwoo_cart_hborder_color" class="timezone_string" value="<?php  if($pic_smartwoo_cart_hborder_color !=''){echo $pic_smartwoo_cart_hborder_color; }else{ echo '#dddddd';} ?>">
									</div>
								</div><!-- End Product Showcase Buttton Hover Border Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Quick View', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Show/Hide product showcase quick view button.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_quickview_hide" id="pic_smartwoo_quickview_hide" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_quickview_hide ) ) selected( $pic_smartwoo_quickview_hide, '1' ); ?>><?php _e('Show', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_quickview_hide ) ) selected( $pic_smartwoo_quickview_hide, '2' ); ?>><?php _e('Hide', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Quick View -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Quick View Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select product showcase quick view style.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_quickview_style" id="pic_smartwoo_quickview_style" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_quickview_style ) ) selected( $pic_smartwoo_quickview_style, '1' ); ?>><?php _e('Style 1', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_quickview_style ) ) selected( $pic_smartwoo_quickview_style, '2' ); ?>><?php _e('Style 2', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Quick View Style -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Quick View BG Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Quick View Icon Background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_quick_view_color" id="pic_smartwoo_quick_view_color" class="timezone_string" value="<?php  if($pic_smartwoo_quick_view_color !=''){echo $pic_smartwoo_quick_view_color; }else{ echo '#dddddd';} ?>">
									</div>
								</div><!-- End Product Showcase Quick View Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Quick View Icon Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Quick View Icon Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_quick_icon_color" id="pic_smartwoo_quick_icon_color" class="timezone_string" value="<?php  if($pic_smartwoo_quick_icon_color !=''){echo $pic_smartwoo_quick_icon_color; }else{ echo '#000000';} ?>">
									</div>
								</div><!-- End Product Showcase Quick View Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Quick View Hover BG Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Quick View Icon Hover Background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_quick_hview_color" id="pic_smartwoo_quick_hview_color" class="timezone_string" value="<?php  if($pic_smartwoo_quick_hview_color !=''){echo $pic_smartwoo_quick_hview_color; }else{ echo '#cb8161';} ?>">
									</div>
								</div><!-- End Product Showcase Quick View Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Quick View Hover Icon Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Quick View Icon Hover Icon Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_quick_hicon_color" id="pic_smartwoo_quick_hicon_color" class="timezone_string" value="<?php  if($pic_smartwoo_quick_hicon_color !=''){echo $pic_smartwoo_quick_hicon_color; }else{ echo '#fff';} ?>">
									</div>
								</div><!-- End Product Showcase Quick View Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Wishlist Button', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Show/Hide product showcase wishlist button.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_wishlist_hide" id="pic_smartwoo_wishlist_hide" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_wishlist_hide ) ) selected( $pic_smartwoo_wishlist_hide, '1' ); ?>><?php _e('Show', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_wishlist_hide ) ) selected( $pic_smartwoo_wishlist_hide, '2' ); ?>><?php _e('Hide', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Quick View -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Wishlist BG Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Wishlist Icon Background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_wishlist_bg_color" id="pic_smartwoo_wishlist_bg_color" class="timezone_string" value="<?php  if($pic_smartwoo_wishlist_bg_color !=''){echo $pic_smartwoo_wishlist_bg_color; }else{ echo '#dddddd';} ?>">
									</div>
								</div><!-- End Product Showcase Wishlist Background Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Wishlist Icon Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Wishlist Icon Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_wishlist_icon_color" id="pic_smartwoo_wishlist_icon_color" class="timezone_string" value="<?php  if($pic_smartwoo_wishlist_icon_color !=''){echo $pic_smartwoo_wishlist_icon_color; }else{ echo '#000000';} ?>">
									</div>
								</div><!-- End Product Showcase Wishlist Icon Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Wishlist Hover BG Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Wishlist Icon Hover Background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_wishlist_hbg_color" id="pic_smartwoo_wishlist_hbg_color" class="timezone_string" value="<?php  if($pic_smartwoo_wishlist_hbg_color !=''){echo $pic_smartwoo_wishlist_hbg_color; }else{ echo '#cb8161';} ?>">
									</div>
								</div><!-- End Product Showcase Wishlist Background Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Wishlist Icon Hover Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Wishlist Icon Hover Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_wishlist_hicon_color" id="pic_smartwoo_wishlist_hicon_color" class="timezone_string" value="<?php  if($pic_smartwoo_wishlist_hicon_color !=''){echo $pic_smartwoo_wishlist_hicon_color; }else{ echo '#ffffff';} ?>">
									</div>
								</div><!-- End Product Showcase Wishlist Icon Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Wishlist Icon Active Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Wishlist Icon Active Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_wishlist_active_color" id="pic_smartwoo_wishlist_active_color" class="timezone_string" value="<?php  if($pic_smartwoo_wishlist_active_color !=''){echo $pic_smartwoo_wishlist_active_color; }else{ echo '#ffffff';} ?>">
									</div>
								</div><!-- End Product Showcase Wishlist Icon Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Sale! Ribbon', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Show/Hide product showcase sale! ribbon.', 'smart-product-showcase'); ?> </span>
									</div>

									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_saleribbon_hide" id="pic_smartwoo_saleribbon_hide" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_saleribbon_hide ) ) selected( $pic_smartwoo_saleribbon_hide, '1' ); ?>><?php _e('Show', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_saleribbon_hide ) ) selected( $pic_smartwoo_saleribbon_hide, '2' ); ?>><?php _e('Hide', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Ribbon -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Sale! Ribbon Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select product showcase sale! ribbon Style.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_saleribbon_style" id="pic_smartwoo_saleribbon_style" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_saleribbon_style ) ) selected( $pic_smartwoo_saleribbon_style, '1' ); ?>><?php _e('Style 1', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_saleribbon_style ) ) selected( $pic_smartwoo_saleribbon_style, '2' ); ?>><?php _e('Style 2', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Ribbon Style -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Sale! Ribbon Text', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Insert product showcase sale! ribbon text.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_saleribbon_text" id="pic_smartwoo_saleribbon_text" class="timezone_string" value="<?php  if($pic_smartwoo_saleribbon_text !=''){echo $pic_smartwoo_saleribbon_text; }else{ echo 'Sale!';} ?>">
									</div>
								</div><!-- End Product Showcase Ribbon Text -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Ribbon Text Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Ribbon Text color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_saleribbon_text_color" id="pic_smartwoo_saleribbon_text_color" class="timezone_string" value="<?php  if($pic_smartwoo_saleribbon_text_color !=''){echo $pic_smartwoo_saleribbon_text_color; }else{ echo '#ffffff';} ?>">
									</div>
								</div><!-- End Product Showcase Ribbon Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Ribbon Background Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Ribbon Background color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_saleribbon_bg_color" id="pic_smartwoo_saleribbon_bg_color" class="timezone_string" value="<?php  if($pic_smartwoo_saleribbon_bg_color !=''){echo $pic_smartwoo_saleribbon_bg_color; }else{ echo '#ff0000';} ?>">
									</div>
								</div><!-- End Product Showcase Ribbon BG Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Stock Out Ribbon', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Show/Hide product showcase Stock Out ribbon.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_salestock_hide" id="pic_smartwoo_salestock_hide" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_salestock_hide ) ) selected( $pic_smartwoo_salestock_hide, '1' ); ?>><?php _e('Show', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_salestock_hide ) ) selected( $pic_smartwoo_salestock_hide, '2' ); ?>><?php _e('Hide', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Ribbon -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Stock Out Ribbon Text', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Insert product showcase Stock Out ribbon text.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_salestock_text" id="pic_smartwoo_salestock_text" class="timezone_string" value="<?php  if($pic_smartwoo_salestock_text !=''){echo $pic_smartwoo_salestock_text; }else{ echo 'out of stock';} ?>">
									</div>
								</div><!-- End Product Showcase Ribbon Text -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Stock Out Ribbon Text Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Stock Out Ribbon Text color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_salestock_text_color" id="pic_smartwoo_salestock_text_color" class="timezone_string" value="<?php  if($pic_smartwoo_salestock_text_color !=''){echo $pic_smartwoo_salestock_text_color; }else{ echo '#ffffff';} ?>">
									</div>
								</div><!-- End Product Showcase Ribbon Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Stock Out Ribbon Background Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Stock Out Ribbon Background color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_salestock_bg_color" id="pic_smartwoo_salestock_bg_color" class="timezone_string" value="<?php  if($pic_smartwoo_salestock_bg_color !=''){echo $pic_smartwoo_salestock_bg_color; }else{ echo '#ff0000';} ?>">
									</div>
								</div><!-- End Product Showcase Ribbon BG Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Rating Icons', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Show/Hide product showcase rating icon. Select hide to disable product showcase rating icons.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_ratingicons_hide" id="pic_smartwoo_ratingicons_hide" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_ratingicons_hide ) ) selected( $pic_smartwoo_ratingicons_hide, '1' ); ?>><?php _e('Show', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_ratingicons_hide ) ) selected( $pic_smartwoo_ratingicons_hide, '2' ); ?>><?php _e('Hide', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Hide Rating icons -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Rating Display', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase rating display option.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_rating_display" id="pic_smartwoo_rating_display" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_rating_display ) ) selected( $pic_smartwoo_rating_display, '1' ); ?>><?php _e('Default', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_rating_display ) ) selected( $pic_smartwoo_rating_display, '2' ); ?>><?php _e('Only Rating', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Hide Rating icons -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Rating Icon Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase rating icon color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_ratings_icon_color" id="pic_smartwoo_ratings_icon_color" class="timezone_string" value="<?php  if($pic_smartwoo_ratings_icon_color !=''){echo $pic_smartwoo_ratings_icon_color; }else{ echo '#ffb300';} ?>">
									</div>
								</div><!-- End Product Showcase Rating Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Rating Icon Size', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase rating icon size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="pic_smartwoo_ratings_icon_size" id="pic_smartwoo_ratings_icon_size" maxlength="4" class="timezone_string" value="<?php if($pic_smartwoo_ratings_icon_size !=''){echo $pic_smartwoo_ratings_icon_size; }else{ echo '15';} ?>">
									</div>
								</div><!-- End Product Showcase Rating Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Categories Display', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Categories display option.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_cat_display" id="pic_smartwoo_cat_display" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_cat_display ) ) selected( $pic_smartwoo_cat_display, '1' ); ?>><?php _e('Yes', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_cat_display ) ) selected( $pic_smartwoo_cat_display, '2' ); ?>><?php _e('No', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Hide Categories -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Categories Text Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Categories text color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cat_text_color" id="pic_smartwoo_cat_text_color" class="timezone_string" value="<?php  if($pic_smartwoo_cat_text_color !=''){echo $pic_smartwoo_cat_text_color; }else{ echo '#939393';} ?>">
									</div>
								</div><!-- End Product Showcase Categories Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Categories Text Hover Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Categories text hover color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_cat_hover_color" id="pic_smartwoo_cat_hover_color" class="timezone_string" value="<?php  if($pic_smartwoo_cat_hover_color !=''){echo $pic_smartwoo_cat_hover_color; }else{ echo '#0d52ad';} ?>">
									</div>
								</div><!-- End Product Showcase Categories Text Hover Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Categories Font Size', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Categories font size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="pic_smartwoo_cat_text_size" id="pic_smartwoo_cat_text_size" maxlength="4" class="timezone_string" value="<?php if($pic_smartwoo_cat_text_size !=''){echo $pic_smartwoo_cat_text_size; }else{ echo '15';} ?>">
									</div>
								</div><!-- End Product Showcase Categories Font Size -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Background Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase item background color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_items_bgcolors" id="pic_smartwoo_items_bgcolors" class="timezone_string" value="<?php  if($pic_smartwoo_items_bgcolors !=''){echo $pic_smartwoo_items_bgcolors; }else{ echo '#f3f3f3';} ?>">
									</div>
								</div><!-- End Product Showcase Item Background Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Border Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase Items Border Style.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_border_style" id="pic_smartwoo_border_style" class="timezone_string">
											<option value="solid" <?php if ( isset ( $pic_smartwoo_border_style ) ) selected( $pic_smartwoo_border_style, 'solid' ); ?>><?php _e('Solid', 'smart-product-showcase'); ?></option>
											<option value="dotted" <?php if ( isset ( $pic_smartwoo_border_style ) ) selected( $pic_smartwoo_border_style, 'dotted' ); ?>><?php _e('Dotted', 'smart-product-showcase'); ?></option>
											<option value="dashed" <?php if ( isset ( $pic_smartwoo_border_style ) ) selected( $pic_smartwoo_border_style, 'dashed' ); ?>><?php _e('Dashed', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Hide Categories -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Border Size', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase item border size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="pic_smartwoo_items_border_size" id="pic_smartwoo_items_border_size" maxlength="4" class="timezone_string" value="<?php if($pic_smartwoo_items_border_size !=''){echo $pic_smartwoo_items_border_size; }else{ echo '1';} ?>">
									</div>
								</div><!-- End Product Showcase Content Text Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Border Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase item border color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_items_border_color" id="pic_smartwoo_items_border_color" class="timezone_string" value="<?php  if($pic_smartwoo_items_border_color !=''){echo $pic_smartwoo_items_border_color; }else{ echo '#dddddd';} ?>">
									</div>
								</div><!-- End Product Showcase Items Border Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Border Hover Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose product showcase item border hover color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_items_border_hcolor" id="pic_smartwoo_items_border_hcolor" class="timezone_string" value="<?php  if($pic_smartwoo_items_border_hcolor !=''){echo $pic_smartwoo_items_border_hcolor; }else{ echo '#dddddd';} ?>">
									</div>
								</div><!-- End Product Showcase Items Border Hover Color -->
							</div>
						</div>
					</div>
				</li>

				<!-- Tab 4  -->
				<li style="<?php if($pic_smartwoo_productshowcase_navs == 3){echo "display: block;";} else{ echo "display: none;"; }?>" class="box3 tab-box <?php if($pic_smartwoo_productshowcase_navs == 3){echo "active";}?>">

					<div class="option-box" id="test01">
						<p class="option-title"><?php _e('Grid Settings','smart-product-showcase'); ?></p>

						<div class="wrap">
							<div class="pic-smartwoo-customize-area">
								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Grid Type', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase grid type default or filterable. default: Default Grid', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_grid_type" id="pic_smartwoo_grid_type" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_grid_type ) ) selected( $pic_smartwoo_grid_type, '1' ); ?>><?php _e('Default Grid', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_grid_type ) ) selected( $pic_smartwoo_grid_type, '2' ); ?>><?php _e('Filterable Grid', 'smart-product-showcase'); ?></option>
										</select>
										<span class="smart_manager_hint"><?php _e( 'To unlock all Styles,', 'smart-product-showcase' ); ?> <a href="https://pickelements.com/smartproductshowcase/" target="_blank"><?php _e( 'Upgrade To Pro!', 'smart-product-showcase' ); ?></a></span>
									</div>
								</div><!-- End Product Showcase Grid Select Column -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Select Grid Column', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Set number of column(s) for different devices for responsive view.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
						                <div class="pic-device-columns">
						                    <!-- Desktop Columns -->
						                    <label for="pic_smartwoo_columns" class="tp-device-label">
						                        <span class="dashicons dashicons-desktop"></span>
						                        <input type="number" min="1" max="6" name="pic_smartwoo_columns" id="pic_smartwoo_columns" value="<?php echo esc_attr($pic_smartwoo_columns); ?>">
						                    </label>

						                    <!-- Laptop Columns -->
						                    <label for="pic_laptop_columns" class="tp-device-label">
						                        <span class="dashicons dashicons-laptop"></span>
						                        <input type="number" min="1" max="6" name="pic_laptop_columns" id="pic_laptop_columns" value="<?php echo esc_attr($pic_laptop_columns); ?>">
						                    </label>

						                    <!-- Tablet Columns -->
						                    <label for="pic_tablet_columns" class="tp-device-label">
						                        <span class="dashicons dashicons-tablet"></span>
						                        <input type="number" min="1" max="6" name="pic_tablet_columns" id="pic_tablet_columns" value="<?php echo esc_attr($pic_tablet_columns); ?>">
						                    </label>

						                    <!-- Mobile Columns -->
						                    <label for="pic_mobile_columns" class="tp-device-label">
						                        <span class="dashicons dashicons-smartphone"></span>
						                        <input type="number" min="1" max="6" name="pic_mobile_columns" id="pic_mobile_columns" value="<?php echo esc_attr($pic_mobile_columns); ?>">
						                    </label>
						                </div>

									</div>
								</div><!-- End Product Showcase Grid Select Column -->

								<div class="hide-filter-style" id="type1" style="<?php if( $pic_smartwoo_grid_type == 1 ){	echo "display:none;"; } ?>">
									<div class="pic-smartwoo-customize-inner">
										<div class="pic-smartwoo-heading-area">
											<span class="sub-heading"><?php _e('Filter Menu Position', 'smart-product-showcase'); ?></span>
											<span class="sub-description"><?php _e('Select Product Showcase Filter Menu Position. default Position: Center', 'smart-product-showcase'); ?> </span>
										</div>
										<div class="pic-smartwoo-select-items">
											<select name="pic_smartwoo_filter_menu_position" id="pic_smartwoo_filter_menu_position" class="timezone_string">
												<option value="center" <?php if ( isset ( $pic_smartwoo_filter_menu_position ) ) selected( $pic_smartwoo_filter_menu_position, 'center' ); ?>><?php _e('Center', 'smart-product-showcase'); ?></option>
												<option value="left" <?php if ( isset ( $pic_smartwoo_filter_menu_position ) ) selected( $pic_smartwoo_filter_menu_position, 'left' ); ?>><?php _e('Left', 'smart-product-showcase'); ?></option>
												<option value="right" <?php if ( isset ( $pic_smartwoo_filter_menu_position ) ) selected( $pic_smartwoo_filter_menu_position, 'right' ); ?>><?php _e('Right', 'smart-product-showcase'); ?></option>
											</select>
										</div>
									</div><!-- End Product Showcase Grid Filter Menu Position -->
										
									<div class="pic-smartwoo-customize-inner">
										<div class="pic-smartwoo-heading-area">
											<span class="sub-heading"><?php _e('Filter Menu Style', 'smart-product-showcase'); ?></span>
											<span class="sub-description"><?php _e('Select Product Showcase Filter Menu Style Square or Round', 'smart-product-showcase'); ?> </span>
										</div>
										<div class="pic-smartwoo-select-items">
											<select name="pic_smartwoo_filter_menu_style" id="pic_smartwoo_filter_menu_style" class="timezone_string">
												<option value="0" <?php if ( isset ( $pic_smartwoo_filter_menu_style ) ) selected( $pic_smartwoo_filter_menu_style, '0' ); ?>><?php _e('Default', 'smart-product-showcase'); ?></option>
												<option value="50" <?php if ( isset ( $pic_smartwoo_filter_menu_style ) ) selected( $pic_smartwoo_filter_menu_style, '50' ); ?>><?php _e('Round', 'smart-product-showcase'); ?></option>
											</select>
										</div>
									</div><!-- End Product Showcase Grid Filter Menu Style -->
										
									<div class="pic-smartwoo-customize-inner">
										<div class="pic-smartwoo-heading-area">
											<span class="sub-heading"><?php _e('Menu Text Color', 'smart-product-showcase'); ?></span>
											<span class="sub-description"><?php _e('Choose Product Showcase Filter Menu Text Color. default Color: #000', 'smart-product-showcase'); ?> </span>
										</div>
										<div class="pic-smartwoo-select-items">
											<input type="text" name="pic_smartwoo_filter_menu_color" id="pic_smartwoo_filter_menu_color" class="timezone_string" value="<?php  if($pic_smartwoo_filter_menu_color !=''){echo $pic_smartwoo_filter_menu_color; }else{ echo '#000';} ?>">
										</div>
									</div><!-- End Product Showcase Grid Menu Text Color -->
										
									<div class="pic-smartwoo-customize-inner">
										<div class="pic-smartwoo-heading-area">
											<span class="sub-heading"><?php _e('Menu Background Color', 'smart-product-showcase'); ?></span>
											<span class="sub-description"><?php _e('Choose Product Showcase Filter Menu Background Color. default Color: #f8f8f8', 'smart-product-showcase'); ?> </span>
										</div>
										<div class="pic-smartwoo-select-items">
											<input type="text" name="pic_smartwoo_filter_menu_bgcolor" id="pic_smartwoo_filter_menu_bgcolor" class="timezone_string" value="<?php  if($pic_smartwoo_filter_menu_bgcolor !=''){echo $pic_smartwoo_filter_menu_bgcolor; }else{ echo '#f8f8f8';} ?>">
										</div>
									</div><!-- End Product Showcase Grid Menu Hover Bg Color -->
										
									<div class="pic-smartwoo-customize-inner">
										<div class="pic-smartwoo-heading-area">
											<span class="sub-heading"><?php _e('Menu Hover Color', 'smart-product-showcase'); ?></span>
											<span class="sub-description"><?php _e('Choose Product Showcase Filter Menu Hover Color. default Color: #fff', 'smart-product-showcase'); ?> </span>
										</div>
										<div class="pic-smartwoo-select-items">
											<input type="text" name="pic_smartwoo_filter_menu_hovercolor" id="pic_smartwoo_filter_menu_hovercolor" class="timezone_string" value="<?php  if($pic_smartwoo_filter_menu_hovercolor !=''){echo $pic_smartwoo_filter_menu_hovercolor; }else{ echo '#fff';} ?>">
										</div>
									</div><!-- End Product Showcase Grid Menu Hover Bg Color -->
										
									<div class="pic-smartwoo-customize-inner extra-border">
										<div class="pic-smartwoo-heading-area">
											<span class="sub-heading"><?php _e('Menu Hover Bg Color', 'smart-product-showcase'); ?></span>
											<span class="sub-description"><?php _e('Choose Product Showcase filter menu hover Background color. default Color: #cb8161', 'smart-product-showcase'); ?> </span>
										</div>
										<div class="pic-smartwoo-select-items">
											<input type="text" name="pic_smartwoo_filter_menubg_hovercolor" id="pic_smartwoo_filter_menubg_hovercolor" class="timezone_string" value="<?php  if($pic_smartwoo_filter_menubg_hovercolor !=''){echo $pic_smartwoo_filter_menubg_hovercolor; }else{ echo '#cb8161';} ?>">
										</div>
									</div><!-- End Product Showcase Grid Menu Hover Bg Color -->
								</div>
							</div>
						</div>
					</div>

					<!-- Start Tab Two -->
					<div class="option-box" id="test02">
						<p class="option-title"><?php _e('Slider Settings','smart-product-showcase'); ?></p>
						<div class="wrap">
							<div class="pic-smartwoo-customize-area">
								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Autoplay', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase Autoplay options.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="autoplay" id="autoplay" class="timezone_string">
											<option value="true" <?php if ( isset ( $autoplay ) ) selected( $autoplay, 'true' ); ?>><?php _e('Yes', 'smart-product-showcase'); ?></option>
											<option value="false" <?php if ( isset ( $autoplay ) ) selected( $autoplay, 'false' ); ?>><?php _e('No', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Autoplay -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Auto Height Mode', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase Auto Height Mode.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="autoheight" id="autoheight" class="timezone_string">
											<option value="true" <?php if ( isset ( $autoheight ) ) selected( $autoheight, 'true' ); ?>><?php _e('Yes', 'cppostslider'); ?></option>
											<option value="false" <?php if ( isset ( $autoheight ) ) selected( $autoheight, 'false' ); ?>><?php _e('No', 'cppostslider'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Auto Height Mode -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Slide Delay', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase slide delay speed.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="autoplay_speed" id="autoplay_speed" maxlength="4" class="timezone_string" required value="<?php  if($autoplay_speed !=''){echo $autoplay_speed; }else{ echo '1500';} ?>">
									</div>
								</div><!-- End Product Showcase Slider Slide Delay -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Stop Hover', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase Stop Hover Mode.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="stop_hover" id="stop_hover" class="timezone_string">
											<option value="true" <?php if ( isset ( $stop_hover ) ) selected( $stop_hover, 'true' ); ?>><?php _e('True', 'smart-product-showcase'); ?></option>	
											<option value="false" <?php if ( isset ( $stop_hover ) ) selected( $stop_hover, 'false' ); ?>><?php _e('False', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Stop Hover -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Autoplay Time Out (Sec)', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Autoplay time out (Sec).', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="autoplaytimeout" id="autoplaytimeout" class="timezone_string">
											<option value="1000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '1000' ); ?>><?php _e('1', 'smart-product-showcase'); ?></option>
											<option value="2000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '2000' ); ?>><?php _e('2 ', 'smart-product-showcase'); ?></option>
											<option value="3000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '3000' ); ?>><?php _e('3 ', 'smart-product-showcase'); ?></option>
											<option value="4000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '4000' ); ?>><?php _e('4 ', 'smart-product-showcase'); ?></option>
											<option value="5000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '5000' ); ?>><?php _e('5 ', 'smart-product-showcase'); ?></option>
											<option value="6000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '6000' ); ?>><?php _e('6 ', 'smart-product-showcase'); ?></option>
											<option value="7000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '7000' ); ?>><?php _e('7 ', 'smart-product-showcase'); ?></option>
											<option value="8000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '8000' ); ?>><?php _e('8 ', 'smart-product-showcase'); ?></option>
											<option value="9000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '9000' ); ?>><?php _e('9 ', 'smart-product-showcase'); ?></option>
											<option value="10000" <?php if ( isset ( $autoplaytimeout ) ) selected( $autoplaytimeout, '10000' ); ?>><?php _e('10', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Autoplay Time Out (Sec) -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items No', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase total item display per slide.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="item_no" id="item_no" class="timezone_string">
											<option value="1" <?php if ( isset ( $item_no ) )  selected( $item_no, '1' ); ?>><?php _e('1', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $item_no ) )  selected( $item_no, '2' ); ?>><?php _e('2', 'smart-product-showcase'); ?></option>
											<option value="3" <?php if ( isset ( $item_no ) )  selected( $item_no, '3' ); ?>><?php _e('3', 'smart-product-showcase'); ?></option>
											<option value="4" <?php if ( isset ( $item_no ) )  selected( $item_no, '4' ); ?>><?php _e('4', 'smart-product-showcase'); ?></option>
											<option value="5" <?php if ( isset ( $item_no ) )  selected( $item_no, '5' ); ?>><?php _e('5 ', 'smart-product-showcase'); ?></option>
											<option value="6" <?php if ( isset ( $item_no ) )  selected( $item_no, '6' ); ?>><?php _e('6 ', 'smart-product-showcase'); ?></option>
											<option value="7" <?php if ( isset ( $item_no ) )  selected( $item_no, '7' ); ?>><?php _e('7 ', 'smart-product-showcase'); ?></option>
											<option value="8" <?php if ( isset ( $item_no ) )  selected( $item_no, '8' ); ?>><?php _e('8 ', 'smart-product-showcase'); ?></option>
											<option value="9" <?php if ( isset ( $item_no ) )  selected( $item_no, '9' ); ?>><?php _e('9 ', 'smart-product-showcase'); ?></option>
											<option value="10" <?php if ( isset ( $item_no ) ) selected( $item_no, '10' ); ?>><?php _e('10 ', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Items No -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Desktop', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase total items display on desktop.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="itemsdesktop" id="itemsdesktop" class="timezone_string">
											<option value="3" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '3' ); ?>><?php _e('3', 'smart-product-showcase'); ?></option>
											<option value="1" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '1' ); ?>><?php _e('1', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '2' ); ?>><?php _e('2', 'smart-product-showcase'); ?></option>
											<option value="4" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '4' ); ?>><?php _e('4', 'smart-product-showcase'); ?></option>
											<option value="5" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '5' ); ?>><?php _e('5', 'smart-product-showcase'); ?></option>
											<option value="6" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '6' ); ?>><?php _e('6', 'smart-product-showcase'); ?></option>
											<option value="7" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '7' ); ?>><?php _e('7', 'smart-product-showcase'); ?></option>
											<option value="8" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '8' ); ?>><?php _e('8', 'smart-product-showcase'); ?></option>
											<option value="9" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '9' ); ?>><?php _e('9', 'smart-product-showcase'); ?></option>
											<option value="10" <?php if ( isset ( $itemsdesktop ) ) selected( $itemsdesktop, '10' ); ?>><?php _e('10', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Items Desktop -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Desktop Small', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase total items display on desktop small.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="itemsdesktopsmall" id="itemsdesktopsmall" class="timezone_string">
											<option value="1" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '1' ); ?>><?php _e('1', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '2' ); ?>><?php _e('2', 'smart-product-showcase'); ?></option>
											<option value="3" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '3' ); ?>><?php _e('3', 'smart-product-showcase'); ?></option>
											<option value="4" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '4' ); ?>><?php _e('4', 'smart-product-showcase'); ?></option>
											<option value="5" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '5' ); ?>><?php _e('5', 'smart-product-showcase'); ?></option>
											<option value="6" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '6' ); ?>><?php _e('6', 'smart-product-showcase'); ?></option>
											<option value="7" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '7' ); ?>><?php _e('7', 'smart-product-showcase'); ?></option>
											<option value="8" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '8' ); ?>><?php _e('8', 'smart-product-showcase'); ?></option>
											<option value="9" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '9' ); ?>><?php _e('9', 'smart-product-showcase'); ?></option>
											<option value="10" <?php if ( isset ( $itemsdesktopsmall ) ) selected( $itemsdesktopsmall, '10' ); ?>><?php _e('10', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Items Desktop Small -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Items Mobile', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase total items display on Mobile.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="itemsmobile" id="itemsmobile" class="timezone_string">
											<option value="1" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '1' ); ?>><?php _e('1', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '2' ); ?>><?php _e('2', 'smart-product-showcase'); ?></option>
											<option value="3" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '3' ); ?>><?php _e('3', 'smart-product-showcase'); ?></option>
											<option value="4" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '4' ); ?>><?php _e('4', 'smart-product-showcase'); ?></option>
											<option value="5" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '5' ); ?>><?php _e('5', 'smart-product-showcase'); ?></option>
											<option value="6" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '6' ); ?>><?php _e('6', 'smart-product-showcase'); ?></option>
											<option value="7" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '7' ); ?>><?php _e('7', 'smart-product-showcase'); ?></option>
											<option value="8" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '8' ); ?>><?php _e('8', 'smart-product-showcase'); ?></option>
											<option value="9" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '9' ); ?>><?php _e('9', 'smart-product-showcase'); ?></option>
											<option value="10" <?php if ( isset ( $itemsmobile ) ) selected( $itemsmobile, '10' ); ?>><?php _e('10', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Items Mobile -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Loop', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase items loop.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="loop" id="loop" class="timezone_string">
											<option value="true" <?php if ( isset ( $loop ) ) selected( $loop, 'true' ); ?>><?php _e('Yes', 'smart-product-showcase'); ?></option>
											<option value="false" <?php if ( isset ( $loop ) ) selected( $loop, 'false' ); ?>><?php _e('No', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Loop -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Margin', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase items margin size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="number" name="margin" id="margin" maxlength="3" class="timezone_string" value="<?php if($margin !=''){echo $margin;} else{ echo '10'; } ?>" value="0">
									</div>
								</div><!-- End Product Showcase Slider Margin -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Navigation', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase Navigation Mode.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="navigation" id="navigation" class="timezone_string">
											<option value="true" <?php if ( isset ( $navigation ) ) selected( $navigation, 'true' ); ?>><?php _e('Yes', 'smart-product-showcase'); ?></option>
											<option value="false" <?php if ( isset ( $navigation ) ) selected( $navigation, 'false' ); ?>><?php _e('No', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Navigation -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Navigation Position', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Select Product Showcase Navigation Position.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_navigation_position" id="pic_smartwoo_navigation_position" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_navigation_position ) ) selected( $pic_smartwoo_navigation_position, '1' ); ?>><?php _e('Top Right', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_navigation_position ) ) selected( $pic_smartwoo_navigation_position, '2' ); ?>><?php _e('Top Left', 'smart-product-showcase'); ?></option>
											<option value="3" <?php if ( isset ( $pic_smartwoo_navigation_position ) ) selected( $pic_smartwoo_navigation_position, '3' ); ?>><?php _e('Centred', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Navigation Position -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Navigation Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Navigation text color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_navtextcolors" id="pic_smartwoo_navtextcolors" class="timezone_string" value="<?php  if($pic_smartwoo_navtextcolors !=''){echo $pic_smartwoo_navtextcolors; }else{ echo '#000000';} ?>">
									</div>
								</div><!-- End Product Showcase Slider Navigation Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Navigation Hover Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Navigation Hover Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_navtextcolors_hover" id="pic_smartwoo_navtextcolors_hover" class="timezone_string" value="<?php  if($pic_smartwoo_navtextcolors_hover !=''){echo $pic_smartwoo_navtextcolors_hover; }else{ echo '#ffffff';} ?>">
									</div>
								</div><!-- End Product Showcase Slider Navigation Hover Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Navigation Background Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Navigation Background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_navbgcolors" id="pic_smartwoo_navbgcolors" class="timezone_string" value="<?php  if($pic_smartwoo_navbgcolors !=''){echo $pic_smartwoo_navbgcolors; }else{ echo '#f3f3f3';} ?>">
									</div>
								</div><!-- End Product Showcase Slider Navigation Background Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Navigation Hover Background Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Navigation Hover Background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_navbghovercolors" id="pic_smartwoo_navbghovercolors" class="timezone_string" value="<?php  if($pic_smartwoo_navbghovercolors !=''){echo $pic_smartwoo_navbghovercolors; }else{ echo '#869791';} ?>">
									</div>
								</div><!-- End Product Showcase Slider Navigation Hover Background Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Pagination', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Enable or Disable.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pagination" id="pagination" class="timezone_string">
											<option value="true" <?php if ( isset ( $pagination ) ) selected( $pagination, 'true' ); ?>><?php _e('Yes', 'smart-product-showcase'); ?></option>
											<option value="false" <?php if ( isset ( $pagination ) ) selected( $pagination, 'false' ); ?>><?php _e('No', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Pagination -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Pagination Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Pagination Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_paginations_color" id="pic_smartwoo_paginations_color" class="timezone_string" value="<?php  if($pic_smartwoo_paginations_color !=''){echo $pic_smartwoo_paginations_color; }else{ echo '#d6d6d6';} ?>">
									</div>
								</div><!-- End Product Showcase Slider Pagination Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Pagination Background Color', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Pagination Background Color.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<input type="text" name="pic_smartwoo_paginations_bgcolor" id="pic_smartwoo_paginations_bgcolor" class="timezone_string" value="<?php  if($pic_smartwoo_paginations_bgcolor !=''){echo $pic_smartwoo_paginations_bgcolor; }else{ echo '#869791';} ?>">
									</div>
								</div><!-- End Product Showcase Slider Pagination Background Color -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Pagination Style', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase Pagination style.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_paginations_style" id="pic_smartwoo_paginations_style" class="timezone_string">
											<option value="1" <?php if ( isset ( $pic_smartwoo_paginations_style ) ) selected( $pic_smartwoo_paginations_style, '1' ); ?>><?php _e('Round', 'smart-product-showcase'); ?></option>
											<option value="2" <?php if ( isset ( $pic_smartwoo_paginations_style ) ) selected( $pic_smartwoo_paginations_style, '2' ); ?>><?php _e('Square', 'smart-product-showcase'); ?></option>
											<option value="3" <?php if ( isset ( $pic_smartwoo_paginations_style ) ) selected( $pic_smartwoo_paginations_style, '3' ); ?>><?php _e('Star', 'smart-product-showcase'); ?></option>
											<option value="4" <?php if ( isset ( $pic_smartwoo_paginations_style ) ) selected( $pic_smartwoo_paginations_style, '4' ); ?>><?php _e('Line', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Pagination Style -->

								<div class="pic-smartwoo-customize-inner">
									<div class="pic-smartwoo-heading-area">
										<span class="sub-heading"><?php _e('Pagination Position', 'smart-product-showcase'); ?></span>
										<span class="sub-description"><?php _e('Choose Product Showcase title font size.', 'smart-product-showcase'); ?> </span>
									</div>
									<div class="pic-smartwoo-select-items">
										<select name="pic_smartwoo_paginationsposition" id="pic_smartwoo_paginationsposition" class="timezone_string">
											<option value="center" <?php if ( isset ( $pic_smartwoo_paginationsposition ) ) selected( $pic_smartwoo_paginationsposition, 'center' ); ?>><?php _e('Center', 'smart-product-showcase'); ?></option>
											<option value="left" <?php if ( isset ( $pic_smartwoo_paginationsposition ) ) selected( $pic_smartwoo_paginationsposition, 'left' ); ?>><?php _e('Left', 'smart-product-showcase'); ?></option>
											<option value="right" <?php if ( isset ( $pic_smartwoo_paginationsposition ) ) selected( $pic_smartwoo_paginationsposition, 'right' ); ?>><?php _e('Right', 'smart-product-showcase'); ?></option>
										</select>
									</div>
								</div><!-- End Product Showcase Slider Pagination Position -->
							</div>
						</div>
					</div> <!-- end tab 2 -->
				</li>
			</ul>
		</div>

		<script>
			jQuery(document).ready(function(){
				jQuery("#company_website_input, #pic_smartwoo_title_color, #pic_smartwoo_hover_title_color, #review_pagination_activecolor, #review_pagination_bgactive, #review_pagination_fontcolor, #review_pagination_bg_color, #pic_smartwoo_items_bgcolors, #pic_smartwoo_items_border_color, #pic_smartwoo_items_border_hcolor, #pic_smartwoo_price_font_color, #pic_smartwoo_cart_color, #pic_smartwoo_ratings_icon_color, #pic_smartwoo_cart_bg_color, #pic_smartwoo_cart_border_color, #pic_smartwoo_cart_htitle_color, #pic_smartwoo_cart_hborder_color, #pic_smartwoo_cart_hbg_color, #pic_smartwoo_quick_view_color, #pic_smartwoo_quick_hicon_color, #pic_smartwoo_quick_hview_color, #pic_smartwoo_quick_icon_color, #pic_smartwoo_wishlist_bg_color, #pic_smartwoo_wishlist_hicon_color, #pic_smartwoo_wishlist_active_color, #pic_smartwoo_wishlist_hbg_color, #pic_smartwoo_wishlist_icon_color, #pic_smartwoo_filter_menu_color, #pic_smartwoo_filter_menu_bgcolor, #pic_smartwoo_filter_menu_hovercolor, #pic_smartwoo_filter_menubg_hovercolor, #pic_smartwoo_paginations_bgcolor, #pic_smartwoo_paginations_color, #pic_smartwoo_navbghovercolors, #pic_smartwoo_navbgcolors, #pic_smartwoo_navtextcolors_hover, #pic_smartwoo_navtextcolors, #pic_smartwoo_saleribbon_text_color, #pic_smartwoo_saleribbon_bg_color, #pic_smartwoo_salestock_text_color, #pic_smartwoo_salestock_bg_color, #pic_smartwoo_cat_text_color, #pic_smartwoo_cat_hover_color").wpColorPicker();
			});
		</script>
	<?php
	}

	# Accordion Plus Shortcode page MetaBox Options Save
	function pic_smartwoo_product_scode_meta_boxes_save($post_id){

		// Doing autosave then return.
	    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
	        return;
	    }

	    // Check if current user has permission to edit the post
	    if ( ! current_user_can( 'edit_post', $post_id ) ) {
	        return;
	    }

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST['pic_smartwoo_cats'] ) ) {
		    if ( is_array( $_POST['pic_smartwoo_cats'] ) ) {
		        // Sanitize each value in the array
		        $sanitized_cats = array_map( 'sanitize_text_field', $_POST['pic_smartwoo_cats'] );
		    } else {
		        // Sanitize the single value if not an array
		        $sanitized_cats = sanitize_text_field( $_POST['pic_smartwoo_cats'] );
		    }
		    update_post_meta( $post_id, 'pic_smartwoo_cats', $sanitized_cats );
		} else {
		    update_post_meta( $post_id, 'pic_smartwoo_cats', 'unchecked' );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_themes' ] ) ) {
			$pic_smartwoo_themes = sanitize_text_field( $_POST['pic_smartwoo_themes'] );
			update_post_meta( $post_id, 'pic_smartwoo_themes', $pic_smartwoo_themes );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_total_items' ] ) ) {
			$pic_smartwoo_total_items = sanitize_text_field( $_POST['pic_smartwoo_total_items'] );
			update_post_meta( $post_id, 'pic_smartwoo_total_items', $pic_smartwoo_total_items );
		}

		// Sanitize and save 'pic_mobile_columns' field
		if ( isset( $_POST[ 'pic_smartwoo_grid_type' ] ) ) {
			$pic_smartwoo_grid_type = sanitize_text_field( $_POST['pic_smartwoo_grid_type'] );
			update_post_meta( $post_id, 'pic_smartwoo_grid_type', $pic_smartwoo_grid_type );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_columns' ] ) ) {
			$pic_smartwoo_columns = sanitize_text_field( $_POST['pic_smartwoo_columns'] );
			update_post_meta( $post_id, 'pic_smartwoo_columns', $pic_smartwoo_columns );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_laptop_columns' ] ) ) {
			$pic_laptop_columns = sanitize_text_field( $_POST['pic_laptop_columns'] );
			update_post_meta( $post_id, 'pic_laptop_columns', $pic_laptop_columns );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_tablet_columns' ] ) ) {
			$pic_tablet_columns = sanitize_text_field( $_POST['pic_tablet_columns'] );
			update_post_meta( $post_id, 'pic_tablet_columns', $pic_tablet_columns );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_mobile_columns' ] ) ) {
			$pic_mobile_columns = sanitize_text_field( $_POST['pic_mobile_columns'] );
			update_post_meta( $post_id, 'pic_mobile_columns', $pic_mobile_columns );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_product_type' ] ) ) {
			$pic_smartwoo_product_type = sanitize_text_field( $_POST['pic_smartwoo_product_type'] );
			update_post_meta( $post_id, 'pic_smartwoo_product_type', $pic_smartwoo_product_type );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_orderby' ] ) ) {
			$pic_smartwoo_orderby = sanitize_text_field( $_POST['pic_smartwoo_orderby'] );
			update_post_meta( $post_id, 'pic_smartwoo_orderby', $pic_smartwoo_orderby );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_order' ] ) ) {
			$pic_smartwoo_order = sanitize_text_field( $_POST['pic_smartwoo_order'] );
			update_post_meta( $post_id, 'pic_smartwoo_order', $pic_smartwoo_order );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_title_hide' ] ) ) {
			$pic_smartwoo_title_hide = sanitize_text_field( $_POST['pic_smartwoo_title_hide'] );
			update_post_meta( $post_id, 'pic_smartwoo_title_hide', $pic_smartwoo_title_hide );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_title_font_size' ] ) ) {
			$pic_smartwoo_title_font_size = sanitize_text_field( $_POST['pic_smartwoo_title_font_size'] );
			update_post_meta( $post_id, 'pic_smartwoo_title_font_size', $pic_smartwoo_title_font_size );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_title_color'] ) && !empty( $_POST['pic_smartwoo_title_color'] ) ) {
		    $pic_smartwoo_title_color = sanitize_hex_color( $_POST['pic_smartwoo_title_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_title_color', $pic_smartwoo_title_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_hover_title_color'] ) && !empty( $_POST['pic_smartwoo_hover_title_color'] ) ) {
		    $pic_smartwoo_hover_title_color = sanitize_hex_color( $_POST['pic_smartwoo_hover_title_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_hover_title_color', $pic_smartwoo_hover_title_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_hover_title_color'] ) && !empty( $_POST['pic_smartwoo_hover_title_color'] ) ) {
		    $pic_smartwoo_hover_title_color = sanitize_hex_color( $_POST['pic_smartwoo_hover_title_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_hover_title_color', $pic_smartwoo_hover_title_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_title_transform' ] ) ) {
			$pic_smartwoo_title_transform = sanitize_text_field( $_POST['pic_smartwoo_title_transform'] );
			update_post_meta( $post_id, 'pic_smartwoo_title_transform', $pic_smartwoo_title_transform );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_title_fontstyle' ] ) ) {
			$pic_smartwoo_title_fontstyle = sanitize_text_field( $_POST['pic_smartwoo_title_fontstyle'] );
			update_post_meta( $post_id, 'pic_smartwoo_title_fontstyle', $pic_smartwoo_title_fontstyle );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_price_font_size' ] ) ) {
			$pic_smartwoo_price_font_size = sanitize_text_field( $_POST['pic_smartwoo_price_font_size'] );
			update_post_meta( $post_id, 'pic_smartwoo_price_font_size', $pic_smartwoo_price_font_size );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_price_font_color'] ) && !empty( $_POST['pic_smartwoo_price_font_color'] ) ) {
		    $pic_smartwoo_price_font_color = sanitize_hex_color( $_POST['pic_smartwoo_price_font_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_price_font_color', $pic_smartwoo_price_font_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_price_fontstyle' ] ) ) {
			$pic_smartwoo_price_fontstyle = sanitize_text_field( $_POST['pic_smartwoo_price_fontstyle'] );
			update_post_meta( $post_id, 'pic_smartwoo_price_fontstyle', $pic_smartwoo_price_fontstyle );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cart_color'] ) && !empty( $_POST['pic_smartwoo_cart_color'] ) ) {
		    $pic_smartwoo_cart_color = sanitize_hex_color( $_POST['pic_smartwoo_cart_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cart_color', $pic_smartwoo_cart_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_cartbutton_hide' ] ) ) {
			$pic_smartwoo_cartbutton_hide = sanitize_text_field( $_POST['pic_smartwoo_cartbutton_hide'] );
			update_post_meta( $post_id, 'pic_smartwoo_cartbutton_hide', $pic_smartwoo_cartbutton_hide );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_cartbutton_style' ] ) ) {
			$pic_smartwoo_cartbutton_style = sanitize_text_field( $_POST['pic_smartwoo_cartbutton_style'] );
			update_post_meta( $post_id, 'pic_smartwoo_cartbutton_style', $pic_smartwoo_cartbutton_style );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_cart_font_size' ] ) ) {
			$pic_smartwoo_cart_font_size = sanitize_text_field( $_POST['pic_smartwoo_cart_font_size'] );
			update_post_meta( $post_id, 'pic_smartwoo_cart_font_size', $pic_smartwoo_cart_font_size );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_cart_transform' ] ) ) {
			$pic_smartwoo_cart_transform = sanitize_text_field( $_POST['pic_smartwoo_cart_transform'] );
			update_post_meta( $post_id, 'pic_smartwoo_cart_transform', $pic_smartwoo_cart_transform );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_cart_fontstyle' ] ) ) {
			$pic_smartwoo_cart_fontstyle = sanitize_text_field( $_POST['pic_smartwoo_cart_fontstyle'] );
			update_post_meta( $post_id, 'pic_smartwoo_cart_fontstyle', $pic_smartwoo_cart_fontstyle );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cart_htitle_color'] ) && !empty( $_POST['pic_smartwoo_cart_htitle_color'] ) ) {
		    $pic_smartwoo_cart_htitle_color = sanitize_hex_color( $_POST['pic_smartwoo_cart_htitle_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cart_htitle_color', $pic_smartwoo_cart_htitle_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cart_hbg_color'] ) && !empty( $_POST['pic_smartwoo_cart_hbg_color'] ) ) {
		    $pic_smartwoo_cart_hbg_color = sanitize_hex_color( $_POST['pic_smartwoo_cart_hbg_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cart_hbg_color', $pic_smartwoo_cart_hbg_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cart_hborder_color'] ) && !empty( $_POST['pic_smartwoo_cart_hborder_color'] ) ) {
		    $pic_smartwoo_cart_hborder_color = sanitize_hex_color( $_POST['pic_smartwoo_cart_hborder_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cart_hborder_color', $pic_smartwoo_cart_hborder_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_quick_view_color'] ) && !empty( $_POST['pic_smartwoo_quick_view_color'] ) ) {
		    $pic_smartwoo_quick_view_color = sanitize_hex_color( $_POST['pic_smartwoo_quick_view_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_quick_view_color', $pic_smartwoo_quick_view_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_quick_icon_color'] ) && !empty( $_POST['pic_smartwoo_quick_icon_color'] ) ) {
		    $pic_smartwoo_quick_icon_color = sanitize_hex_color( $_POST['pic_smartwoo_quick_icon_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_quick_icon_color', $pic_smartwoo_quick_icon_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_quick_hview_color'] ) && !empty( $_POST['pic_smartwoo_quick_hview_color'] ) ) {
		    $pic_smartwoo_quick_hview_color = sanitize_hex_color( $_POST['pic_smartwoo_quick_hview_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_quick_hview_color', $pic_smartwoo_quick_hview_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST['pic_smartwoo_quick_hicon_color'] ) && !empty( $_POST['pic_smartwoo_quick_hicon_color'] ) ) {
		    $pic_smartwoo_quick_hicon_color = sanitize_hex_color( $_POST['pic_smartwoo_quick_hicon_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_quick_hicon_color', $pic_smartwoo_quick_hicon_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_productshowcase_navs' ] ) ) {
		    $pic_smartwoo_productshowcase_navs = sanitize_text_field( $_POST['pic_smartwoo_productshowcase_navs'] );
		    update_post_meta( $post_id, 'pic_smartwoo_productshowcase_navs', $pic_smartwoo_productshowcase_navs );
		} else {
		    update_post_meta( $post_id, 'pic_smartwoo_productshowcase_navs', 1 );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'review_pagination_style' ] ) ) {
			$review_pagination_style = sanitize_text_field( $_POST['review_pagination_style'] );
			update_post_meta( $post_id, 'review_pagination_style', $review_pagination_style );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'review_pagination_align' ] ) ) {
			$review_pagination_align = sanitize_text_field( $_POST['review_pagination_align'] );
			update_post_meta( $post_id, 'review_pagination_align', $review_pagination_align );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['review_pagination_bg_color'] ) && !empty( $_POST['review_pagination_bg_color'] ) ) {
		    $review_pagination_bg_color = sanitize_hex_color( $_POST['review_pagination_bg_color'] );
		    update_post_meta( $post_id, 'review_pagination_bg_color', $review_pagination_bg_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['review_pagination_fontcolor'] ) && !empty( $_POST['review_pagination_fontcolor'] ) ) {
		    $review_pagination_fontcolor = sanitize_hex_color( $_POST['review_pagination_fontcolor'] );
		    update_post_meta( $post_id, 'review_pagination_fontcolor', $review_pagination_fontcolor );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'review_pagination_bgactive' ] ) ) {
			$review_pagination_bgactive = sanitize_text_field( $_POST['review_pagination_bgactive'] );
			update_post_meta( $post_id, 'review_pagination_bgactive', $review_pagination_bgactive );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['review_pagination_activecolor'] ) && !empty( $_POST['review_pagination_activecolor'] ) ) {
		    $review_pagination_activecolor = sanitize_hex_color( $_POST['review_pagination_activecolor'] );
		    update_post_meta( $post_id, 'review_pagination_activecolor', $review_pagination_activecolor );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cart_bg_color'] ) && !empty( $_POST['pic_smartwoo_cart_bg_color'] ) ) {
		    $pic_smartwoo_cart_bg_color = sanitize_hex_color( $_POST['pic_smartwoo_cart_bg_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cart_bg_color', $pic_smartwoo_cart_bg_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cart_border_color'] ) && !empty( $_POST['pic_smartwoo_cart_border_color'] ) ) {
		    $pic_smartwoo_cart_border_color = sanitize_hex_color( $_POST['pic_smartwoo_cart_border_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cart_border_color', $pic_smartwoo_cart_border_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_quickview_hide' ] ) ) {
			$pic_smartwoo_quickview_hide = sanitize_text_field( $_POST['pic_smartwoo_quickview_hide'] );
			update_post_meta( $post_id, 'pic_smartwoo_quickview_hide', $pic_smartwoo_quickview_hide );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_quickview_style' ] ) ) {
			$pic_smartwoo_quickview_style = sanitize_text_field( $_POST['pic_smartwoo_quickview_style'] );
			update_post_meta( $post_id, 'pic_smartwoo_quickview_style', $pic_smartwoo_quickview_style );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_wishlist_hide' ] ) ) {
			$pic_smartwoo_wishlist_hide = sanitize_text_field( $_POST['pic_smartwoo_wishlist_hide'] );
			update_post_meta( $post_id, 'pic_smartwoo_wishlist_hide', $pic_smartwoo_wishlist_hide );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_wishlist_bg_color'] ) && !empty( $_POST['pic_smartwoo_wishlist_bg_color'] ) ) {
		    $pic_smartwoo_wishlist_bg_color = sanitize_hex_color( $_POST['pic_smartwoo_wishlist_bg_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_wishlist_bg_color', $pic_smartwoo_wishlist_bg_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_wishlist_icon_color'] ) && !empty( $_POST['pic_smartwoo_wishlist_icon_color'] ) ) {
		    $pic_smartwoo_wishlist_icon_color = sanitize_hex_color( $_POST['pic_smartwoo_wishlist_icon_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_wishlist_icon_color', $pic_smartwoo_wishlist_icon_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_wishlist_hbg_color'] ) && !empty( $_POST['pic_smartwoo_wishlist_hbg_color'] ) ) {
		    $pic_smartwoo_wishlist_hbg_color = sanitize_hex_color( $_POST['pic_smartwoo_wishlist_hbg_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_wishlist_hbg_color', $pic_smartwoo_wishlist_hbg_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_wishlist_hicon_color'] ) && !empty( $_POST['pic_smartwoo_wishlist_hicon_color'] ) ) {
		    $pic_smartwoo_wishlist_hicon_color = sanitize_hex_color( $_POST['pic_smartwoo_wishlist_hicon_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_wishlist_hicon_color', $pic_smartwoo_wishlist_hicon_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_wishlist_active_color'] ) && !empty( $_POST['pic_smartwoo_wishlist_active_color'] ) ) {
		    $pic_smartwoo_wishlist_active_color = sanitize_hex_color( $_POST['pic_smartwoo_wishlist_active_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_wishlist_active_color', $pic_smartwoo_wishlist_active_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_saleribbon_hide' ] ) ) {
			$pic_smartwoo_saleribbon_hide = sanitize_text_field( $_POST['pic_smartwoo_saleribbon_hide'] );
			update_post_meta( $post_id, 'pic_smartwoo_saleribbon_hide', $pic_smartwoo_saleribbon_hide );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_saleribbon_style' ] ) ) {
			$pic_smartwoo_saleribbon_style = sanitize_text_field( $_POST['pic_smartwoo_saleribbon_style'] );
			update_post_meta( $post_id, 'pic_smartwoo_saleribbon_style', $pic_smartwoo_saleribbon_style );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_saleribbon_text' ] ) ) {
			$pic_smartwoo_saleribbon_text = sanitize_text_field( $_POST['pic_smartwoo_saleribbon_text'] );
			update_post_meta( $post_id, 'pic_smartwoo_saleribbon_text', $pic_smartwoo_saleribbon_text );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_saleribbon_text_color'] ) && !empty( $_POST['pic_smartwoo_saleribbon_text_color'] ) ) {
		    $pic_smartwoo_saleribbon_text_color = sanitize_hex_color( $_POST['pic_smartwoo_saleribbon_text_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_saleribbon_text_color', $pic_smartwoo_saleribbon_text_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_saleribbon_bg_color'] ) && !empty( $_POST['pic_smartwoo_saleribbon_bg_color'] ) ) {
		    $pic_smartwoo_saleribbon_bg_color = sanitize_hex_color( $_POST['pic_smartwoo_saleribbon_bg_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_saleribbon_bg_color', $pic_smartwoo_saleribbon_bg_color );
		}

		// Sanitize and save 'pic_smartwoo_salestock_hide' field
		if ( isset( $_POST[ 'pic_smartwoo_salestock_hide' ] ) ) {
			$pic_smartwoo_salestock_hide = sanitize_text_field( $_POST['pic_smartwoo_salestock_hide'] );
			update_post_meta( $post_id, 'pic_smartwoo_salestock_hide', $pic_smartwoo_salestock_hide );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_salestock_text'] ) && !empty( $_POST['pic_smartwoo_salestock_text'] ) ) {
		    $pic_smartwoo_salestock_text = sanitize_hex_color( $_POST['pic_smartwoo_salestock_text'] );
		    update_post_meta( $post_id, 'pic_smartwoo_salestock_text', $pic_smartwoo_salestock_text );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_salestock_text'] ) && !empty( $_POST['pic_smartwoo_salestock_text'] ) ) {
		    $pic_smartwoo_salestock_text = sanitize_hex_color( $_POST['pic_smartwoo_salestock_text'] );
		    update_post_meta( $post_id, 'pic_smartwoo_salestock_text', $pic_smartwoo_salestock_text );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_salestock_text_color'] ) && !empty( $_POST['pic_smartwoo_salestock_text_color'] ) ) {
		    $pic_smartwoo_salestock_text_color = sanitize_hex_color( $_POST['pic_smartwoo_salestock_text_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_salestock_text_color', $pic_smartwoo_salestock_text_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_salestock_bg_color'] ) && !empty( $_POST['pic_smartwoo_salestock_bg_color'] ) ) {
		    $pic_smartwoo_salestock_bg_color = sanitize_hex_color( $_POST['pic_smartwoo_salestock_bg_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_salestock_bg_color', $pic_smartwoo_salestock_bg_color );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_ratingicons_hide' ] ) ) {
			$pic_smartwoo_ratingicons_hide = sanitize_text_field( $_POST['pic_smartwoo_ratingicons_hide'] );
			update_post_meta( $post_id, 'pic_smartwoo_ratingicons_hide', $pic_smartwoo_ratingicons_hide );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_rating_display' ] ) ) {
			$pic_smartwoo_rating_display = sanitize_text_field( $_POST['pic_smartwoo_rating_display'] );
			update_post_meta( $post_id, 'pic_smartwoo_rating_display', $pic_smartwoo_rating_display );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST[ 'pic_smartwoo_cat_display' ] ) ) {
			$pic_smartwoo_cat_display = sanitize_text_field( $_POST['pic_smartwoo_cat_display'] );
			update_post_meta( $post_id, 'pic_smartwoo_cat_display', $pic_smartwoo_cat_display );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cat_text_color'] ) && !empty( $_POST['pic_smartwoo_cat_text_color'] ) ) {
		    $pic_smartwoo_cat_text_color = sanitize_hex_color( $_POST['pic_smartwoo_cat_text_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cat_text_color', $pic_smartwoo_cat_text_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cat_hover_color'] ) && !empty( $_POST['pic_smartwoo_cat_hover_color'] ) ) {
		    $pic_smartwoo_cat_hover_color = sanitize_hex_color( $_POST['pic_smartwoo_cat_hover_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cat_hover_color', $pic_smartwoo_cat_hover_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_cat_text_size'] ) && !empty( $_POST['pic_smartwoo_cat_text_size'] ) ) {
		    $pic_smartwoo_cat_text_size = sanitize_text_field( $_POST['pic_smartwoo_cat_text_size'] );
		    update_post_meta( $post_id, 'pic_smartwoo_cat_text_size', $pic_smartwoo_cat_text_size );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_ratings_icon_color'] ) && !empty( $_POST['pic_smartwoo_ratings_icon_color'] ) ) {
		    $pic_smartwoo_ratings_icon_color = sanitize_hex_color( $_POST['pic_smartwoo_ratings_icon_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_ratings_icon_color', $pic_smartwoo_ratings_icon_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_ratings_icon_size'] ) && !empty( $_POST['pic_smartwoo_ratings_icon_size'] ) ) {
		    $pic_smartwoo_ratings_icon_size = sanitize_text_field( $_POST['pic_smartwoo_ratings_icon_size'] );
		    update_post_meta( $post_id, 'pic_smartwoo_ratings_icon_size', $pic_smartwoo_ratings_icon_size );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_items_bgcolors'] ) && !empty( $_POST['pic_smartwoo_items_bgcolors'] ) ) {
		    $pic_smartwoo_items_bgcolors = sanitize_hex_color( $_POST['pic_smartwoo_items_bgcolors'] );
		    update_post_meta( $post_id, 'pic_smartwoo_items_bgcolors', $pic_smartwoo_items_bgcolors );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_border_style'] ) && !empty( $_POST['pic_smartwoo_border_style'] ) ) {
		    $pic_smartwoo_border_style = sanitize_text_field( $_POST['pic_smartwoo_border_style'] );
		    update_post_meta( $post_id, 'pic_smartwoo_border_style', $pic_smartwoo_border_style );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_items_border_size'] ) && !empty( $_POST['pic_smartwoo_items_border_size'] ) ) {
		    $pic_smartwoo_items_border_size = sanitize_text_field( $_POST['pic_smartwoo_items_border_size'] );
		    update_post_meta( $post_id, 'pic_smartwoo_items_border_size', $pic_smartwoo_items_border_size );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_items_border_color'] ) && !empty( $_POST['pic_smartwoo_items_border_color'] ) ) {
		    $pic_smartwoo_items_border_color = sanitize_hex_color( $_POST['pic_smartwoo_items_border_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_items_border_color', $pic_smartwoo_items_border_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_items_border_hcolor'] ) && !empty( $_POST['pic_smartwoo_items_border_hcolor'] ) ) {
		    $pic_smartwoo_items_border_hcolor = sanitize_hex_color( $_POST['pic_smartwoo_items_border_hcolor'] );
		    update_post_meta( $post_id, 'pic_smartwoo_items_border_hcolor', $pic_smartwoo_items_border_hcolor );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_filter_menu_position'] ) && !empty( $_POST['pic_smartwoo_filter_menu_position'] ) ) {
		    $pic_smartwoo_filter_menu_position = sanitize_text_field( $_POST['pic_smartwoo_filter_menu_position'] );
		    update_post_meta( $post_id, 'pic_smartwoo_filter_menu_position', $pic_smartwoo_filter_menu_position );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_filter_menu_style'] ) && !empty( $_POST['pic_smartwoo_filter_menu_style'] ) ) {
		    $pic_smartwoo_filter_menu_style = sanitize_text_field( $_POST['pic_smartwoo_filter_menu_style'] );
		    update_post_meta( $post_id, 'pic_smartwoo_filter_menu_style', $pic_smartwoo_filter_menu_style );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_filter_menu_color'] ) && !empty( $_POST['pic_smartwoo_filter_menu_color'] ) ) {
		    $pic_smartwoo_filter_menu_color = sanitize_hex_color( $_POST['pic_smartwoo_filter_menu_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_filter_menu_color', $pic_smartwoo_filter_menu_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_filter_menu_bgcolor'] ) && !empty( $_POST['pic_smartwoo_filter_menu_bgcolor'] ) ) {
		    $pic_smartwoo_filter_menu_bgcolor = sanitize_hex_color( $_POST['pic_smartwoo_filter_menu_bgcolor'] );
		    update_post_meta( $post_id, 'pic_smartwoo_filter_menu_bgcolor', $pic_smartwoo_filter_menu_bgcolor );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_filter_menu_hovercolor'] ) && !empty( $_POST['pic_smartwoo_filter_menu_hovercolor'] ) ) {
		    $pic_smartwoo_filter_menu_hovercolor = sanitize_hex_color( $_POST['pic_smartwoo_filter_menu_hovercolor'] );
		    update_post_meta( $post_id, 'pic_smartwoo_filter_menu_hovercolor', $pic_smartwoo_filter_menu_hovercolor );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_filter_menubg_hovercolor'] ) && !empty( $_POST['pic_smartwoo_filter_menubg_hovercolor'] ) ) {
		    $pic_smartwoo_filter_menubg_hovercolor = sanitize_hex_color( $_POST['pic_smartwoo_filter_menubg_hovercolor'] );
		    update_post_meta( $post_id, 'pic_smartwoo_filter_menubg_hovercolor', $pic_smartwoo_filter_menubg_hovercolor );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['loop'] ) ) {
		    $loop = sanitize_text_field( $_POST['loop'] );
		    update_post_meta( $post_id, 'loop', $loop );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['margin'] ) ) {
		    $margin = sanitize_text_field( $_POST['margin'] );
		    update_post_meta( $post_id, 'margin', $margin );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['navigation'] ) && !empty( $_POST['navigation'] ) ) {
		    $navigation = sanitize_text_field( $_POST['navigation'] );
		    update_post_meta( $post_id, 'navigation', $navigation );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_navigation_position'] ) && !empty( $_POST['pic_smartwoo_navigation_position'] ) ) {
		    $pic_smartwoo_navigation_position = sanitize_text_field( $_POST['pic_smartwoo_navigation_position'] );
		    update_post_meta( $post_id, 'pic_smartwoo_navigation_position', $pic_smartwoo_navigation_position );
		}   
		
		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pagination'] ) && !empty( $_POST['pagination'] ) ) {
		    $pagination = sanitize_text_field( $_POST['pagination'] );
		    update_post_meta( $post_id, 'pagination', $pagination );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_paginations_color'] ) && !empty( $_POST['pic_smartwoo_paginations_color'] ) ) {
		    $pic_smartwoo_paginations_color = sanitize_hex_color( $_POST['pic_smartwoo_paginations_color'] );
		    update_post_meta( $post_id, 'pic_smartwoo_paginations_color', $pic_smartwoo_paginations_color );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_paginations_bgcolor'] ) && !empty( $_POST['pic_smartwoo_paginations_bgcolor'] ) ) {
		    $pic_smartwoo_paginations_bgcolor = sanitize_hex_color( $_POST['pic_smartwoo_paginations_bgcolor'] );
		    update_post_meta( $post_id, 'pic_smartwoo_paginations_bgcolor', $pic_smartwoo_paginations_bgcolor );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_paginations_style'] ) && !empty( $_POST['pic_smartwoo_paginations_style'] ) ) {
		    $pic_smartwoo_paginations_style = sanitize_text_field( $_POST['pic_smartwoo_paginations_style'] );
		    update_post_meta( $post_id, 'pic_smartwoo_paginations_style', $pic_smartwoo_paginations_style );
		}
		
		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_paginationsposition'] ) && !empty( $_POST['pic_smartwoo_paginationsposition'] ) ) {
		    $pic_smartwoo_paginationsposition = sanitize_text_field( $_POST['pic_smartwoo_paginationsposition'] );
		    update_post_meta( $post_id, 'pic_smartwoo_paginationsposition', $pic_smartwoo_paginationsposition );
		}   
	    
	 	#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['autoplay'] ) && ( $_POST['autoplay'] != '' ) ) {
		    $autoplay = sanitize_text_field( $_POST['autoplay'] );
		    update_post_meta( $post_id, 'autoplay', $autoplay );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( ! empty( $_POST['autoplay_speed'] ) ) {
		    $autoplay_speed = sanitize_text_field( $_POST['autoplay_speed'] ); // Sanitize autoplay speed input

		    if ( strlen( $autoplay_speed ) > 4 ) {
		        // Handle cases where length is more than 4 if needed
		        // You may want to log this or handle it differently based on requirements
		    } else {
		        if ( $autoplay_speed == '' || is_null( $autoplay_speed ) ) {
		            // Default value if input is empty or null
		            update_post_meta( $post_id, 'autoplay_speed', 700 );
		        } else {
		            if ( is_numeric( $autoplay_speed ) && strlen( $autoplay_speed ) <= 4 ) {
		                // Save sanitized autoplay speed
		                update_post_meta( $post_id, 'autoplay_speed', intval( $autoplay_speed ) ); // Use intval for numeric value
		            }
		        }
		    }
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['autoheight'] ) && ( $_POST['autoheight'] != '' ) ) {
		    $autoheight = sanitize_text_field( $_POST['autoheight'] );
		    update_post_meta( $post_id, 'autoheight', $autoheight );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['stop_hover'] ) && ( $_POST['stop_hover'] != '' ) ) {
		    $stop_hover = sanitize_text_field( $_POST['stop_hover'] );
		    update_post_meta( $post_id, 'stop_hover', $stop_hover );
		}

		#Checks for input and sanitizes/saves if needed
		if ( isset( $_POST['item_no'] ) && !empty( $_POST['item_no'] ) ) {
		    $item_no = sanitize_text_field( $_POST['item_no'] );
		    update_post_meta( $post_id, 'item_no', $item_no );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['itemsdesktop'] ) && ( $_POST['itemsdesktop'] != '' ) ) {
		    $itemsdesktop = sanitize_text_field( $_POST['itemsdesktop'] );
		    update_post_meta( $post_id, 'itemsdesktop', $itemsdesktop );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['itemsdesktopsmall'] ) && ( $_POST['itemsdesktopsmall'] != '' ) ) {
		    $itemsdesktopsmall = sanitize_text_field( $_POST['itemsdesktopsmall'] );
		    update_post_meta( $post_id, 'itemsdesktopsmall', $itemsdesktopsmall );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['itemsmobile'] ) && ( $_POST['itemsmobile'] != '' ) ) {
		    $itemsmobile = sanitize_text_field( $_POST['itemsmobile'] );
		    update_post_meta( $post_id, 'itemsmobile', $itemsmobile );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['autoplaytimeout'] ) && ( $_POST['autoplaytimeout'] != '' ) ) {
		    $autoplaytimeout = sanitize_text_field( $_POST['autoplaytimeout'] );
		    update_post_meta( $post_id, 'autoplaytimeout', $autoplaytimeout );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_navtextcolors'] ) && !empty( $_POST['pic_smartwoo_navtextcolors'] ) ) {
		    $pic_smartwoo_navtextcolors = sanitize_hex_color( $_POST['pic_smartwoo_navtextcolors'] );
		    update_post_meta( $post_id, 'pic_smartwoo_navtextcolors', $pic_smartwoo_navtextcolors );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_navtextcolors_hover'] ) && !empty( $_POST['pic_smartwoo_navtextcolors_hover'] ) ) {
		    $pic_smartwoo_navtextcolors_hover = sanitize_hex_color( $_POST['pic_smartwoo_navtextcolors_hover'] );
		    update_post_meta( $post_id, 'pic_smartwoo_navtextcolors_hover', $pic_smartwoo_navtextcolors_hover );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_navbgcolors'] ) && !empty( $_POST['pic_smartwoo_navbgcolors'] ) ) {
		    $pic_smartwoo_navbgcolors = sanitize_hex_color( $_POST['pic_smartwoo_navbgcolors'] );
		    update_post_meta( $post_id, 'pic_smartwoo_navbgcolors', $pic_smartwoo_navbgcolors );
		}

		#Checks for input and sanitizes/saves if needed    
		if ( isset( $_POST['pic_smartwoo_navbghovercolors'] ) && !empty( $_POST['pic_smartwoo_navbghovercolors'] ) ) {
		    $pic_smartwoo_navbghovercolors = sanitize_hex_color( $_POST['pic_smartwoo_navbghovercolors'] );
		    update_post_meta( $post_id, 'pic_smartwoo_navbghovercolors', $pic_smartwoo_navbghovercolors );
		}
	}
	add_action('save_post', 'pic_smartwoo_product_scode_meta_boxes_save');

	function pic_smartwoo_main_scode_display_boxes( $post, $args ) { ?>
		<p class="option-info"><?php _e('Copy and paste this shortcode into your posts or pages.','smart-product-showcase'); ?></p>
		<textarea cols="35" rows="1" onClick="this.select();" >[picsmartwoo <?php echo 'id="'.$post->ID.'"';?>]</textarea>
		<?php
	}