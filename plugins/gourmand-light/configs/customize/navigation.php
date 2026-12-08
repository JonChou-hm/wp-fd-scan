<?php

	/**
	 *	Navigation Over Header Banner Configs
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(

		// General
		'nav-over-header-bkg' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'nav-over-header-bkg-color' => array(
			'default'	=> '#000000',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-bkg-transp' => array(
			'default'	=> 30,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'nav-over-header-delimiter' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'nav-over-header-decor-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-decor-transp' => array(
			'default'	=> 15,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Site Identity
		'nav-over-header-site-title-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-site-title-transp' => array(
			'default'	=> 85,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'nav-over-header-site-title-h-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-site-title-h-transp' => array(
			'default'	=> 100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Tagline
		'nav-over-header-tagline-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-tagline-transp' => array(
			'default'	=> 60,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'nav-over-header-tagline-h-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-tagline-h-transp' => array(
			'default'	=> 90,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Menu
		'nav-over-header-link-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-link-transp' => array(
			'default'	=> 80,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'nav-over-header-link-h-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-link-h-transp' => array(
			'default'	=> 100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'nav-over-header-current-link-color' => array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'nav-over-header-current-link-transp' => array(
			'default'	=> 100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
