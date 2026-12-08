<?php
/*
	Plugin Name: Gourmand Light
	Plugin URI: http://mythem.es/item/gourmand/
	Description: This is a GPL 2 WordPress plugin. This plugin extend Gourmand free WordPress theme Core Features with many extra features and also Front Page Custom Sections.
	Version: 0.0.13
	Author: myThem.es
	Author URI: http://mythem.es/
	License: GNU General Public License v2.0
	License URI: http://www.gnu.org/licenses/gpl-2.0.html
	Text Domain: gourmand-light
	Domain Path: /languages/
*/

/*
    Copyright 2018 myThem.es ( email: gourmand-light at mythem.es )

    myThemes Gourmand Light, Copyright 2018 myThem.es
    myThemes Gourmand Light is distributed under the terms of the GNU GPL


                     ________________
                    |_____    _______|
     ___ ___ ___   __ __  |  |  __       ____   ___ ___ ___       ____   ____
    |           | |_ |  | |  | |  |___  |  __| |           |     |  __| |  __|
    |   |   |   |  | |  | |  | |  __  | |  __| |   |   |   |  _  |  __| |__  |
    |___|___|___|   |  |  |__| |_ ||_ | |____| |___|___|___| |_| |____| |____|
                    |_|


*/

	// If this file is called directly, abort.
	if ( ! defined( 'WPINC' ) ) {
		die;
	}

	$theme = wp_get_theme();

	if( !($theme -> get( 'Name' ) == 'Gourmand' || $theme -> get( 'Template' ) == 'gourmand') )
		return;

	class gourmand_light
	{
		/**
		 *  Gourmand Light Plugin Directory
		 */

		public static function plugin_dir()
		{
			return rtrim( dirname( __FILE__ ), '/' );
		}

		/**
		 *  Gourmand Light Plugin Uri
		 */

		public static function plugin_uri()
		{
			return rtrim( plugin_dir_url( __FILE__ ), '/' );
		}
	}

	/**
	 *  Include Required Tools and Configs
	 *	Before Setup Theme
	 */

	function gourmand_light_before_setup()
	{
		if( !class_exists( 'gourmand_pro' ) ){
			include_once gourmand_light::plugin_dir() . '/includes/main.php';
			include_once gourmand_light::plugin_dir() . '/hooks/main.php';
			include_once gourmand_light::plugin_dir() . '/configs/main.php';
			include_once gourmand_light::plugin_dir() . '/settings/main.php';
		}
	}

	add_action( 'after_setup_theme', 'gourmand_light_before_setup', 0 );
?>
