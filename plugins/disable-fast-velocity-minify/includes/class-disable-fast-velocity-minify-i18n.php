<?php

/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link       https://www.linkedin.com/in/devendrasinghbhandari/
 * @since      1.0.0
 *
 * @package    Disable_Fast_Velocity_Minify
 * @subpackage Disable_Fast_Velocity_Minify/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Disable_Fast_Velocity_Minify
 * @subpackage Disable_Fast_Velocity_Minify/includes
 * @author     Devendra Singh Bhandari <devendra21986@gmail.com>
 */
class Disable_Fast_Velocity_Minify_i18n {


	/**
	 * Load the plugin text domain for translation.
	 *
	 * @since    1.0.0
	 */
	public function load_plugin_textdomain() {

		load_plugin_textdomain(
			'disable-fast-velocity-minify',
			false,
			dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/languages/'
		);

	}



}
