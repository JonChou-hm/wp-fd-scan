<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://github.com/freedom-software
 * @since      1.0.0
 *
 * @package    Freedam_Web_Notices
 * @subpackage Freedam_Web_Notices/includes
 */

defined( 'ABSPATH' ) || exit;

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
 * @package    Freedam_Web_Notices
 * @subpackage Freedam_Web_Notices/includes
 * @author     Freedom Software <support@freedomsoftware.co.nz>
 */
class Freedam_Web_Notices {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Freedam_Web_Notices_Loader    $loader    Maintains and registers all hooks for the plugin.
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
	 * The defaults used by the plugin
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      array    $defaults    The defaults used by the plugin
	 */
	protected $defaults;

	/**
	 * Address to the FreeDAM API.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string    $freedam_api_address    Base URL of the FreeDAM API.
	 */
	protected $freedam_api_address = 'https://api.freedam.co.nz';

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since    1.3.0
	 */
	public function __construct() {
		if ( defined( 'FREEDAM_WEB_NOTICES_VERSION' ) ) {
			$this->version = FREEDAM_WEB_NOTICES_VERSION;
		} else {
			$this->version = '1.0.0';
		}
		$this->plugin_name = 'freedam-web-notices';
		$this->defaults = array(
			'template' => file_get_contents(plugin_dir_path( dirname( __FILE__ ) ) . 'includes/freedam-web-notices-template-default.html'),
			'nulls' => false,
			'pagesize' => 10,
			'ascending' => false,
			'funeraldate' => 'dddd, Do MMMM YYYY',
			'funeraltime' => 'h:mm a',
			'date_type' => 'funeral',
			'birthdate' => 'dddd, Do MMMM YYYY',
			'deathdate' => 'dddd, Do MMMM YYYY',
			'search' => true,
			'image' => false,
		);

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();

	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - Freedam_Web_Notices_Loader. Orchestrates the hooks of the plugin.
	 * - Freedam_Web_Notices_i18n. Defines internationalization functionality.
	 * - Freedam_Web_Notices_Admin. Defines all hooks for the admin area.
	 * - Freedam_Web_Notices_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function load_dependencies() {

		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-freedam-web-notices-loader.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-freedam-web-notices-i18n.php';

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-freedam-web-notices-admin.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'public/class-freedam-web-notices-public.php';

		$this->loader = new Freedam_Web_Notices_Loader();

	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the Freedam_Web_Notices_i18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale() {

		$plugin_i18n = new Freedam_Web_Notices_i18n();

		$this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'load_plugin_textdomain' );

	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {

		$plugin_admin = new Freedam_Web_Notices_Admin( $this->get_plugin_name(), $this->get_version(), $this->defaults, $this->freedam_api_address );

		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_options_page' );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'register_settings' );

	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_public_hooks() {

		$plugin_public = new Freedam_Web_Notices_Public( $this->get_plugin_name(), $this->get_version(), $this->defaults, $this->freedam_api_address );

		// register_assets() registers scripts/styles + the block on `init`. The
		// frontend CSS/JS is then enqueued only when render_notices() actually
		// runs (shortcode) or when the block is rendered (via block.json's
		// `style`/`viewScript`), so pages that don't use the plugin pay nothing.
		$this->loader->add_action( 'init', $plugin_public, 'register_assets' );
		$this->loader->add_action( 'rest_api_init', $plugin_public, 'register_rest_routes' );

		$this->loader->add_shortcode( $this->get_plugin_name(), $plugin_public, 'register_shortcode' );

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
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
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
	 * @return    Freedam_Web_Notices_Loader    Orchestrates the hooks of the plugin.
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
