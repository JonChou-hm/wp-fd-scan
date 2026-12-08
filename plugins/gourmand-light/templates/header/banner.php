<?php
	/**
	 *  Default Header Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017

	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$template_partial_media		= 'templates/header/banners/media/default';
	$template_partial_content 	= null;
	$classes 					= null;
	$w_classes 					= null;

	// for WordPress template - front-page.php
	if( is_page() && is_front_page() ){
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-front-page' ) )
			return;

		$classes 	= 'front-page';
		$w_classes 	= 'align-' . gourmand_mod::get( 'header-align' ) . ' vertical-align-' . gourmand_mod::get( 'header-v-align' );

		//	Additional Content
		if( gourmand_mod::get( 'header-front-page-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
	}

	// for WordPress template - index.php OR front-page.php
	else if( is_home() ){
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-blog' ) )
			return;

		$classes = 'blog';

		//	Blog Content
		if( gourmand_mod::get( 'header-blog-tmp-additional' ) )
			$template_partial_content = 'templates/header/banners/content/blog';

		//	Additional Content
		if( gourmand_mod::get( 'header-blog-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
 	}

	// for WordPress templates - single.php OR page.php
	else if( is_singular() ){
		global $post;

		$post_type = $post -> post_type;

		//	Break if Header is disabled
		if( !gourmand_light_header::singular_has_header( $post ) )
			return;

		$classes = apply_filters( 'gourmand_header_singular_classes', $post -> post_type, $post );

		// Singular Media
		if( gourmand_mod::get( "header-{$post_type}-media" ) )
			$template_partial_media = 'templates/header/banners/media/singular';

		//	Singular Content
		if( gourmand_mod::get( "header-{$post_type}-tmp-additional" ) )
			$template_partial_content = 'templates/header/banners/content/' . esc_attr( $post -> post_type );

		//	Additional Content
		if( gourmand_mod::get( "header-{$post_type}-additional" ) )
			$template_partial_content = 'templates/header/banners/content/default';

		$template_partial_media = apply_filters( 'gourmand_header_singular_media', $template_partial_media, $post );
		$template_partial_content = apply_filters( 'gourmand_header_singular_content', $template_partial_content, $post );
	}

 	// for WordPress template - category.php
 	else if( is_category() ){
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-category' ) )
			return;

		$classes = 'category';

		//	Blog Content
		if( gourmand_mod::get( 'header-category-tmp-additional' ) )
			$template_partial_content = 'templates/header/banners/content/category';

		//	Additional Content
		if( gourmand_mod::get( 'header-category-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
 	}

 	// for WordPress template - tag.php
 	else if( is_tag() ){
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-tag' ) )
			return;

		$classes = 'tag';

		//	Blog Content
		if( gourmand_mod::get( 'header-tag-tmp-additional' ) )
			$template_partial_content = 'templates/header/banners/content/tag';

		//	Additional Content
		if( gourmand_mod::get( 'header-tag-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
 	}

 	// for WordPress template - search.php
 	else if( is_search() ){
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-search' ) )
			return;

		$classes = 'search';

		//	Blog Content
		if( gourmand_mod::get( 'header-search-tmp-additional' ) )
			$template_partial_content = 'templates/header/banners/content/search';

		//	Additional Content
		if( gourmand_mod::get( 'header-search-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
 	}

	// for WordPress template - author.php
 	else if( is_author() ){
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-author' ) )
			return;

		$classes = 'author';

		//	Blog Content
		if( gourmand_mod::get( 'header-author-tmp-additional' ) )
			$template_partial_content = 'templates/header/banners/content/author';

		//	Additional Content
		if( gourmand_mod::get( 'header-author-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
 	}

	// for WordPress template - 404.php
 	else if( is_404() ){
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-404' ) )
			return;

		$classes = 'template-404';

		//	Blog Content
		if( gourmand_mod::get( 'header-404-tmp-additional' ) )
			$template_partial_content = 'templates/header/banners/content/404';

		//	Additional Content
		if( gourmand_mod::get( 'header-404-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
 	}

	// for WordPress template - archive.php
 	else{
		//	Break if Header is disabled
		if( !gourmand_mod::get( 'header-archive' ) )
			return;

		$classes = 'template-archive';

		//	Blog Content
		if( gourmand_mod::get( 'header-archive-tmp-additional' ) )
			$template_partial_content = 'templates/header/banners/content/archive';

		//	Additional Content
		if( gourmand_mod::get( 'header-archive-additional' ) )
			$template_partial_content = 'templates/header/banners/content/default';
 	}
?>

<section id="gourmand-header-partial" class="header-partial <?php echo esc_attr( apply_filters( 'gourmand_header_classes', $classes ) ); ?>" role="banner">

	<!-- Header Media - Image, Video, Audio, Slideshow or Google Map -->
	<?php gourmand_template::partial( $template_partial_media, esc_attr( apply_filters( 'gourmand_header_media', null ) ) ); ?>

	<!-- Header Content -->
	<?php if( !empty( $template_partial_content ) ) : ?>

		<div id="gourmand-header-wrapper" class="<?php echo esc_attr( $w_classes ); ?>">

			<?php gourmand_template::partial( $template_partial_content, esc_attr( apply_filters( 'gourmand_header_content', null ) ) ); ?>

		</div>

	<?php endif; ?>

</section>
