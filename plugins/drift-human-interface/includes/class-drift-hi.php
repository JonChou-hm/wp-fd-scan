<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       giovanemachado.com
 * @since      1.0.0
 *
 * @package    Drift_HI
 * @subpackage Drift_HI/includes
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
 * @package    Drift_HI
 * @subpackage Drift_HI/includes
 * @author     Drift Web Team <contato@driftweb.com.br>
 */
class Drift_HI {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Drift_HI_Loader    $loader    Maintains and registers all hooks for the plugin.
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
	 * The name of the plugin options.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The name of the plugin options.
	 */
	private $option_name;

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

		if ( defined( 'DRIFT_HI_VERSION' ) ) {
			$this->version = DRIFT_HI_VERSION;
		} else {
			$this->version = '1.0.0';
		}
		$this->plugin_name = 'drift-hi';
		$this->option_name = 'drift_hi_settings';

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
	 * - Driftweb_Emails_Confirmados_Loader. Orchestrates the hooks of the plugin.
	 * - Driftweb_Emails_Confirmados_i18n. Defines internationalization functionality.
	 * - Driftweb_Emails_Confirmados_Admin. Defines all hooks for the admin area.
	 * - Driftweb_Emails_Confirmados_Public. Defines all hooks for the public side of the site.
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
		require_once DRIFT_HI_ROOT_PATH . 'includes/class-drift-hi-loader.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		require_once DRIFT_HI_ROOT_PATH . 'includes/class-drift-hi-i18n.php';

		/**
		 * The classes responsible for defining all actions that occur in the admin area.
		 */
		require_once DRIFT_HI_ADMIN_PATH . 'class-drift-hi-admin.php';
		require_once DRIFT_HI_ADMIN_PATH . 'classes/class-drift-hi-admin-dashboard.php';
		require_once DRIFT_HI_ADMIN_PATH . 'classes/class-drift-hi-admin-options.php';


		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once DRIFT_HI_PUBLIC_PATH . 'class-drift-hi-public.php';


		$this->loader = new Drift_HI_Loader();

	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the Drift_HI_i18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale() {

		$plugin_i18n = new Drift_HI_i18n();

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

		/** 
		 *  The hooks needed for admin in general
		*/
		$plugin_admin 	= new Drift_HI_Admin( $this->get_plugin_name(), $this->get_version(), $this->get_option_name() );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
		$this->loader->add_filter( 'admin_body_class', $plugin_admin, 'add_dhi_body_class', 10, 1 );
		$this->loader->add_action( 'login_enqueue_scripts', $plugin_admin, 'enqueue_login_styles' );
		$this->loader->add_action( 'login_enqueue_scripts', $plugin_admin, 'enqueue_login_scripts' );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'register_menu_pages' );
		$this->loader->add_action( 'admin_footer', $plugin_admin, 'add_menu_title' );
		$this->loader->add_action( 'login_head', $plugin_admin, 'change_login_layout' );
		$this->loader->add_action( 'login_head', $plugin_admin, 'add_login_styles' );
		$this->loader->add_action( 'login_head', $plugin_admin, 'add_login_styles' );
		$this->loader->add_filter( 'login_headertext', $plugin_admin, 'login_header_text' );
		$this->loader->add_filter( 'login_headerurl', $plugin_admin, 'login_logo_url' );
		remove_action("admin_color_scheme_picker", "admin_color_scheme_picker");

		/** 
		 *  The hooks needed for dashboard
		*/
		$dashboard_ext = new Drift_HI_Admin_Dashboard( $this->get_plugin_name(), $this->get_version(), $this->get_option_name() );
		$this->loader->add_action( 'wp_dashboard_setup', $dashboard_ext, 'dashboard_explode_metaboxes' );
		$this->loader->add_action( 'wp_dashboard_setup', $dashboard_ext, 'custom_dashboard_widgets' );
		$this->loader->add_action( 'admin_enqueue_scripts', $dashboard_ext, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $dashboard_ext, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_head', $dashboard_ext, 'admin_only_warnings' );

		/** 
		 *  The hooks needed for options page
		*/
		$options_ext = new Drift_HI_Admin_Options( $this->get_plugin_name(), $this->get_version(), $this->get_option_name() );
		$this->loader->add_action( 'admin_enqueue_scripts', $options_ext, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_enqueue_scripts', $options_ext, 'enqueue_styles' );
		$this->loader->add_action( 'admin_menu', $options_ext, 'register_options_page' );
		$this->loader->add_action( 'wp_ajax_save_options_async', $options_ext, 'save_options_async' );
		$this->loader->add_action( 'wp_ajax_nopriv_save_options_async', $options_ext, 'save_options_async' );


		

	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_public_hooks() {

		$plugin_public = new Drift_HI_Public( $this->get_plugin_name(), $this->get_version(), $this->get_option_name() );

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_styles' );
		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_scripts' );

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
	 * @return    Drift_HI_Loader    Orchestrates the hooks of the plugin.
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

	
	/**
	 * Retrieve the plugin settings' name.
	 *
	 * @since     1.0.0
	 * @return    string    The plugin settings' name
	 */
	public function get_option_name() {
		return $this->option_name;
	}



}
