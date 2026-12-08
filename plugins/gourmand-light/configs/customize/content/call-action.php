<?php

	/**
	 *	Call Action Default Configs
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(
		'front-page-content-call-action' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Appearance
		'front-page-content-call-action-space' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-space' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-call-action-between-space' => array(
			'default'	=> 60,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-call-action-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-gradient' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-gradient-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		/*'front-page-content-call-action-mask' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-mask-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-mask-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),*/

		//	Decoration
		'front-page-content-call-action-decor' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-decor-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-decor-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Title
		'front-page-content-call-action-title' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-title-text' => array(
			'default'	=> sprintf( __( 'How its %1$s', 'gourmand-light' ), '<span class="accent-color">' . __( 'Work', 'gourmand-light' ) . '</span>' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),
		'front-page-content-call-action-title-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-title-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	SubTitle
		'front-page-content-call-action-subtitle' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-subtitle-text' => array(
			'default'	=> __( 'WordPress Food Solutions', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-call-action-subtitle-max-width'  => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-call-action-subtitle-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-subtitle-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Description
		'front-page-content-call-action-desc' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-desc-text' => array(
			'default'	=> '<em>' . __( 'We’ve created the product that will help your business look even better', 'gourmand-light' ) . '</em>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-call-action-desc-max-width' => array(
			'default'	=> 400,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-call-action-desc-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-desc-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		// Icon
		'front-page-content-call-action-icon-size' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-call-action-icon-style' => array(
			'default'	=> 'circled',
			'sanitize'	=> array( 'gourmand_esc', 'figures' )
		),

		//	Buttons
		//	Button1
		'front-page-content-call-action-btn-1' => array(
			'default' 	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-btn-1-label' => array(
			'default' 	=> __( 'Upgrade to PRO', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-call-action-btn-1-desc' => array(
			'default' 	=> __( 'Gourmand - WordPress Food Solutions', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-call-action-btn-1-url' => array(
			'default' 	=> 'http://mythem.es/item/gourmand/?utm_source=gourmand-food&utm_medium=customer-website&utm_campaign=analiza-tema&utm_content=button',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-call-action-btn-1-target' => array(
			'default' 	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-btn-1-size' => array(
			'default' 	=> '',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-call-action-btn-1-color' => array(
			'default' 	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-1-h-color' => array(
			'default' 	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-1-bkg-color' => array(
			'default' 	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-1-bkg-h-color' => array(
			'default' 	=> '#233141',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-1-style' => array(
			'default' 	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-btn-1-bordered-color' => array(
			'default' 	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-1-bordered-h-color' => array(
			'default' 	=> '#233141',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),

		//	Button 2
		'front-page-content-call-action-btn-2-size' => array(
			'default' 	=> 'large',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-call-action-btn-2-color' => array(
			'default' 	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-2-h-color' => array(
			'default' 	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-2-bkg-color' => array(
			'default' 	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-2-bkg-h-color' => array(
			'default' 	=> '#233141',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-2-style' => array(
			'default' 	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-btn-2-bordered-color' => array(
			'default' 	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-2-bordered-h-color' => array(
			'default' 	=> '#233141',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),

		//	Button 3
		'front-page-content-call-action-btn-3-size' => array(
			'default' 	=> 'large',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'front-page-content-call-action-btn-3-color' => array(
			'default' 	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-3-h-color' => array(
			'default' 	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-3-bkg-color' => array(
			'default' 	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-3-bkg-h-color' => array(
			'default' 	=> '#233141',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-3-style' => array(
			'default' 	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-btn-3-bordered-color' => array(
			'default' 	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-call-action-btn-3-bordered-h-color' => array(
			'default' 	=> '#233141',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),

		// Media
		'front-page-content-call-action-media-nav-url' => array(
			'default' 	=> 'http://mythem.es/item/gourmand/?utm_source=gourmand-food&utm_medium=customer-website&utm_campaign=analiza-tema&utm_content=image',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-call-action-media-nav-target' => array(
			'default' 	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-call-action-media' => array(
			'default' 	=> esc_url( get_template_directory_uri() . '/assets/theme/img/gourmand.jpg' ),
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
