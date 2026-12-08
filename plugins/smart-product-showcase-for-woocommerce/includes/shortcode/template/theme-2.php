<?php

    if( !defined( 'ABSPATH' ) ){
        exit;
    }

	if($pic_smartwoo_product_type == 1){ ?>
		<style type="text/css">
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> {
			    display: flex;
			    flex-wrap: wrap;
			    overflow: hidden;
			    position: relative;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid{
			    background: <?php echo esc_attr( $pic_smartwoo_items_bgcolors ); ?>;
			    overflow: hidden;
			    display: block;
			    border:<?php echo esc_attr( $pic_smartwoo_items_border_size ); ?>px <?php echo esc_attr( $pic_smartwoo_border_style ); ?> <?php echo esc_attr( $pic_smartwoo_items_border_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid:hover{
			    border:<?php echo esc_attr( $pic_smartwoo_items_border_size ); ?>px <?php echo esc_attr( $pic_smartwoo_border_style ); ?> <?php echo esc_attr( $pic_smartwoo_items_border_hcolor ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image img{
			    width: 100%;
			    height: auto;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image {
			    position: relative;
			    display: block;
				overflow: hidden;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image .main-product-images{
			    transform: scale(1);
			    transition: all .5s ease;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image .secondary-product-image{
			    width: 100%;
			    height: auto;
			    backface-visibility: hidden;
			    opacity: 0;
			    transform: scale(1.1);
			    position: absolute;
			    top: 0;
			    left: 0;
			    transition: all .5s ease;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid:hover .product-image .secondary-product-image{
			    opacity: 1;
			    transition: all .5s ease;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-links {
			    text-align: center;
			    position: absolute;
			    top: 0px;
			    right: 0px;
			    transition: all 0.3s;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-links ul {
			    margin: 0;
			    padding: 0;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-links ul li {
			    list-style: none;
			    display: block;
			    text-align: center;
			    overflow: hidden;
			    margin-bottom: 5px;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a {
			    text-align: center;
			    display: block;
			    overflow: hidden;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a.quick_view {
				font-size: 15px;
				width: 35px;
				height: 35px;
				line-height: 35px;
			    background: <?php echo esc_attr( $pic_smartwoo_quick_view_color ); ?>;
			    color: <?php echo esc_attr( $pic_smartwoo_quick_icon_color ); ?>;
			    text-align: center;
			    display: block;
			    padding: 0;
			    margin: 0;
			    border:0;
			    border-radius: 0;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a:hover,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a.quick_view:hover {
				background: <?php echo esc_attr( $pic_smartwoo_quick_hview_color ); ?>;
				color: <?php echo esc_attr( $pic_smartwoo_quick_hicon_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content{
			    padding:20px;
			    text-align: center;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating{
				display: inline-flex;
			    overflow: hidden;
			    position: relative;
			    height: 16px;
			    font-size: <?php echo esc_attr( $pic_smartwoo_ratings_icon_size ); ?>px;
			    line-height: 15px;
			    width: 5.4em;
			    font-family: 'star';
			    font-weight: 400;
			    margin-bottom: 0px;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating:before {
			    content: "\53\53\53\53\53";
			    opacity: .25;
			    float: left;
			    top: 0;
			    left: 0;
			    position: absolute;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating span {
			    overflow: hidden;
			    float: left;
			    top: 0;
			    left: 0;
			    position: absolute;
			    padding-top: 1.5em;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating span:before {
			    content: "\53\53\53\53\53";
			    top: 0;
			    position: absolute;
			    left: 0;
			    color: <?php echo esc_attr( $pic_smartwoo_ratings_icon_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content h3{
				font-size: <?php echo esc_attr( $pic_smartwoo_title_font_size ); ?>px;
				color: <?php echo esc_attr( $pic_smartwoo_title_color ); ?>;
				text-transform:<?php echo esc_attr( $pic_smartwoo_title_transform ); ?> ;
				font-style: <?php echo esc_attr( $pic_smartwoo_title_fontstyle ); ?>;
				font-weight: 700;
			    margin: 0 0 8px;
			    transition: all 0.3s ease 0s;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content h3 a{
				font-size: <?php echo esc_attr( $pic_smartwoo_title_font_size ); ?>px;
				color: <?php echo esc_attr( $pic_smartwoo_title_color ); ?>;
				text-transform:<?php echo esc_attr( $pic_smartwoo_title_transform ); ?>;
				font-style: <?php echo esc_attr( $pic_smartwoo_title_fontstyle ); ?>;
				font-weight: 700;
			    text-decoration: none;
			    outline: none;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content h3 a:hover{
			    color:<?php echo esc_attr( $pic_smartwoo_hover_title_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .price {
				font-size: <?php echo esc_attr( $pic_smartwoo_price_font_size ); ?>px;
				color: <?php echo esc_attr( $pic_smartwoo_price_font_color ); ?>;
				font-style: <?php echo esc_attr( $pic_smartwoo_price_fontstyle ); ?>;
			    margin: 0 0 5px;
			    display: block;
			    transition: all 0.5s ease 0s;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart{
			    position: absolute;
			    padding: 12px 15px;
			    text-transform: uppercase;
			    text-align: center;
			    width: 100%;
			    opacity: 0;
			    bottom: 20px;
			    left: 0;
			    transition: all .3s ease-in-out;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid:hover .picsmartwoo-add-to-cart{
			    opacity: 1;
			    bottom: 0px;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart p {
			    border: 0 !important;
			    padding: 0 !important;
			    margin: 0 !important;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_external,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_grouped,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_simple,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.added_to_cart.wc-forward,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.add_to_cart_button {
			    font-size: <?php echo esc_attr( $pic_smartwoo_cart_font_size ); ?>px;
				text-transform:<?php echo esc_attr( $pic_smartwoo_cart_transform ); ?>;
				font-style: <?php echo esc_attr( $pic_smartwoo_cart_fontstyle ); ?>;
			    background: <?php echo esc_attr( $pic_smartwoo_cart_bg_color ); ?>;
			    color: <?php echo esc_attr( $pic_smartwoo_cart_color ); ?>;
			    line-height: 18px;
			    text-align: center;
			    font-weight: normal;
			    border: 1px solid <?php echo esc_attr( $pic_smartwoo_cart_border_color ); ?>;
			    border-radius: <?php echo esc_attr( $pic_smartwoo_cartbutton_style ); ?>px;
			    min-width: 80px;
			    padding: 10px 20px;
			    display: inline-block;
			    margin-top: 10px;
			    text-decoration: none;
			    outline: none;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_external:hover,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_grouped:hover,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_simple:hover,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.added_to_cart.wc-forward:hover,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.add_to_cart_button:hover {
			    background: <?php echo esc_attr( $pic_smartwoo_cart_hbg_color ); ?>;
			    color: <?php echo esc_attr( $pic_smartwoo_cart_htitle_color ); ?>;
			    border: 1px solid <?php echo esc_attr( $pic_smartwoo_cart_hborder_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_simple.add_to_cart_button.ajax_add_to_cart.added {
			    display: none;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.added_to_cart.wc-forward{
			    background: <?php echo esc_attr( $pic_smartwoo_cart_bg_color ); ?>;
			}
			<?php if( $pic_smartwoo_saleribbon_style == 1 ){ ?>
				.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid span.onsale-text {
				    position: absolute;
				    left: -25px;
				    top: 10px;
				    background: <?php echo esc_attr( $pic_smartwoo_saleribbon_bg_color ); ?>;
				    width: 100px;
				    text-align: center;
				    color: <?php echo esc_attr( $pic_smartwoo_saleribbon_text_color ); ?>;
				    -webkit-transform: rotate(-45deg);
				    -moz-transform: rotate(-45deg);
				    -ms-transform: rotate(-45deg);
				    -o-transform: rotate(-45deg);
				    transform: rotate(-45deg);
				    z-index: 2;
				}
			<?php  }elseif( $pic_smartwoo_saleribbon_style == 2 ){ ?> 
				.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid span.onsale-text {
				    position: absolute;
				    left: 0px;
				    top: 0px;
				    background: <?php echo esc_attr( $pic_smartwoo_saleribbon_bg_color ); ?>;
				    padding: 2px 15px;
				    text-align: center;
				    color: <?php echo esc_attr( $pic_smartwoo_saleribbon_text_color ); ?>;
				    z-index: 2;
				}
			<?php } ?>
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .out-of-stock {
				position: absolute;
			    right: -33px;
			    top: 24px;
			    background: <?php echo esc_attr( $pic_smartwoo_salestock_bg_color ); ?>;
			    width: 140px;
			    text-align: center;
			    color: <?php echo esc_attr( $pic_smartwoo_salestock_text_color ); ?>;
			    -webkit-transform: rotate(45deg);
			    -moz-transform: rotate(45deg);
			    -ms-transform: rotate(45deg);
			    -o-transform: rotate(45deg);
			    transform: rotate(45deg);
			    z-index: 2;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist{
				width: 35px;
				height: 35px;
				line-height: 35px;
				text-align: center;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart div > a.button.yith-wcqv-button {
				display: none;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-add-to-wishlist-button-block{
				width: unset;
				margin:unset;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a{
				background: <?php echo esc_attr( $pic_smartwoo_wishlist_bg_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a:hover{
				background: <?php echo esc_attr( $pic_smartwoo_wishlist_hbg_color ); ?>;
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_hicon_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-to-wishlist{
				margin: 0;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .yith-wcwl-wishlistaddedbrowse a:before {
			    content: "\f004";
			    color: <?php echo esc_attr( $pic_smartwoo_wishlist_active_color ); ?>;
			    width: 35px;
			    height: 35px;
			    font-size: 20px;
			    line-height: 35px;
			    font-family: 'FontAwesome';
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a span{
				display: none;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a i{
				margin:0;
				font-size:15px;
				line-height: 35px;
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_icon_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a:hover i{
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_hicon_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist svg{
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_icon_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .yith-wcwl-wishlistaddedbrowse .feedback, 
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .yith-wcwl-wishlistexistsbrowse .feedback {
			    font-size: 0;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a{
				display: block;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a svg{
				margin-right: 0;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a{
				font-size: 0;
				width: 35px;
				height: 35px;
				line-height: 30px;
				top: 0;
				right: 0;
				position: absolute;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list {
			    margin: 0;
			    padding: 0;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list li {
			    list-style: none;
			    display: inline-block;
			    overflow: hidden;
			    margin-right: 5px;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list li a {
			    color: <?php echo esc_attr( $pic_smartwoo_cat_text_color ); ?>;
			    font-size: <?php echo esc_attr( $pic_smartwoo_cat_text_size ); ?>px;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list li a:hover {
			    color: <?php echo esc_attr( $pic_smartwoo_cat_hover_color ); ?>;
			}
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-lg-1,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-lg-2,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-lg-3,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-lg-4,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-lg-5,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-lg-6,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-md-1,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-md-2,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-md-3,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-md-4,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-md-5,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-md-6,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-sm-1,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-sm-2,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-sm-3,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-sm-4,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-sm-5,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-sm-6,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-xs-1,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-xs-2,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-xs-3,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-xs-4,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-xs-5,
			.product-grid-container-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-col-xs-6 {
				float: left;
				margin-bottom: 15px !important;
				min-height: 1px;
				padding-left: 5px !important;
				padding-right: 5px !important;
				position: relative;
			}
			<?php if($pic_smartwoo_grid_type == 2 ){ ?>
				.product-grid-filter-<?php echo esc_attr( $postid ); ?>{
					text-align:<?php echo esc_attr( $pic_smartwoo_filter_menu_position ); ?>;
				}
				div.filter-<?php echo esc_attr( $postid ); ?>{
				  display: inline-block;
				  list-style: outside none none;
				  margin: 0 0 15px;
				  padding: 0;
				}
				div.filter-<?php echo esc_attr( $postid ); ?> span {
				  float: left;
				  margin: 0px 5px;
				  background-color: <?php echo esc_attr( $pic_smartwoo_filter_menu_bgcolor ); ?>;
				  color: <?php echo esc_attr( $pic_smartwoo_filter_menu_color ); ?>;
				  border-radius: <?php echo esc_attr( $pic_smartwoo_filter_menu_style ); ?>px;
				  padding: 5px 20px;
				  position: relative;
				  text-transform: capitalize;
				}
				div.filter-<?php echo esc_attr( $postid ); ?> span.active {
				  background-color: <?php echo esc_attr( $pic_smartwoo_filter_menubg_hovercolor ); ?>;
				  color: <?php echo esc_attr( $pic_smartwoo_filter_menu_hovercolor ); ?>;
				}
				div.filter-<?php echo esc_attr( $postid ); ?> span:hover {
				  background-color: <?php echo esc_attr( $pic_smartwoo_filter_menubg_hovercolor ); ?>;
				  color: <?php echo esc_attr( $pic_smartwoo_filter_menu_hovercolor ); ?>;
				  cursor:pointer;
				}
			<?php } ?>
		</style>

		<div class="product-grid-container-area-<?php echo esc_attr( $postid ); ?>">
			<?php while ( $picsmartwoo->have_posts() ) : $picsmartwoo->the_post(); 
				global $product;
				$terms = get_the_terms( $post->ID , 'product_cat' );
		    	$cat = '';
		    	if ( ! empty( $terms ) && ! is_wp_error( $terms ) ){
			    	foreach ( $terms as $term ) {
			        	$cat = $cat.$term->slug.' ';
			    	}
				}
			?>
			<div class="<?php echo esc_attr( $cat ); ?> picsmartwoo-col-lg-<?php echo esc_attr( $pic_smartwoo_columns ); ?> picsmartwoo-col-md-<?php echo esc_attr( $pic_laptop_columns ); ?> picsmartwoo-col-sm-<?php echo esc_attr( $pic_tablet_columns ); ?> picsmartwoo-col-xs-<?php echo esc_attr( $pic_mobile_columns ); ?> single-portfolio-<?php echo esc_attr( $postid ); ?>">
				<div class="product-grid">
					<div class="product-image">

			            <!-- Include Product Image -->
			            <?php include 'product-image.php'; ?>

						<!-- Product Links (Wishlist & Quick View) -->
						<div class="product-links">
						    <ul>
					            <!-- Include Wishlist -->
					            <?php include 'product-add-wishlist.php'; ?>

					            <!-- Include Quick View -->
					            <?php include 'product-quick-views.php'; ?>
						    </ul>
						</div>

			            <!-- Include Sale Ribbon -->
			            <?php include 'product-sale-ribbon.php'; ?>

			            <!-- Include Stock Status -->
			            <?php include 'product-stock-status.php'; ?>

		                <!-- Include Add to Cart Button -->
		                <?php include 'product-add-to-cart.php'; ?>

					</div>
					<div class="product-content">

		                <!-- Include Product Categories -->
		                <?php include 'product-categories.php'; ?>

		                <!-- Product Rating Display (optional) -->
		                <?php include 'product-rating.php'; ?>

						<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>

		                <!-- Include Product Price -->
		                <?php include 'product-price.php'; ?>

					</div>
				</div>
			</div>
			<?php endwhile; wp_reset_query(); ?>
		</div>
	<?php }elseif($pic_smartwoo_product_type == 2){ ?>
		<style type="text/css">
			<?php if($navigation == 'true'){ ?>
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav{ }
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-next,
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-prev{
					position: absolute;
				    top: 0;
				    left: auto;
				    right: 0;
				    width: 30px;
				    height: 30px;
				    line-height: 30px !important;
				    text-align:center;
				    background: <?php echo esc_attr( $pic_smartwoo_navbgcolors ); ?> !important;
				    color: <?php echo esc_attr( $pic_smartwoo_navtextcolors ); ?> !important;
				    border:1px solid <?php echo esc_attr( $pic_smartwoo_navbgcolors ); ?> !important;
				}
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-next:hover,
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-prev:hover{
				    background: <?php echo esc_attr( $pic_smartwoo_navbghovercolors ); ?> !important;
				    color:<?php echo esc_attr( $pic_smartwoo_navtextcolors_hover ); ?> !important;
				    border:1px solid <?php echo esc_attr( $pic_smartwoo_navbghovercolors ); ?> !important;
				}
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-next{
					right: 35px;
				}
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-prev{ }

				<?php if ( $pic_smartwoo_navigation_position == 1 ){ ?>
					#product-slider-area-<?php echo esc_attr( $postid ); ?> {
						padding-top: 50px;
					}
				<?php }elseif ( $pic_smartwoo_navigation_position == 2 ){ ?>
					#product-slider-area-<?php echo esc_attr( $postid ); ?> {
						padding-top: 50px;
					}
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-next{
						right: auto;
					}
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-prev{
						left:35px;
					}
				<?php }elseif ( $pic_smartwoo_navigation_position == 3 ){ ?>
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-next{
					    top: 50%;
					    transform: translateY(-50%);
					    left:10px;
					}
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-nav .owl-prev{
					    top: 50%;
					    transform: translateY(-50%);
					    right:10px;
					}
				<?php } ?>
			<?php } ?>

			<?php if($pagination == 'true'){ ?>
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-dots {
				  	text-align: <?php echo esc_attr( $pic_smartwoo_paginationsposition ); ?>;
				    display: block;
				    width: 100%;
				    overflow: hidden;
				    margin: 0;
				    margin-top: 15px;
				    padding: 0;
				}
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-dots .owl-dot {
				  	text-align: <?php echo esc_attr( $pic_smartwoo_paginationsposition ); ?>;
				    display: inline-block;
				    width: 12px;
				    height: 12px;
				    margin: 0px 4px;
				    position: relative;
				}
				<?php if($pic_smartwoo_paginations_style == 1){ ?>
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-dots .owl-dot span {
						background: <?php echo esc_attr( $pic_smartwoo_paginations_bgcolor ); ?>;
						border-radius: 30px;
						display: block;
						height: 12px;
						width: 12px;
					}
				<?php }elseif($pic_smartwoo_paginations_style == 2){ ?>
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-dots .owl-dot span {
						background: <?php echo esc_attr( $pic_smartwoo_paginations_bgcolor ); ?>;
						border-radius: 0px;
						display: block;
						height: 12px;
						width: 12px;
					}
				<?php }elseif($pic_smartwoo_paginations_style == 3){ ?>
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-dots .owl-dot span {
						backface-visibility: visible;
						background: <?php echo esc_attr( $pic_smartwoo_paginations_bgcolor ); ?>;
						border-radius: 0px;
						display: block;
						height: 12px;
						width: 12px;
						transform: rotate(45deg);
					}
				<?php }elseif($pic_smartwoo_paginations_style == 4){ ?>
					#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-dots .owl-dot span {
						background: <?php echo esc_attr( $pic_smartwoo_paginations_bgcolor ); ?>;
						border-radius: 0px;
						display: block;
						height: 5px;
						margin: 0px 4px;
						width: 20px;
					}
				<?php } ?>
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .owl-dots .owl-dot.active span{
					background: <?php echo esc_attr( $pic_smartwoo_paginations_color ); ?>;
				}
			<?php } ?>

			#product-slider-area-<?php echo esc_attr( $postid ); ?> {}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid{
			    background: <?php echo esc_attr( $pic_smartwoo_items_bgcolors ); ?>;
			    border:<?php echo esc_attr( $pic_smartwoo_items_border_size ); ?>px <?php echo esc_attr( $pic_smartwoo_border_style ); ?> <?php echo esc_attr( $pic_smartwoo_items_border_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid:hover{
			    border:<?php echo esc_attr( $pic_smartwoo_items_border_size ); ?>px <?php echo esc_attr( $pic_smartwoo_border_style ); ?> <?php echo esc_attr( $pic_smartwoo_items_border_hcolor ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image img{
			    width: 100%;
			    height: auto;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image {
			    position: relative;
			    display: block;
				overflow: hidden;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image .main-product-images{
			    transform: scale(1);
			    transition: all .5s ease;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-image .secondary-product-image{
			    width: 100%;
			    height: auto;
			    backface-visibility: hidden;
			    opacity: 0;
			    transform: scale(1.1);
			    position: absolute;
			    top: 0;
			    left: 0;
			    transition: all .5s ease;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid:hover .product-image .secondary-product-image{
			    opacity: 1;
			    transition: all .5s ease;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-links {
			    text-align: center;
			    position: absolute;
			    top: 0px;
			    right: 0px;
			    transition: all 0.3s;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-links ul {
			    margin: 0;
			    padding: 0;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-links ul li {
			    list-style: none;
			    display: block;
			    text-align: center;
			    overflow: hidden;
			    margin-bottom: 5px;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a {
			    text-align: center;
			    display: block;
			    overflow: hidden;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a.quick_view {
				font-size:15px;
				width: 35px;
				height: 35px;
				line-height: 35px;
			    background: <?php echo esc_attr( $pic_smartwoo_quick_view_color ); ?>;
			    color: <?php echo esc_attr( $pic_smartwoo_quick_icon_color ); ?>;
			    text-align: center;
			    display: block;
			    padding: 0;
			    margin: 0;
			    border:0;
			    border-radius: 0;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a:hover,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-links ul li a.quick_view:hover {
				background: <?php echo esc_attr( $pic_smartwoo_quick_hview_color ); ?>;
				color: <?php echo esc_attr( $pic_smartwoo_quick_hicon_color ); ?>;
			}		
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content{
			    padding:20px;
			    text-align: center;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating{
				display: inline-flex;
			    overflow: hidden;
			    position: relative;
			    height: 16px;
			    font-size: <?php echo esc_attr( $pic_smartwoo_ratings_icon_size ); ?>px;
			    line-height: 15px;
			    width: 5.4em;
			    font-family: 'star';
			    font-weight: 400;
			    margin-bottom: 0px;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating:before {
			    content: "\53\53\53\53\53";
			    opacity: .25;
			    float: left;
			    top: 0;
			    left: 0;
			    position: absolute;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating span {
			    overflow: hidden;
			    float: left;
			    top: 0;
			    left: 0;
			    position: absolute;
			    padding-top: 1.5em;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .rating span:before {
			    content: "\53\53\53\53\53";
			    top: 0;
			    position: absolute;
			    left: 0;
			    color: <?php echo esc_attr( $pic_smartwoo_ratings_icon_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content h3{
				font-size: <?php echo esc_attr( $pic_smartwoo_title_font_size ); ?>px;
				color: <?php echo esc_attr( $pic_smartwoo_title_color ); ?>;
				text-transform:<?php echo esc_attr( $pic_smartwoo_title_transform ); ?> ;
				font-style: <?php echo esc_attr( $pic_smartwoo_title_fontstyle ); ?>;
				font-weight: 700;
			    margin: 0 0 8px;
			    transition: all 0.3s ease 0s;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content h3 a{
				font-size: <?php echo esc_attr( $pic_smartwoo_title_font_size ); ?>px;
				color: <?php echo esc_attr( $pic_smartwoo_title_color ); ?>;
				text-transform:<?php echo esc_attr( $pic_smartwoo_title_transform ); ?>;
				font-style: <?php echo esc_attr( $pic_smartwoo_title_fontstyle ); ?>;
				font-weight: 700;
			    text-decoration: none;
			    outline: none;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content h3 a:hover{
			    color:<?php echo esc_attr( $pic_smartwoo_hover_title_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .product-content .price {
				font-size: <?php echo esc_attr( $pic_smartwoo_price_font_size ); ?>px;
				color: <?php echo esc_attr( $pic_smartwoo_price_font_color ); ?>;
				font-style: <?php echo esc_attr( $pic_smartwoo_price_fontstyle ); ?>;
			    margin: 0 0 5px;
			    display: block;
			    transition: all 0.5s ease 0s;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart{
			    position: absolute;
			    padding: 12px 15px;
			    text-transform: uppercase;
			    text-align: center;
			    width: 100%;
			    opacity: 0;
			    bottom: 20px;
			    left: 0;
			    transition: all .3s ease-in-out;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid:hover .picsmartwoo-add-to-cart{
			    opacity: 1;
			    bottom: 0px;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart p {
			    border: 0 !important;
			    padding: 0 !important;
			    margin: 0 !important;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_external,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_grouped,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_simple,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.added_to_cart.wc-forward,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.add_to_cart_button {
			    font-size: <?php echo esc_attr( $pic_smartwoo_cart_font_size ); ?>px;
				text-transform:<?php echo esc_attr( $pic_smartwoo_cart_transform ); ?>;
				font-style: <?php echo esc_attr( $pic_smartwoo_cart_fontstyle ); ?>;
			    background: <?php echo esc_attr( $pic_smartwoo_cart_bg_color ); ?>;
			    color: <?php echo esc_attr( $pic_smartwoo_cart_color ); ?>;
			    line-height: 18px;
			    text-align: center;
			    font-weight: normal;
			    border: 1px solid <?php echo esc_attr( $pic_smartwoo_cart_border_color ); ?>;
			    border-radius: <?php echo esc_attr( $pic_smartwoo_cartbutton_style ); ?>px;
			    min-width: 80px;
			    padding: 10px 20px;
			    display: inline-block;
			    margin-top: 10px;
			    text-decoration: none;
			    outline: none;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_external:hover,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_grouped:hover,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_simple:hover,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.added_to_cart.wc-forward:hover,
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.add_to_cart_button:hover {
			    background: <?php echo esc_attr( $pic_smartwoo_cart_hbg_color ); ?>;
			    color: <?php echo esc_attr( $pic_smartwoo_cart_htitle_color ); ?>;
			    border: 1px solid <?php echo esc_attr( $pic_smartwoo_cart_hborder_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.button.product_type_simple.add_to_cart_button.ajax_add_to_cart.added {
			    display: none;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart a.added_to_cart.wc-forward{
			    background: <?php echo esc_attr( $pic_smartwoo_cart_bg_color ); ?>;
			}
			<?php if( $pic_smartwoo_saleribbon_style == 1 ){ ?>
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid span.onsale-text {
				    position: absolute;
				    left: -25px;
				    top: 10px;
				    background: <?php echo esc_attr( $pic_smartwoo_saleribbon_bg_color ); ?>;
				    width: 100px;
				    text-align: center;
				    color: <?php echo esc_attr( $pic_smartwoo_saleribbon_text_color ); ?>;
				    -webkit-transform: rotate(-45deg);
				    -moz-transform: rotate(-45deg);
				    -ms-transform: rotate(-45deg);
				    -o-transform: rotate(-45deg);
				    transform: rotate(-45deg);
				    z-index: 2;
				}
			<?php  }elseif( $pic_smartwoo_saleribbon_style == 2 ){ ?> 
				#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid span.onsale-text {
				    position: absolute;
				    left: 0px;
				    top: 0px;
				    background: <?php echo esc_attr( $pic_smartwoo_saleribbon_bg_color ); ?>;
				    padding: 2px 15px;
				    text-align: center;
				    color: <?php echo esc_attr( $pic_smartwoo_saleribbon_text_color ); ?>;
				    z-index: 2;
				}
			<?php } ?>
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .out-of-stock {
				position: absolute;
			    right: -33px;
			    top: 24px;
			    background: <?php echo esc_attr( $pic_smartwoo_salestock_bg_color ); ?>;
			    width: 140px;
			    text-align: center;
			    color: <?php echo esc_attr( $pic_smartwoo_salestock_text_color ); ?>;
			    -webkit-transform: rotate(45deg);
			    -moz-transform: rotate(45deg);
			    -ms-transform: rotate(45deg);
			    -o-transform: rotate(45deg);
			    transform: rotate(45deg);
			    z-index: 2;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist{
				width: 35px;
				height: 35px;
				line-height: 35px;
				text-align: center;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .picsmartwoo-add-to-cart div > a.button.yith-wcqv-button {
				display: none;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-add-to-wishlist-button-block{
				width: unset;
				margin:unset;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a{
				background: <?php echo esc_attr( $pic_smartwoo_wishlist_bg_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a:hover{
				background: <?php echo esc_attr( $pic_smartwoo_wishlist_hbg_color ); ?>;
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_hicon_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-to-wishlist{
				margin: 0;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .yith-wcwl-wishlistaddedbrowse a:before {
			    content: "\f004";
			    color: <?php echo esc_attr( $pic_smartwoo_wishlist_active_color ); ?>;
			    width: 35px;
			    height: 35px;
			    font-size: 20px;
			    line-height: 35px;
			    font-family: 'FontAwesome';
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a span{
				display: none;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a i{
				margin:0;
				font-size:15px;
				line-height: 35px;
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_icon_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a:hover i{
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_hicon_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .yith-wcwl-wishlistaddedbrowse .feedback, 
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .yith-wcwl-wishlistexistsbrowse .feedback {
			    font-size: 0;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist svg{
				color: <?php echo esc_attr( $pic_smartwoo_wishlist_icon_color ); ?>;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist .yith-wcwl-add-button a{
				display: block;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a svg{
				margin-right: 0;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid .add-to-wishlist a{
				font-size: 0;
				width: 35px;
				height: 35px;
				line-height: 30px;
				top: 0;
				right: 0;
				position: absolute;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list {
			    margin: 0;
			    padding: 0;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list li {
			    list-style: none;
			    display: inline-block;
			    overflow: hidden;
			    margin-right: 5px;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list li a {
			    color: <?php echo esc_attr( $pic_smartwoo_cat_text_color ); ?>;
			    font-size: <?php echo esc_attr( $pic_smartwoo_cat_text_size ); ?>px;
			}
			#product-slider-area-<?php echo esc_attr( $postid ); ?> .product-grid ul.product-categories-list li a:hover {
			    color: <?php echo esc_attr( $pic_smartwoo_cat_hover_color ); ?>;
			}
		</style>

		<div id="product-slider-area-<?php echo esc_attr( $postid ); ?>" class="owl-carousel picproduct-slider" data-postid="<?php echo esc_attr( $postid ); ?>" data-items="<?php echo intval( $item_no ); ?>" data-loop="<?php echo esc_attr( $loop ); ?>" data-margin="<?php echo intval( $margin ); ?>" data-autoplay="<?php echo esc_attr( $autoplay ); ?>" data-autoplay-speed="<?php echo intval( $autoplay_speed ); ?>" data-autoplay-timeout="<?php echo intval( $autoplaytimeout ); ?>" data-stop-hover="<?php echo esc_attr( $stop_hover ); ?>" data-navigation="<?php echo esc_attr( $navigation ); ?>" data-autoheight="<?php echo esc_attr( $autoheight ); ?>" data-pagination="<?php echo esc_attr( $pagination ); ?>" data-itemsmobile="<?php echo intval( $itemsmobile ); ?>" data-itemsdesktopsmall="<?php echo intval( $itemsdesktopsmall ); ?>" data-itemsdesktop="<?php echo intval( $itemsdesktop ); ?>">
			<?php while ( $picsmartwoo->have_posts() ) : $picsmartwoo->the_post(); 
				global $product;
				?>
				<div class="product-grid">
					<div class="product-image">

			            <!-- Include Product Image -->
			            <?php include 'product-image.php'; ?>

						<!-- Product Links (Wishlist & Quick View) -->
						<div class="product-links">
						    <ul>
					            <!-- Include Wishlist -->
					            <?php include 'product-add-wishlist.php'; ?>

					            <!-- Include Quick View -->
					            <?php include 'product-quick-views.php'; ?>
						    </ul>
						</div>

			            <!-- Include Sale Ribbon -->
			            <?php include 'product-sale-ribbon.php'; ?>

			            <!-- Include Stock Status -->
			            <?php include 'product-stock-status.php'; ?>

		                <!-- Include Add to Cart Button -->
		                <?php include 'product-add-to-cart.php'; ?>

					</div>
					<div class="product-content">

		                <!-- Include Product Categories -->
		                <?php include 'product-categories.php'; ?>

		                <!-- Product Rating Display (optional) -->
		                <?php include 'product-rating.php'; ?>

						<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>

		                <!-- Include Product Price -->
		                <?php include 'product-price.php'; ?>

					</div>
				</div>
			<?php endwhile; wp_reset_query(); ?>
		</div>
	<?php } ?>