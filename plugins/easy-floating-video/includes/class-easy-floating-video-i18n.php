<?php

/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link       https://wpbacking.com/
 * @since      1.0.0
 *
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/includes
 * @author     WPBacking <destek@wpbacking.com>
 */
class Easy_Floating_Video_i18n {


	/**
	 * Load the plugin text domain for translation.
	 *
	 * @since    1.0.0
	 */
	public function load_plugin_textdomain() {

		load_plugin_textdomain(
			'easy-floating-video',
			false,
			dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/languages/'
		);

	}



}
