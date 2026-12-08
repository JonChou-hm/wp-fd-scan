<?php

	/**
	 *	Comments Configs
	 *
	 *  @creaded    May 31, 2018
	 *  @updated    May 31, 2018
	 *
	 *  @package 	Gourmand Light
	 *  @since      Gourmand Light 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(
		'comments-type' => array(
			'default'	=> 'classic',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'fb-nr-comments' => array(
			'default'	=> 5,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
