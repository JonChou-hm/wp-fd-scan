<?php

	/**
	 *	About Content Section
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(
		'front-page-content-about' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Appearance
		'front-page-content-about-space' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-space' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-about-between-space' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-about-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-gradient' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-gradient-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		/*'front-page-content-about-mask' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-mask-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-mask-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),*/

		//	Decoration
		'front-page-content-about-decor' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-decor-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-decor-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Title
		'front-page-content-about-title' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-title-text' => array(
			'default'	=> sprintf( __( 'Restaurant %1s', 'gourmand-light' ), '<span class="accent-color">' . __( 'Story', 'gourmand-light' ) . '</span>' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),
		'front-page-content-about-title-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-title-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	SubTitle
		'front-page-content-about-subtitle' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-subtitle-text' => array(
			'default'	=> __( 'More About Us', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-about-subtitle-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-subtitle-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-about-subtitle-max-width'  => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		//	Description
		'front-page-content-about-desc-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-desc-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-about-desc-max-width' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		// Section Icon
		'front-page-content-about-icon-size' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-about-icon-style' => array(
			'default'	=> 'circled',
			'sanitize'	=> array( 'gourmand_esc', 'figures' )
		),

		// Column 1
		// Small Title
		'front-page-content-about-col-1' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-1-small-title' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-1-small-title-text' => array(
			'default'	=> __( 'Speciality of the House', 'gourmand-light' ),
		 	'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-about-col-1-small-title-max-width' => array(
			'default'	=> 506,
		 	'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-about-col-1-small-title-color' => array(
			'default'	=> '#999999',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-1-small-title-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Strong Title
		'front-page-content-about-col-1-strong-title' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-1-strong-title-text' => array(
			'default'	=> __( 'Discover our Tasty Meals', 'gourmand-light' ),
		 	'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-about-col-1-strong-title-max-width' => array(
			'default'	=> 506,
		 	'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-about-col-1-strong-title-color' => array(
			'default'	=> '#333333',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-1-strong-title-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Description
		'front-page-content-about-col-1-desc' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-1-desc-text' => array(
			'default' 	=> 	'<p><em>' . __( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Proin scelerisque elit ante, in malesuada nisi ullamcorper eu. Sed ullamcorper et nisi sed volutpat commodo elit eget erat consectetur feugiat.', 'gourmand-light' ) . '</em></p>' .
							'<p><em>' . __( 'Aenean pulvinar, erat consequat pulvinar luctus, odio lacus porttitor turpis, sed varius lorem est a enim.', 'gourmand-light' ) . '</em></p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-about-col-1-desc-color'  => array(
			'default'	=> '#666666',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-1-desc-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Button
		'front-page-content-about-col-1-btn' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-1-btn-label'  => array(
			'default'	=> __( 'Button Label', 'gourmand-light' ),
		 	'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-about-col-1-btn-url' => array(
			'default'	=> null,
		 	'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-about-col-1-btn-size' => array(
			'default'	=> '', // default value
		 	'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-about-col-1-btn-bordered-color' => array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-1-btn-bordered-h-color' => array(
			'default'	=> '#233141',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),

		// Column 2
		'front-page-content-about-col-2' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-2-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/about-story.jpg',
		 	'sanitize'	=> array( 'gourmand_esc', 'url' )
		),

		// Title
		'front-page-content-about-col-2-title' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-2-title-text' => array(
			'default'	=> __( 'Our Restaurant Story', 'gourmand-light' ),
		 	'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-about-col-2-title-color' => array(
			'default'	=> '#333333',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-2-title-h-color' => array(
			'default'	=> '#333333',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-2-title-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-about-col-2-title-h-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Description
		'front-page-content-about-col-2-desc' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-2-desc-text'  => array(
			'default'	=> '<p>' . __( 'Sed pellentesque neque et tellus feugiat malesuada. Nulla pharetra diam non risus tincidunt, quis imperdiet erat varius. Nulla odio risus, placerat scelerisque nibh nec, tristique elementum lectus.', 'gourmand-light' ) . '</p>',
		 	'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-about-col-2-desc-color'  => array(
			'default'	=> '#666666',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-2-desc-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Column 3
		'front-page-content-about-col-3' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-3-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/about-chef.jpg',
		 	'sanitize'	=> array( 'gourmand_esc', 'url' )
		),

		// Title
		'front-page-content-about-col-3-title' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-3-title-text' => array(
			'default'	=> __( 'About our Master Chef', 'gourmand-light' ),
		 	'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-about-col-3-title-color' => array(
			'default'	=> '#333333',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-3-title-h-color' => array(
			'default'	=> '#333333',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-3-title-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-about-col-3-title-h-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Description
		'front-page-content-about-col-3-desc' => array(
			'default'	=> true,
		 	'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-about-col-3-desc-text'  => array(
			'default'	=> '<p>' . __( 'Sed pellentesque neque et tellus feugiat malesuada. Nulla pharetra diam non risus tincidunt, quis imperdiet erat varius. Nulla odio risus, placerat scelerisque nibh nec, tristique elementum lectus.', 'gourmand-light' ) . '</p>',
		 	'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-about-col-3-desc-color'  => array(
			'default'	=> '#666666',
		 	'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-about-col-3-desc-transp' => array(
			'default'	=> 100,
		 	'sanitize'	=> array( 'gourmand_esc', 'percent' )
		)
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
