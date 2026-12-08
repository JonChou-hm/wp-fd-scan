<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://wpbacking.com/
 * @since      1.0.0
 *
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/public
 * @author     WPBacking <destek@wpbacking.com>
 */
class Easy_Floating_Video_Public {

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
		 * defined in Easy_Floating_Video_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Easy_Floating_Video_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/easy-floating-video-public.css', array(), $this->version, 'all' );

		wp_enqueue_style( 'fvaddvideojs', plugin_dir_url( __FILE__ ) . 'css/plyr.css', array(), $this->version, 'all' );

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
		 * defined in Easy_Floating_Video_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Easy_Floating_Video_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_script( 'fvaddvideojs', plugin_dir_url( __FILE__ ) . 'js/plyr.js', array( 'jquery' ),'',false );
		
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/easy-floating-video-public.js', array( 'jquery' ), $this->version, false );

	}

}
