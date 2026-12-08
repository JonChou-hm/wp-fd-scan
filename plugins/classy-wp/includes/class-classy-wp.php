<?php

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
 * @package    Classy_WP
 * @subpackage Classy_WP/includes
 * @author     Hunter Brennick <hbrennick@classy.org>
 */
class Classy_WP
{

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Classy_WP_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string    $classy_wp    The string used to uniquely identify this plugin.
	 */
	protected $classy_wp;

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
	public function __construct()
	{
		if (defined('CLASSY_WP_VERSION')) {
			$this->version = CLASSY_WP_VERSION;
		} else {
			$this->version = '1.0.0';
		}
		$this->classy_wp = 'classy-wp';

		$this->load_dependencies();
		$this->define_public_hooks();
		$this->define_admin_hooks();  // [NEW] Added for V3 org ID settings
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - Classy_WP_Loader. Orchestrates the hooks of the plugin.
	 * - Classy_WP_i18n. Defines internationalization functionality.
	 * - Classy_WP_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function load_dependencies()
	{
		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-classy-wp-loader.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once plugin_dir_path(dirname(__FILE__)) . 'public/class-classy-wp-public.php';

		$this->loader = new Classy_WP_Loader();
	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_public_hooks()
	{
		$plugin_public = new Classy_WP_Public($this->get_classy_wp(), $this->get_version());

		$this->loader->add_action('wp', $plugin_public, 'classy_wp_redirect_to_apple_pay_certificate');
		$this->loader->add_action('wp_head', $plugin_public, 'add_embedded_header');
		$this->loader->add_shortcode("classy", $plugin_public, "classy_wp_insert_embedded_giving", $priority = 10, $accepted_args = 2);
	}

	// [NEW] Added for V3 org ID settings
	private function define_admin_hooks()
	{
		$plugin_public = new Classy_WP_Public($this->get_classy_wp(), $this->get_version());

		$this->loader->add_action('admin_menu', $plugin_public, 'add_plugin_menu');
		$this->loader->add_action('admin_init', $plugin_public, 'register_settings');
		$this->loader->add_action('admin_notices', $plugin_public, 'show_org_id_notice');
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    1.0.0
	 */
	public function run()
	{
		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     1.0.0
	 * @return    string    The name of the plugin.
	 */
	public function get_classy_wp()
	{
		return $this->classy_wp;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     1.0.0
	 * @return    Classy_WP_Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader()
	{
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     1.0.0
	 * @return    string    The version number of the plugin.
	 */
	public function get_version()
	{
		return $this->version;
	}
}
