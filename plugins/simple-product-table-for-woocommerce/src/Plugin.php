<?php
/**
 * The file that defines the core plugin class.
 *
 * @link       https://wordpress.org/plugins/simple-product-table-for-woocommerce/
 * @since      1.0.0
 *
 * @package    Sptable
 */

namespace SimpleProductTable;

use SimpleProductTable\Admin\Admin;
use SimpleProductTable\Frontend\Frontend;

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * @since      1.0.0
 * @package    Sptable
 * @author     Bluegamediversion <bluegamediversion@gmail.com>
 */
class Plugin {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Loader    $loader    Maintains and registers all hooks for the plugin.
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
	 * @var      string    $version    The current version of this plugin.
	 */
	protected $version;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		if ( defined( 'SPTABLE_VERSION' ) ) {
			$this->version = SPTABLE_VERSION;
		} else {
			$this->version = '1.1.0';
		}
		$this->plugin_name = 'sptable';

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Classes are loaded through Composer's PSR-4 autoloader, so no manual
	 * require_once calls are needed here.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function load_dependencies() {
		$this->loader = new Loader();
	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale() {
		$plugin_i18n = new I18n();
		$this->loader->add_action( 'init', $plugin_i18n, 'load_plugin_textdomain' );
	}

	/**
	 * Register all of the hooks related to the admin area functionality of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {
		$plugin_admin = new Admin( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_settings_assets' );
		$this->loader->add_action( 'init', $plugin_admin, 'register_cpt_product_list' );
		$this->loader->add_action( 'init', $plugin_admin, 'register_cpt_product_table' );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_sptable_menu' );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_settings_submenu' );
		$this->loader->add_action( 'add_meta_boxes', $plugin_admin, 'get_main_options_metabox' );

		$this->loader->add_action( 'save_post_' . SPTABLE_CPT_PROD_TABLE, $plugin_admin, 'save_table_config_cpt', 10, 3 );
		$this->loader->add_action( 'save_post_' . SPTABLE_CPT_PROD_LIST, $plugin_admin, 'save_product_list_cpt', 10 );

		$this->loader->add_filter( 'manage_' . SPTABLE_CPT_PROD_TABLE . '_posts_columns', $plugin_admin, 'add_shortcode_column' );
		$this->loader->add_action( 'manage_' . SPTABLE_CPT_PROD_TABLE . '_posts_custom_column', $plugin_admin, 'render_shortcode_column', 10, 2 );
	}

	/**
	 * Register all of the hooks related to the public-facing functionality of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_public_hooks() {
		$plugin_public = new Frontend( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_styles' );
		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_scripts' );
		$this->loader->add_action( 'init', $plugin_public, 'register_shortcodes' );
		$this->loader->add_action( 'wp_ajax_sptable_add_product_to_cart', $plugin_public, 'add_product_to_cart' );
		$this->loader->add_action( 'wp_ajax_nopriv_sptable_add_product_to_cart', $plugin_public, 'add_product_to_cart' );
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    1.0.0
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it.
	 *
	 * @since     1.0.0
	 * @return    string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     1.0.0
	 * @return    Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     1.0.0
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}
}
