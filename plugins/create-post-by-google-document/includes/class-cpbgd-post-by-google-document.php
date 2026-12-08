<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://webnotics.solutions
 * @since      1.0.0
 *
 * @package    CPBGD_Main
 * @subpackage CPBGD_Main/includes
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}



/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    CPBGD_Main
 * @subpackage CPBGD_Main/includes
 * @author     Team Webnotics <hello@webnotics.solutions>
 */


if (!class_exists('CPBGD_Main')) {

	class CPBGD_Main {

		/**
		 * The loader that's responsible for maintaining and registering all hooks that power
		 * the plugin.
		 *
		 * @since    1.0.0
		 * @access   protected
		 * @var      CPBGD_Loader    $loader    Maintains and registers all hooks for the plugin.
		 */
		protected $loader;

		/**
		 * The unique identifier of this plugin.
		 *
		 * @since    1.0.0
		 * @access   protected
		 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
		 */
		protected $plugin_name;

		/**
		 * The current version of the plugin.
		 *
		 * @since    1.0.0
		 * @access   protected
		 * @var      string    $version    The current version of the plugin.
		 */
		protected $version;



		/**
		 * Define the core functionality of the plugin.
		 *
		 * Set the plugin name and the plugin version that can be used throughout the plugin.
		 * Load the dependencies, define the locale, and set the hooks for the admin area and
		 * the public-facing side of the site.
		 *
		 * @since    1.0.0
		 */
		public function __construct() {
			if ( defined( 'CPBGD_VERSION' ) ) {
				$this->version = CPBGD_VERSION;
			} else {
				$this->version = '1.0.0';
			}
			$this->plugin_name = 'create-post-by-google-document';
			$this->cpbgd_load_dependencies();
			$this->cpbgd_define_admin_hooks();

		}

		 /**
		 * Load the required dependencies for this plugin.
		 *
		 * Include the following files that make up the plugin:
		 *
		 * - CPBGD_Loader. Orchestrates the hooks of the plugin.
		 * - CPBGD_Admin. Defines all hooks for the admin area.
		 *
		 * Create an instance of the loader which will be used to register the hooks
		 * with WordPress.
		 *
		 * @since    1.0.0
		 * @access   private
		 */
		private function cpbgd_load_dependencies() {

			require_once CPBGD_ROOT_PATH . 'includes/class-cpbgd-post-by-google-document-loader.php';

			require_once CPBGD_ROOT_PATH . 'admin/class-cpbgd-post-by-google-document-admin.php';

			$this->loader = new CPBGD_Loader();

		}

		

		/**
		 * Register all of the hooks related to the admin area functionality
		 * of the plugin.
		 *
		 * @since    1.0.0
		 * @access   private
		 */
		private function cpbgd_define_admin_hooks() {

			$plugin_admin = new CPBGD_Admin( $this->cpbgd_get_plugin_name(), $this->cpbgd_get_version() );

			$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'cpbgd_enqueue_styles' );

		}


		/**
		 * Run the loader to execute all of the hooks with WordPress.
		 *
		 * @since    1.0.0
		 */
		public function cpbgd_ruunn() {
			$this->loader->run();
		}


		/**
		 * The name of the plugin used to uniquely identify it within the context of
		 * WordPress and to define internationalization functionality.
		 *
		 * @since     1.0.0
		 * @return    string    The name of the plugin.
		 */
		public function cpbgd_get_plugin_name() {
			return $this->plugin_name;
		}


		/**
		 * The reference to the class that orchestrates the hooks with the plugin.
		 *
		 * @since     1.0.0
		 * @return    CPBGD_Loader    Orchestrates the hooks of the plugin.
		 */
		public function cpbgd_get_loader() {
			return $this->loader;
		}


		/**
		 * Retrieve the version number of the plugin.
		 *
		 * @since     1.0.0
		 * @return    string    The version number of the plugin.
		 */
		public function cpbgd_get_version() {
			return $this->version;
		}

	}
}