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

	// section settings
	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(
		// Custom Content Sections Option
		'front-page-content' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		// Appearance
		'front-page-content-space' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-bkg-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-gradient' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-gradient-bkg-color' => array(
			'default'	=> '#f7f7f7',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		/*'front-page-content-mask-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-mask-transp' => array(
			'default'	=> 100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),*/

		// Decoration
		'front-page-content-decors' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-decors-color' => array(
			'default'	=> '#000000',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-decors-transp' => array(
			'default'	=> 10,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Title
		'front-page-content-titles-color' => array(
			'default'	=> '#233141',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-titles-transp' => array(
			'default'	=>  100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// SubTitle
		'front-page-content-subtitles-color'  => array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-subtitles-transp'  => array(
			'default'	=> 100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		/*'front-page-content-subtitles-max-width'  => array(
			'default'	=> 600,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),*/

		// Description
		'front-page-content-descs-color'  => array(
			'default'	=> '#555555',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-descs-transp' => array(
			'default'	=> 100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		)
	));

	gourmand_config::set( 'theme-mods', $cfgs );

?>
