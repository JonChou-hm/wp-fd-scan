<?php

	/**
	 *	Services Config Section
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(

		'front-page-content-services' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Appearance
		'front-page-content-services-space' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-space' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-services-between-space' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-services-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-services-gradient' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-gradient-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		/*'front-page-content-services-mask' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-mask-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-services-mask-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),*/

		//	Decoration
		'front-page-content-services-decor' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-decor-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-services-decor-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Title
		'front-page-content-services-title' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-title-text' => array(
			'default'	=> sprintf( __( 'Our %1s', 'gourmand-light' ), '<span class="accent-color">' . __( 'Services', 'gourmand-light' ) . '</span>' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),
		'front-page-content-services-title-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-services-title-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	SubTitle
		'front-page-content-services-subtitle' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-subtitle-text' => array(
			'default'	=> __( 'What we 0ffer', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-services-subtitle-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-services-subtitle-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-services-subtitle-max-width'  => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		//	Description
		'front-page-content-services-desc-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-services-desc-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-services-desc-max-width' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		// Section Icon
		'front-page-content-services-icon-size' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-services-icon-style' => array(
			'default'	=> 'circled',
			'sanitize'	=> array( 'gourmand_esc', 'figures' )
		),

		//	Services
		'front-page-content-services-nr-cols' => array(
			'default'	=> 4,
			'sanitize'	=> array( 'gourmand_esc', 'cols' )
		),

		//	Service 1
		'front-page-content-services-1' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-1-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/service-birthdays.jpg',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-services-1-title' => array(
			'default'	=> __( 'Birthdays', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-services-1-desc' => array(
			'default'	=> '<p>' . __( 'Aliquam posuere turpis nec ultrices scelerisque. Nullam fringilla orci odio, quis bibendum metus congue sit amet.', 'gourmand-light' ) . '</p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),

		//	Service 2
		'front-page-content-services-2' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-2-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/service-anniversaries.jpg',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-services-2-title' => array(
			'default'	=> __( 'Anniversaries', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-services-2-desc' => array(
			'default'	=> '<p>' . __( 'Aliquam posuere turpis nec ultrices scelerisque. Nullam fringilla orci odio, quis bibendum metus congue sit amet.', 'gourmand-light' ) . '</p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),

		//	Service 3
		'front-page-content-services-3' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-3-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/service-baby-showers.jpg',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-services-3-title' => array(
			'default'	=> __( 'Baby Showers', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-services-3-desc' => array(
			'default'	=> '<p>' . __( 'Aliquam posuere turpis nec ultrices scelerisque. Nullam fringilla orci odio, quis bibendum metus congue sit amet.', 'gourmand-light' ) . '</p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),

		//	Service 4
		'front-page-content-services-4' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-services-4-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/service-others.jpg',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-services-4-title' => array(
			'default'	=> __( 'Other Services', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-services-4-desc' => array(
			'default'	=> '<p>' . __( 'Aliquam posuere turpis nec ultrices scelerisque. Nullam fringilla orci odio, quis bibendum metus congue sit amet.', 'gourmand-light' ) . '</p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
