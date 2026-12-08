<?php

	/**
	 *	Features Config Section
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	// section settings
	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(

		'front-page-content-features' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Appearance
		'front-page-content-features-space' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-space' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-features-between-space' => array(
			'default'	=> 56,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-features-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-features-gradient' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-gradient-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		/*'front-page-content-features-mask' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-mask-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-features-mask-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),*/

		// Section Decoration
		'front-page-content-features-decor' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-decor-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-features-decor-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Title
		'front-page-content-features-title' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-title-text' => array(
			'default'	=> sprintf( __( 'Gourmand %1s', 'gourmand-light' ), '<span class="accent-color">' . __( 'Features', 'gourmand-light' ) . '</span>' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),
		'front-page-content-features-title-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-features-title-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	SubTitle
		'front-page-content-features-subtitle' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-subtitle-text' => array(
			'default'	=> __( 'Perfect for your Website', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-features-subtitle-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-features-subtitle-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		/*'front-page-content-features-subtitle-max-width' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),*/

		//	Description
		'front-page-content-features-desc' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-desc-text' => array(
			'default'	=> '<em>' . __( 'multipurpose design, high quality and multiple premium features in one free WordPress Theme', 'gourmand-light' ) . '</em>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-features-desc-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-features-desc-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-features-desc-max-width' => array(
			'default'	=> 410,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		//	Icon
		'front-page-content-features-icon' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-icon-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/gourmand-icon.png',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-features-icon-size' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-features-icon-style' => array(
			'default'	=> 'circled',
			'sanitize'	=> array( 'gourmand_esc', 'figures' )
		),

		// Features
		'front-page-content-features-nr-cols'	=> array(
			'default'	=> 2,
			'sanitize'	=> array( 'gourmand_esc', 'cols' )
		),

		// Feature 1
		'front-page-content-features-1'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-1-icon' => array(
			'default'	=> 'gourmand-icon-sliders',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-features-1-title' => array(
			'default'	=> __( 'Many Components', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-features-1-desc' => array(
			'default'	=> __( 'There are a lot of different components that will help you to make a perfect suit for startup project with theme Gourmand.', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),

		// Feature 2
		'front-page-content-features-2'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-2-icon' => array(
			'default'	=> 'gourmand-icon-website',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-features-2-title' => array(
			'default'	=> __( 'Block Model', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-features-2-desc' => array(
			'default'	=> __( 'With Gourmand WordPress Solution you can easily combine components in a variety of ways for different projects.', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),

		// Feature 3
		'front-page-content-features-3'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-3-icon' => array(
			'default'	=> 'gourmand-icon-chart-pie-2',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-features-3-title' => array(
			'default'	=> __( 'Money Economy', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-features-3-desc' => array(
			'default'	=> __( 'With Gourmand Theme you do not need to re-invest in a new theme whenever you want to implement new ideas.', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),

		// Feature 4
		'front-page-content-features-4'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-4-icon' => array(
			'default'	=> 'gourmand-icon-back-in-time',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-features-4-title' => array(
			'default'	=> __( 'Save your Time', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-features-4-desc' => array(
			'default'	=> __( 'Gourmand Theme allow you focus on generating new ideas for your business. Take a break from the daily routine.', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),

		// Feature 5
		'front-page-content-features-5'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-5-icon' => array(
			'default'	=> 'gourmand-icon-paper-plane-empty',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-features-5-title' => array(
			'default'	=> __( 'Responsive Layout', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-features-5-desc' => array(
			'default'	=> __( 'We haven’t forgotten about responsive layout. With Gourmand you can create a website with full mobile support.', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),

		// Feature 6
		'front-page-content-features-6'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-features-6-icon' => array(
			'default'	=> 'gourmand-icon-star',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-features-6-title' => array(
			'default'	=> __( 'Easy to Use', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-features-6-desc' => array(
			'default'	=> __( 'Gourmand propose you Solutions with a lot of ready one click Setup Custom Sections and many others Features.', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		)
	));


	gourmand_config::set( 'theme-mods', $cfgs );
?>
