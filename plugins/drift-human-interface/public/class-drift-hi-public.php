<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       giovanemachado.com
 * @since      1.0.0
 *
 * @package    Driftweb_Emails_Confirmados
 * @subpackage Driftweb_Emails_Confirmados/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Driftweb_Emails_Confirmados
 * @subpackage Driftweb_Emails_Confirmados/public
 * @author     Drift Web Team <contato@driftweb.com.br>
 */
class Drift_HI_Public {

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
	 * The name of the plugin options.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The name of the plugin options.
	 */
	private $option_name;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version, $option_name ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;
		$this->option_name = $option_name;

    }

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		// wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/driftweb-emails-confirmados-public.css', array(), $this->version, 'all' );
		
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		wp_enqueue_script( 'dhi-public-js', DRIFT_HI_ROOT_URL . 'public/js/dhi-public.js', array( 'jquery' ), $this->version, false );

	}

	

}
