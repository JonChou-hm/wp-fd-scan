<?php
/**
 * Core plugin class. Registers all hooks for Kinda SEO Manager.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kinda_SEO_Manager {

	/**
	 * Admin handler instance.
	 *
	 * @var Kinda_SEO_Manager_Admin
	 */
	protected $admin;

	/**
	 * Metaboxes and taxonomy handler instance.
	 *
	 * @var Kinda_SEO_Manager_Metaboxes
	 */
	protected $metaboxes;

	/**
	 * Frontend renderer instance.
	 *
	 * @var Kinda_SEO_Manager_Frontend
	 */
	protected $frontend;

	public function __construct() {
		$this->admin     = new Kinda_SEO_Manager_Admin();
		$this->metaboxes = new Kinda_SEO_Manager_Metaboxes();
		$this->frontend  = new Kinda_SEO_Manager_Frontend();
	}

	/**
	 * Register all hooks.
	 */
	public function run() {

		// Adds the "Kinda SEO" item + Settings tab to the WP admin dashboard menu.
		add_action( 'admin_menu', array( $this->admin, 'register_admin_menu' ) );

		// Registers settings/sections/fields (Settings API) for the tabs.
		add_action( 'admin_init', array( $this->admin, 'register_settings' ) );

		// Handles Magic Integration POST/GET actions.
		add_action( 'admin_init', array( $this->admin, 'handle_magic_actions' ) );
		add_action( 'wp_ajax_kinda_seo_update_image_alt', array( $this->admin, 'ajax_update_image_alt' ) );

		// Loads admin-only CSS/JS, only on this plugin's screens.
		add_action( 'admin_enqueue_scripts', array( $this->admin, 'enqueue_admin_assets' ) );
		add_action( 'admin_footer', array( $this->admin, 'render_admin_loader' ) );

		// Adds a "Settings" link on the Plugins list page for quick access.
		add_filter( 'plugin_action_links_' . KINDA_SEO_MANAGER_PLUGIN_BASENAME, array( $this->admin, 'add_settings_action_link' ) );

		// Run metaboxes and taxonomy fields hook registrations.
		$this->metaboxes->run();

		// Run frontend hooks to output meta.
		$this->frontend->run();

		// Custom columns for posts/pages lists in the admin panel
		add_filter( 'manage_posts_columns', array( $this->admin, 'add_custom_seo_columns' ) );
		add_filter( 'manage_pages_columns', array( $this->admin, 'add_custom_seo_columns' ) );
		add_action( 'manage_posts_custom_column', array( $this->admin, 'render_custom_seo_columns' ), 10, 2 );
		add_action( 'manage_pages_custom_column', array( $this->admin, 'render_custom_seo_columns' ), 10, 2 );

		// Hide/Disable Yoast SEO in editor screens if overridden
		add_action( 'add_meta_boxes', array( $this->admin, 'remove_yoast_metabox' ), 99 );
	}
}
