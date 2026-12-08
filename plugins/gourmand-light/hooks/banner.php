<?php
	/**
 	 *	Singular Google Map Header
 	 */

	add_filter( 'gourmand_nav_classes', array( 'gourmand_light_header', 'nav_classes' ) );

	function gourmand_light_header_singular_classes( $classes, $post )
	{
		$type = esc_attr( gourmand_meta::val( $post -> ID, 'gourmand-header-type' ) );

		if( !empty( $type ) && $type !== 'default' )
			$classes .= ' ' . $type;

		return trim( esc_attr( $classes ) );
	}

	add_filter( 'gourmand_header_singular_classes', 'gourmand_light_header_singular_classes', 10, 2 );


	function gourmand_light_header_singular_media( $partial, $post )
	{
		$type = esc_attr( gourmand_meta::val( $post -> ID, 'gourmand-header-type' ) );

		if( !empty( $type ) && in_array( $type, array( 'gmap' ) ) )
			$partial = 'templates/header/banners/media/singular-' . $type ;

		return trim( esc_attr( $partial ) );
	}

	add_filter( 'gourmand_header_singular_media', 'gourmand_light_header_singular_media', 10, 2 );


	function gourmand_light_header_singular_content( $partial, $post )
	{
		$type = esc_attr( gourmand_meta::val( $post -> ID, 'gourmand-header-type' ) );

		if( !empty( $type ) ){

			// Google Map Header
			if( $type == 'gmap' )
				$partial = null;
		}

		return trim( esc_attr( $partial ) );
	}

	add_filter( 'gourmand_header_singular_content', 'gourmand_light_header_singular_content', 10, 2 );
