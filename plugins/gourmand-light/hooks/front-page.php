<?php


	/**
	 *  Overwrite Front Page Class
	 */

	function gourmand_light_front_page_class( $classes )
	{
		if( gourmand_mod::get( 'front-page-content' ) )
			$classes .= " sections";

		return trim( $classes );
	}

	add_filter( 'gourmand_front_page_class', 'gourmand_light_front_page_class' );

	/**
	 *  Overwrite Front Page Content Partial
	 */

	function gourmand_light_front_page_content( $partial )
	{
		if( gourmand_mod::get( 'front-page-content' ) )
			$partial = "templates/content/sections";

		return $partial;
	}

	add_filter( 'gourmand_front_page_content', 'gourmand_light_front_page_content' );
?>
