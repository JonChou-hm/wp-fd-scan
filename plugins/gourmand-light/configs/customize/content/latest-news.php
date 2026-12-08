<?php

	/**
	 *	Delivery Config Section
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(
		'front-page-content-latest-news' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-latest-news-nr-articles' => array(
			'default'	=> 6,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-latest-news-nr-cols' => array(
			'default'	=> 3,
			'sanitize'	=> array( 'gourmand_esc', 'cols' )
		),
		'front-page-content-latest-news-masonry' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Appearance
		'front-page-content-latest-news-space' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-space' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-latest-news-between-space' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-latest-news-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-latest-news-gradient' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-latest-news-gradient-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		/*'front-page-content-latest-news-mask' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-latest-news-mask-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-latest-news-mask-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),*/

		//	Decoration
		'front-page-content-latest-news-decor' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-latest-news-decor-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-latest-news-decor-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Title
		'front-page-content-latest-news-title' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-latest-news-title-text' => array(
			'default'	=> sprintf( __( 'Gourmand %1s', 'gourmand-light' ), '<span class="accent-color">' . __( 'Stories', 'gourmand-light' ) . '</span>' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),
		'front-page-content-latest-news-title-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-latest-news-title-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	SubTitle
		'front-page-content-latest-news-subtitle' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-latest-news-subtitle-text' => array(
			'default'	=> __( 'Latest from Our Blog', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-latest-news-subtitle-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-latest-news-subtitle-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-latest-news-subtitle-max-width'  => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		//	Description
		'front-page-content-latest-news-desc' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-latest-news-desc-text' => array(
			'default'	=> '<em>' . __( 'Discover news from our Blog you can found something interesting for you', 'gourmand-light' ) . '</em>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-latest-news-desc-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-latest-news-desc-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-latest-news-desc-max-width' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		// Section Icon
		'front-page-content-latest-news-icon-size' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-latest-news-icon-style' => array(
			'default'	=> 'circled',
			'sanitize'	=> array( 'gourmand_esc', 'figures' )
		),
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
