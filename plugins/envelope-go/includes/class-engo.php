<?php defined( 'WPINC' ) || exit;

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes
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
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    0.1.0
	 * @access   protected
	 * @var      ENGO_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    0.1.0
	 * @access   protected
	 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * Container for core service objects.
	 *
	 * @since    0.1.0
	 * @access   protected
	 * @var      array    $services    Holds instances of core functionality objects.
	 */
	protected $services = [];

	/**
	 * The current version of the plugin.
	 *
	 * @since    0.1.0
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
	 * @since    0.1.0
	 */
	public function __construct() {

		if ( defined( 'ENGO_PLUGIN_VERSION' ) ) {
			$this->version = ENGO_PLUGIN_VERSION;
		} else {
			$this->version = '0.1.0';
		}
		$this->plugin_name = 'envelope-go';

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
		$this->define_core_hooks();
		$this->register_widgets();

	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - ENGO_Loader. Orchestrates the hooks of the plugin.
	 * - ENGO_i18n. Defines internationalization functionality.
	 * - ENGO_Admin. Defines all hooks for the admin area.
	 * - ENGO_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    0.1.0
	 * @access   private
	 */
	private function load_dependencies() {

		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-engo-loader.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-engo-i18n.php';

		/** ----------------------------------- */

		/**
		 * The class responsible for unified options management for the plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-engo-options.php';

		/**
		 * The classes are responsible for core the plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/core/class-engo-error-log.php';
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/core/class-engo-get-closed-tag.php';
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/core/class-engo-get-open-tag.php';
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/core/class-engo-get-paired-tag.php';
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/core/class-engo-data.php';

		/**
		 * The class responsible for custom post types.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/wordpress/class-engo-cpt.php';

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/woocommerce/class-engo-woocommerce-integration.php';

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-engo-set-admin-notices.php';

		/** ----------------------------------- */

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-engo-admin.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'public/class-engo-public.php';

		$this->loader = new ENGO_Loader();

		$this->services['cpt'] = new ENGO_CPT();
		$this->services['cron_manager'] = new ENGO_Cron_Manager();
		$this->services['event_handler'] = new ENGO_Event_Handler();

	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the ENGO_i18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    0.1.0
	 * @access   private
	 */
	private function set_locale() {

		$plugin_i18n = new ENGO_i18n();
		$this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'load_plugin_textdomain' );

	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    0.1.0
	 * @access   private
	 */
	private function define_admin_hooks() {

		$plugin_admin = new ENGO_Admin( $this->get_plugin_name(), $this->get_version() );
		$plugin_admin->init_hooks( $this->loader );

		// Подключаем менеджер подписок
		$user_subscription_manager = new ENGO_User_Subscription_Manager();
		$user_subscription_manager->init_hooks( $this->loader );

	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    0.1.0
	 * @access   private
	 */
	private function define_public_hooks() {

		$plugin_public = new ENGO_Public( $this->get_plugin_name(), $this->get_version() );
		$plugin_public->init_hooks( $this->loader );

	}

	/**
	 * Register hooks that are related to core functionality, but not tied 
	 * to admin or public-facing logic.
	 * 
	 * @since    0.1.0
	 * @access   private
	 * 
	 * @return   void
	 */
	private function define_core_hooks() {

		$cpt = $this->services['cpt'];
		$this->loader->add_action( 'init', $cpt, 'register_post_types' );

		$cron_manager = $this->services['cron_manager'];
		$cron_manager->init_hooks( $this->loader );

		$event_handler = $this->services['event_handler'];
		$event_handler->init_hooks( $this->loader );

		$wc_integration = new ENGO_WooCommerce_Integration();
		$wc_integration->init_hooks( $this->loader );
		// Сохраняем ссылку, если понадобится позже
		$this->services['wc_integration'] = $wc_integration;

	}

	/**
	 * Registers all plugin widgets with WordPress.
	 *
	 * This method is called on the 'widgets_init' action hook and registers
	 * each widget class so it can be used in theme sidebars.
	 *
	 * If additional widgets are created in the future, add them here using:
	 *     register_widget( 'Your_Widget_Class_Name' );
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function register_widgets() {

	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    0.1.0
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     0.1.0
	 * @return    string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     0.1.0
	 * @return    ENGO_Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     0.1.0
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}

}
