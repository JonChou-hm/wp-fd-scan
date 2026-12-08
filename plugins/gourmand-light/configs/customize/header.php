<?php

	/**
	 *	Header Configs
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(

		//	Templates
		//	Front Page
		'header-front-page' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-front-page-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Blog
		'header-blog' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-blog-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-blog-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Category
		'header-category' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-category-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-category-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Tag
		'header-tag' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-tag-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-tag-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Author
		'header-author' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-author-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-author-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Search
		'header-search' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-search-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-search-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Archive
		'header-archive' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-archive-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-archive-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	404
		'header-404' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-404-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-404-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Single Post
		'header-post' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-post-media' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-post-no-media' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-post-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-post-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Single Page
		'header-page' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-page-media' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-page-no-media' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-page-tmp-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-page-additional' => array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		// Appearance
		'header-nav-over-banner'		=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-percent-height'		=> array(
			'default'	=> 60,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'header-bkg-color'			=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-mask'				=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-mask-color'			=> array(
			'default'	=> '#000000',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-mask-transp'			=> array(
			'default'	=> 40,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'header-align'			=> array(
			'default'	=> 'center',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'header-v-align'			=> array(
			'default'	=> 'middle',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),

		//	Media

		//	Logo
		'header-logo-max-width'		=> array(
			'default'	=> 450,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		//	Small Title
		'header-small-title'			=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-small-title-text'	=> array(
			'default'	=> __( 'WordPress Food Solutions', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-small-title-max-width'	=> array(
			'default'	=> 450,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'header-small-title-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-small-title-transp'	=> array(
			'default'	=> 80,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Strong Title
		'header-strong-title'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-strong-title-text'	=> array(
			'default'	=> __( 'Gourmand clean Design', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-strong-title-max-width'	=> array(
			'default'	=> 650,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'header-strong-title-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-strong-title-transp'	=> array(
			'default'	=> 100,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Description
		'header-description'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-description-text'	=> array(
			'default'	=>  __( 'A lot of ready one click Setup Custom Sections. Not need Code Knowledges to Grow Up your Business or Startup', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-description-max-width'	=> array(
			'default'	=> 470,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'header-description-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-description-transp'	=> array(
			'default'	=> 90,
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Buttons
		//	Button 1
		'header-btn-1'	=> array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-btn-1-label'	=> array(
			'default'	=> __( 'Button Label 1', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-btn-1-desc'	=> array(
			'default'	=> __( 'button label 1', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-btn-1-url'	=> array(
			'default'	=> null,
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'header-btn-1-size'	=> array(
			'default'	=> 'large',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'header-btn-1-style'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-btn-1-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-1-h-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-1-bkg-color'	=> array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-1-bkg-h-color'	=> array(
			'default'	=> '#454545',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-1-bordered-color'	=> array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-1-bordered-h-color'	=> array(
			'default'	=> '#454545',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-1-target'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Button 2
		'header-btn-2'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-btn-2-label'	=> array(
			'default'	=> __( 'Button Label 2', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-btn-2-desc'	=> array(
			'default'	=> __( 'button label 2', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-btn-2-url'	=> array(
			'default'	=> null,
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'header-btn-2-size'	=> array(
			'default'	=> '',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'header-btn-2-style'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-btn-2-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-2-h-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-2-bkg-color'	=> array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-2-bkg-h-color'	=> array(
			'default'	=> '#454545',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-2-bordered-color'	=> array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-2-bordered-h-color'	=> array(
			'default'	=> '#454545',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-2-target'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Button 3
		'header-btn-3'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-btn-3-label'	=> array(
			'default'	=> __( 'Button Label 3', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-btn-3-desc'	=> array(
			'default'	=> __( 'button label 3', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'header-btn-3-url'	=> array(
			'default'	=> null,
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'header-btn-3-size'	=> array(
			'default'	=> '',
			'sanitize'	=> array( 'gourmand_esc', 'attr' )
		),
		'header-btn-3-style'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'header-btn-3-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-3-h-color'	=> array(
			'default'	=> '#ffffff',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-3-bkg-color'	=> array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-3-bkg-h-color'	=> array(
			'default'	=> '#454545',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-3-bordered-color'	=> array(
			'default'	=> gourmand_mod::get( 'accent-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-3-bordered-h-color'	=> array(
			'default'	=> '#454545',
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'header-btn-3-target'	=> array(
			'default'	=> false,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
