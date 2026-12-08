<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://jointmedia.de
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/includes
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
 * @package    C2spdf
 * @subpackage C2spdf/includes
 * @author     jointMedia Deutschland GmbH <felix.zimmermann@jointmedia.de>
 */
class C2spdf {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      C2spdf_Loader    $loader    Maintains and registers all hooks for the plugin.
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
		if ( defined( 'C2SPDF_VERSION' ) ) {
			$this->version = C2SPDF_VERSION;
		} else {
			$this->version = '1.0.0';
		}
		$this->plugin_name = 'c2spdf';

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
		$this->define_shortcodes();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - C2spdf_Loader. Orchestrates the hooks of the plugin.
	 * - C2spdf_I18n. Defines internationalization functionality.
	 * - C2spdf_Admin. Defines all hooks for the admin area.
	 * - C2spdf_Public. Defines all hooks for the public side of the site.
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
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-c2spdf-loader.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-c2spdf-i18n.php';

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-c2spdf-admin.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'public/class-c2spdf-public.php';

		/**
		 * Public display page
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'public/partials/class-c2spdf-public-display.php';

		/**
		 * plugin home page
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/c2spdf-admin-display.php';

		/**
		 * plugin settings page
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/c2spdf-service-settings-display.php';

		/**
		 * Class responsible for custom post type management.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-c2spdf-cpt-controller.php';

		/**
		 * Create table
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/models/class-c2spdf-mail-model.php';

		$this->loader = new C2spdf_Loader();

	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the C2spdf_I18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale() {

		$plugin_i18n = new C2spdf_I18n();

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

		$plugin_admin = new C2spdf_Admin( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );

		// Initialize all init hooks.
		$this->loader->add_action( 'init', $plugin_admin, 'admin_plugin_init' );

		//adding submenu to custom post type
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'c2spdf_add_services_submenu' );

		// add meta box hook.
		$this->loader->add_action( 'add_meta_boxes', $plugin_admin, 'c2spdf_meta_boxes' );

		// save_custom_meta_data pdf.
		$this->loader->add_action( 'save_post', $plugin_admin, 'c2spdf_save_update_meta_data' );

		//add form tag
		$this->loader->add_action( 'post_edit_form_tag', $plugin_admin, 'post_edit_form_tag' );

		$this->loader->add_action( 'admin_notices', $plugin_admin, 'add_notification_to_admin_page' );
	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_public_hooks() {

		$plugin_public = new C2spdf_Public( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_scripts' );

		// send email request.
		$this->loader->add_action( 'wp_ajax_nopriv_c2spdf_send_email', $plugin_public, 'c2spdf_send_email' );
		$this->loader->add_action( 'wp_ajax_c2spdf_send_email', $plugin_public, 'c2spdf_send_email' );
		$this->loader->add_action( 'template_redirect', $plugin_public, 'c2spdf_style_script_enqueue' );
	}

	/**
	 * Register all of the shortcodes provided by the plugin.
	 *
	 * @since    1.0.0;
	 *
	 * @access   private
	 */
	private function define_shortcodes() {
		$plugin_public = new C2spdf_Public( $this->get_plugin_name(), $this->get_version() );

		// Create shortcode for rendering layout for login/register.
		$this->loader->add_shortcode(
			$this->get_plugin_name() . '-services',
			$plugin_public,
			'get_all_services'
		);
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
	 * @return    C2spdf_Loader    Orchestrates the hooks of the plugin.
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
