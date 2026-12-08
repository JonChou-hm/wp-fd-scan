<?php

	/**
	 *	Gourmand Light Hooks
	 */

	include_once gourmand_light::plugin_dir() . '/hooks/styles/navigation.php';
	include_once gourmand_light::plugin_dir() . '/hooks/styles/header.php';
	include_once gourmand_light::plugin_dir() . '/hooks/styles/sections.php';
	include_once gourmand_light::plugin_dir() . '/hooks/styles/others.php';

	include_once gourmand_light::plugin_dir() . '/hooks/front-page.php';
	include_once gourmand_light::plugin_dir() . '/hooks/antet.php';
	include_once gourmand_light::plugin_dir() . '/hooks/banner.php';
	include_once gourmand_light::plugin_dir() . '/hooks/comments.php';

	/**
	 *	Gourmand Pro Templates
	 */

	add_filter( 'gourmand_template_partial',  	array( 'gourmand_light_template', 'partial' ), 	10, 3 );
	add_filter( 'gourmand_template_header',		array( 'gourmand_light_template', 'header' ), 	10, 2 );
	add_filter( 'gourmand_template_sidebar',	array( 'gourmand_light_template', 'sidebar' ), 	10, 2 );
	add_filter( 'gourmand_template_footer',		array( 'gourmand_light_template', 'footer' ), 	10, 2 );


	/**
	 *	Plugin Text Domain
	 */

	function gourmand_light_load_textdomain(){
		load_plugin_textdomain( 'gourmand-light', false, gourmand_light::plugin_dir() . '/languages' );
	}

	add_action( 'plugins_loaded', 'gourmand_light_load_textdomain' );


	/**
	 *	Register Custom Resources
	 */

	add_action( 'init',             array( 'gourmand_light_resources', 'custom_posts' ) );
	//add_action( 'init',             array( 'gourmand_resources', 'custom_taxonomies' ) );
	add_action( 'admin_init',       array( 'gourmand_light_resources', 'custom_meta_boxes' ) );


	/**
	 *	Enqueue Scripts and Styles
	 */

	add_action( 'admin_enqueue_scripts', array( 'gourmand_light_scripts', 'backend' ) );
	add_action( 'wp_enqueue_scripts', array( 'gourmand_light_scripts', 'frontend' ), 0 );
?>
