<?php

	/**
	 *	Sections
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	// Front Page Content Sections
	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'front-page-sections' ), array(
		'features' 			=> array(
			'priority'	=> 10,
		),
		'about' 			=> array(
			'priority'	=> 20,
		),
		'call-action'		=> array(
			'priority'	=> 60,
		),
		'services'			=> array(
			'priority'	=> 70,
		),
		'chef-menu' 		=> array(
			'priority'	=> 80,
		),
		'testimonials'		=> array(
			'priority'	=> 100,
		),
		'reservation'		=> array(
			'priority'	=> 110,
		),
		'latest-news' 		=> array(
			'priority'	=> 150,
		),
		'contact' 			=> array(
			'priority'	=> 160,
		)
	));

	gourmand_config::set( 'front-page-sections', gourmand_config::sksort( $cfgs, 'priority', true ) );
?>
