<?php

	/**
	 *	Customize Section - Header ( WP Default - Header Image)
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_customize_section__header( $wp_customize )
	{
		$wp_customize -> remove_control( 'header_image' );
		$wp_customize -> remove_control( 'header_video' );
		$wp_customize -> remove_control( 'external_header_video' );

		$section = new gourmand_customize_section( 'header_image', array(
			'title'		=> __( 'Header', 'gourmand-light' ),
			'priority'	=> 25
		), $wp_customize );

			/**
			 *	Header:
			 *
			 *	Templates, Appearance, Media, Logo, Small Title,
			 *	Strong Title, Description and Buttons
			 */

			$header = new gourmand_light_customize_header_partial( 'header', $section );
			$section = $header -> add();
	}

	add_action( 'customize_register', 'gourmand_light_customize_section__header' );
?>
