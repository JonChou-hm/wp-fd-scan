<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
/**
 * main.
 *
 * @package WPEXT_Dealpulse
 */
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://wpextender.dev/
 * @since      1.0.0
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 */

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
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 * @author     wpextender
 */
class WPEXT_Dealpulse {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      WPEXT_DEALPULSE_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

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

		$this->load_dependencies();
		$this->set_locale();
		$this->define_include_hooks();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - WPEXT_DEALPULSE_Loader. Orchestrates the hooks of the plugin.
	 * - WPEXT_DEALPULSE_Admin. Defines all hooks for the admin area.
	 * - WPEXT_DEALPULSE_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function load_dependencies() {

		/**Plugin Core Functions*/
		require_once WPEXT_DEALPULSE_PATH . 'includes/functions.php';

		/* API */
		require_once WPEXT_DEALPULSE_PATH . 'includes/api/index.php';

		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once WPEXT_DEALPULSE_PATH . 'includes/class-loader.php';

		/**
		 * The class responsible for defining all actions that occur in both admin and public area.
		 */
		require_once WPEXT_DEALPULSE_PATH . 'includes/class-include.php';

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once WPEXT_DEALPULSE_PATH . 'admin/class-admin.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once WPEXT_DEALPULSE_PATH . 'public/class-public.php';

		/**
		 * Third-party compatibilities loader.
		 */
		require_once WPEXT_DEALPULSE_PATH . 'compatibilities/class-wpext-dealpulse-compatibilities.php';

		$this->loader = new WPEXT_DEALPULSE_Loader();
	}

	/**
	 * Register the core boot hook.
	 *
	 * Translations are loaded by WordPress core (WP 4.6+) for plugins hosted on
	 * WordPress.org, so no load_plugin_textdomain() call is needed here.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale() {
		$this->loader->add_action( 'init', $this, 'fire_loaded', 20 );
	}

	/**
	 * Fires after Lite is ready.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function fire_loaded() {
		do_action( 'wpext_dealpulse_loaded' );
	}

	/**
	 * Register all of the hooks related to both admin and public-facing areas functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_include_hooks() {

		wpext_dealpulse_include();

		$this->loader->add_action( 'plugins_loaded', $this, 'run_legacy_migrations', 8 );
	}

	/**
	 * One-time legacy storage rename (wpepl / wp-ext-rule-pricing → wpext_dealpulse).
	 *
	 * @return void
	 */
	public function run_legacy_migrations() {
		require_once WPEXT_DEALPULSE_PATH . 'includes/storage/class-migrator.php';
		WPEXT_Dealpulse_Migrator::maybe_rename_legacy_storage();
		WPEXT_Dealpulse_Migrator::maybe_fix_spelling_storage();
		WPEXT_Dealpulse_Migrator::maybe_rename_deals_storage();
	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {

		$plugin_admin = wpext_dealpulse_admin();

		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_admin_menu' );
		$this->loader->add_action( 'admin_head', $plugin_admin, 'enqueue_menu_icon_styles' );
		$this->loader->add_filter( 'admin_body_class', $plugin_admin, 'add_has_sticky_header' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_resources' );

		/*Register Settings*/
		$this->loader->add_action( 'rest_api_init', $plugin_admin, 'register_settings' );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'register_settings' );

		$this->loader->add_filter( 'plugin_action_links_' . WPEXT_DEALPULSE_BASENAME, $plugin_admin, 'add_plugin_links', 10, 4 );
	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_public_hooks() {

		$plugin_public = wpext_dealpulse_public();

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_public_resources' );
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
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     1.0.0
	 * @return    WPEXT_DEALPULSE_Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}
}
