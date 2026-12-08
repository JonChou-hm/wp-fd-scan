<?php

	/**
	 *	Theme Support and Configs
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'images-sizes' ), array(
		'gourmand-header' => array(
			'width' 	=> 2560,
			'height'	=> 1440,
			'crop' 		=> true
		),
		'gourmand-1680' => array(
			'width' 	=> 1680,
			'height'	=> 945,
			'crop' 		=> true
		),
		'gourmand-1440' => array(
			'width' 	=> 1440,
			'height'	=> 810,
			'crop' 		=> true
		),
		'gourmand-1280' => array(
			'width' 	=> 1280,
			'height'	=> 720,
			'crop' 		=> true
		),
		'gourmand-1024' => array(
			'width' 	=> 1024,
			'height'	=> 580,
			'crop' 		=> true
		)
	));

	gourmand_config::set( 'images-sizes', $cfgs );
?>
