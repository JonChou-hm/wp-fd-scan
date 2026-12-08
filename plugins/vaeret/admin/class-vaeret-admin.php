<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://profiles.wordpress.org/avivvaeret/
 * @since      1.0.0
 *
 * @package    Været
 * @subpackage Været/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Været
 * @subpackage Været/admin
 * @author     avivvaeret <contact@vaeret1.com>
 */
class Vaeret_Admin {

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
	 * @param      string    $plugin_name       The name of this plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}

	/**
	 * Register the stylesheets for the admin area.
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

		if ( ! vaeret_is_widget_admin_screen() ) {
			return;
		}

		// Widget form styles + the front-end styles for the live preview.
		vaeret_enqueue_assets();
		wp_enqueue_style( 'vaeret-admin', plugin_dir_url( __FILE__ ) . 'css/vaeret-admin.css', array( 'vaeret-widget' ), $this->version, 'all' );

	}

	/**
	 * Register the JavaScript for the admin area.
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

		if ( ! vaeret_is_widget_admin_screen() ) {
			return;
		}

		// Live preview for the widget form.
		wp_enqueue_script( 'vaeret-admin', plugin_dir_url( __FILE__ ) . 'js/vaeret-admin.js', array( 'vaeret-widget' ), $this->version, true );

	}

}
