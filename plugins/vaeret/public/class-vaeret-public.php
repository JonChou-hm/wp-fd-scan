<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://profiles.wordpress.org/avivvaeret/
 * @since      1.0.0
 *
 * @package    Været
 * @subpackage Været/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Været
 * @subpackage Været/public
 * @author     avivvaeret <contact@vaeret1.com>
 */
class Vaeret_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Vaeret_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Vaeret_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		// Assets are registered once in vaeret_register_assets() and only enqueued on
		// pages that actually show a widget, shortcode or block.
		vaeret_maybe_enqueue_assets();

	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Vaeret_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Vaeret_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		// Handled together with the styles in vaeret_maybe_enqueue_assets().

	}

}
