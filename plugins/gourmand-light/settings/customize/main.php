<?php

	/**
	 *	Customize Main Settings
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand Light
	 *  @since      Gourmand Light 0.0.1
	 *  @version    0.0.1
	 */

	include_once gourmand_light::plugin_dir() . '/settings/customize/site-identity.php';
	include_once gourmand_light::plugin_dir() . '/settings/customize/navigation.php';
	include_once gourmand_light::plugin_dir() . '/settings/customize/header.php';
	include_once gourmand_light::plugin_dir() . '/settings/customize/content.php';

	include_once gourmand_light::plugin_dir() . '/settings/customize/blog.php';
	include_once gourmand_light::plugin_dir() . '/settings/customize/single-post.php';
	include_once gourmand_light::plugin_dir() . '/settings/customize/single-page.php';
	include_once gourmand_light::plugin_dir() . '/settings/customize/comments.php';

	include_once gourmand_light::plugin_dir() . '/settings/customize/additional.php';


	function gourmand_light_customize_preview()
	{
		wp_register_script( 'gourmand-light-customize-navigation', gourmand_light::plugin_uri() . '/assets/theme/js/customize/navigation.js', array( 'jquery', 'customize-preview' ), '0.0.1', true );
		wp_enqueue_script( 'gourmand-light-customize-navigation' );

		wp_register_script( 'gourmand-light-customize-header', gourmand_light::plugin_uri() . '/assets/theme/js/customize/header.js', array( 'jquery', 'customize-preview' ), '0.0.1', true );
		wp_enqueue_script( 'gourmand-light-customize-header' );

		wp_register_script( 'gourmand-light-customize-sections', gourmand_light::plugin_uri() . '/assets/theme/js/customize/sections.js', array( 'jquery', 'customize-preview' ), '0.0.1', true );
		wp_enqueue_script( 'gourmand-light-customize-sections' );
	}

	add_action( 'customize_preview_init', 'gourmand_light_customize_preview' );
?>
