<?php

	/**
	 *	Antet Filters Hooks
	 */

	function gourmand_light_single_antet( $antet, $post )
	{
		$display    = gourmand_mod::get( 'header-post' );
		$tmp        = gourmand_mod::get( 'header-post-tmp-additional' );
		$additional = gourmand_mod::get( 'header-post-additional' );
		$media      = gourmand_mod::get( 'header-post-media' );
		$no_media   = gourmand_mod::get( 'header-post-no-media' );

		$thumbnail          = get_post( get_post_thumbnail_id( $post ) );
		$has_post_thumbnail = has_post_thumbnail( $post ) && isset( $thumbnail -> ID ) && wp_attachment_is( 'image', $thumbnail );

		$antet      = true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		if( $media && $no_media && !$has_post_thumbnail )
			$antet = true;

		// Header Type
		$type = esc_attr( gourmand_meta::val( $post -> ID, 'gourmand-header-type' ) );

		if( !empty( $type ) ){

			// Google Map Header
			if( $type == 'gmap' )
				$antet = true;
		}

		return $antet;
	}

	add_filter( 'gourmand_single_antet', 'gourmand_light_single_antet', 10, 2 );


	function gourmand_light_page_antet( $antet, $post )
	{
		$display    = gourmand_mod::get( 'header-page' );
		$tmp        = gourmand_mod::get( 'header-page-tmp-additional' );
		$additional = gourmand_mod::get( 'header-page-additional' );
		$media      = gourmand_mod::get( 'header-page-media' );
		$no_media   = gourmand_mod::get( 'header-page-no-media' );

		$thumbnail          = get_post( get_post_thumbnail_id( $post ) );
		$has_post_thumbnail = has_post_thumbnail( $post ) && isset( $thumbnail -> ID ) && wp_attachment_is( 'image', $thumbnail );

		$antet      = true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		if( $media && $no_media && !$has_post_thumbnail )
			$antet = true;

		// Header Type
		$type = esc_attr( gourmand_meta::val( $post -> ID, 'gourmand-header-type' ) );

		if( !empty( $type ) ){

			// Google Map Header
			if( $type == 'gmap' )
				$antet = true;
		}

		return $antet;
	}

	add_filter( 'gourmand_page_antet', 'gourmand_light_page_antet', 10, 2 );


	function gourmand_light_404_antet( $antet )
	{
		$display 	= gourmand_mod::get( 'header-404' );
		$tmp 		= gourmand_mod::get( 'header-404-tmp-additional' );
		$additional = gourmand_mod::get( 'header-404-additional' );

		$antet 		= true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		return $antet;
	}

	add_filter( 'gourmand_404_antet', 'gourmand_light_404_antet' );


	function gourmand_light_archive_antet( $antet )
	{
		$display 	= gourmand_mod::get( 'header-archive' );
		$tmp 		= gourmand_mod::get( 'header-archive-tmp-additional' );
		$additional = gourmand_mod::get( 'header-archive-additional' );

		$antet 		= true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		return $antet;
	}

	add_filter( 'gourmand_archive_antet', 'gourmand_light_archive_antet' );


	function gourmand_light_author_antet( $antet )
	{
		$display 	= gourmand_mod::get( 'header-author' );
		$tmp 		= gourmand_mod::get( 'header-author-tmp-additional' );
		$additional = gourmand_mod::get( 'header-author-additional' );

		$antet 		= true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		return $antet;
	}

	add_filter( 'gourmand_author_antet', 'gourmand_light_author_antet' );


	function gourmand_light_category_antet( $antet )
	{
		$display 	= gourmand_mod::get( 'header-category' );
		$tmp 		= gourmand_mod::get( 'header-category-tmp-additional' );
		$additional = gourmand_mod::get( 'header-category-additional' );

		$antet 		= true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		return $antet;
	}

	add_filter( 'gourmand_category_antet', 'gourmand_light_category_antet' );


	function gourmand_light_blog_antet( $antet )
	{
		$display 	= gourmand_mod::get( 'header-blog' );
		$tmp 		= gourmand_mod::get( 'header-blog-tmp-additional' );
		$additional = gourmand_mod::get( 'header-blog-additional' );

		$antet 		= true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		return $antet;
	}

	add_filter( 'gourmand_blog_antet', 'gourmand_light_blog_antet' );


	function gourmand_light_search_antet( $antet )
	{
		$display 	= gourmand_mod::get( 'header-search' );
		$tmp 		= gourmand_mod::get( 'header-search-tmp-additional' );
		$additional = gourmand_mod::get( 'header-search-additional' );

		$antet 		= true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		return $antet;
	}

	add_filter( 'gourmand_search_antet', 'gourmand_light_search_antet' );


	function gourmand_light_tag_antet( $antet )
	{
		$display 	= gourmand_mod::get( 'header-tag' );
		$tmp 		= gourmand_mod::get( 'header-tag-tmp-additional' );
		$additional = gourmand_mod::get( 'header-tag-additional' );

		$antet 		= true;

		if( $display && $tmp )
			$antet = false;

		if( $display && $additional )
			$antet = true;

		return $antet;
	}

	add_filter( 'gourmand_tag_antet', 'gourmand_light_tag_antet' );

	/**
	 *	Page SubTitle and Description
	 */

	function gourmand_light_after_title( $post )
	{
		$subtitle 		= gourmand_esc::text( gourmand_meta::val( $post -> ID, 'gourmand-subtitle' ) );
		$description	= gourmand_esc::text( gourmand_meta::val( $post -> ID, 'gourmand-description' ) );

		if( !empty( $subtitle ) )
			echo '<h2 class="subtitle">' . esc_html( $subtitle ) . '</h2>';

		if( !empty( $description ) )
			echo '<p class="description">' . esc_html( $description ) . '</p>';
	}

	add_action( 'gourmand_after_title', 'gourmand_light_after_title' );

	/**
	 *	Page Multiple Activity
	 */

	function gourmand_light_body_classes( $classes )
	{
		if( gourmand_light_header::has_header() )
			$classes .= ' has-header';

		return $classes;
	}

	add_filter( 'gourmand_body_class', 'gourmand_light_body_classes' );
?>
