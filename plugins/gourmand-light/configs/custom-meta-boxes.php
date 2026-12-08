<?php

	/**
	 *	Custom Meta Boxes Configs
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	mythemes
	 *  @since      mythemes 0.0.2
	 *  @version    0.0.1
	 */

	$header = array(
		'title' 	=> __( 'Custom Header', 'gourmand-light' ),
		'context' 	=> 'gourmand_after_title',
		'priority' 	=> 'high',
		'callback'	=> 'gourmand_light_meta_header',
		'save'		=> 'gourmand_light_meta_save_header',
		'args' 		=> null,
	);

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'custom-meta-boxes' ), array(
		'gourmand-food-menu' => array(
			'gourmand-dishes-manager' => array(
				'title' 	=> __( 'Dishes Manager', 'gourmand-light' ),
			    'context' 	=> 'normal',
			    'priority' 	=> 'high',
				'callback'	=> 'gourmand_light_meta_dishes_manager',
				'save'		=> 'gourmand_light_meta_save_dishes_manager',
				'args' 		=> null,
			)
		),
		'post'	=> array(
			'gourmand-header' => $header
		),
		'page'	=> array(
			'gourmand-additional' => array(
				'title' 	=> __( 'Additional', 'gourmand-light' ),
			    'context' 	=> 'gourmand_after_title',
			    'priority' 	=> 'high',
				'callback'	=> 'gourmand_light_meta_additional',
				'save'		=> 'gourmand_light_meta_save_additional',
				'args' 		=> null,
			),
			'gourmand-header' => $header
		)
	));

	gourmand_config::set( 'custom-meta-boxes', $cfgs );
?>
