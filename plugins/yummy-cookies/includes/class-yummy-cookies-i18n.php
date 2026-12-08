<?php

/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link       https://chrisjayden.com
 * @since      1.0.0
 *
 * @package    Yummy_Cookies
 * @subpackage Yummy_Cookies/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Yummy_Cookies
 * @subpackage Yummy_Cookies/includes
 * @author     Chris Jayden <chris@chrisjayden.com>
 */
class Yummy_Cookies_i18n {


	/**
	 * Load the plugin text domain for translation.
	 *
	 * @since    1.0.0
	 */
	public function load_plugin_textdomain() {

		load_plugin_textdomain(
			'yummy-cookies',
			false,
			dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/languages/'
		);

	}



}
