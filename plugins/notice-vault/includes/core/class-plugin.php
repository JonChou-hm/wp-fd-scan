<?php
/**
 * Plugin Class
 *
 * Main plugin orchestrator. Initializes all components.
 *
 * @package Notice_Vault
 * @subpackage Core
 */

namespace Notice_Vault\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin Class
 *
 * Singleton pattern. Main entry point for the plugin.
 *
 * @since 1.0.0
 */
class Plugin {


	/**
	 * Plugin instance.
	 *
	 * @var Plugin
	 */
	private static $instance = null;

	/**
	 * Loader instance.
	 *
	 * @var Loader
	 */
	protected $loader;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Notice Storage instance.
	 *
	 * @var \Notice_Vault\Notices\Notice_Storage
	 */
	protected $storage;

	/**
	 * Get plugin instance (Singleton).
	 *
	 * @since 1.0.0
	 * @return Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->version = NOTICE_VAULT_VERSION;
		$this->loader  = new Loader();

		// Run pending migrations on `init`, not here. This constructor runs on
		// `plugins_loaded`; the migrator seeds per-type rules through
		// Notice_Classifier::get_types(), whose translated labels were the first
		// `__()` calls of the request. Core answers an early translation by
		// resolving the locale, which in admin resolves the current user before
		// `init` (bypassing any `determine_current_user` filter added later) and,
		// on localized sites, logs a `_doing_it_wrong` on every admin request.
		// Nothing queries the table before `init`: capture, the admin bar, the
		// settings page and the AJAX handlers all run later. Admin-only — the
		// front end never needs this, and the cleanup cron calls it itself.
		if ( is_admin() ) {
			add_action( 'init', array( Upgrader::class, 'maybe_upgrade' ), 0 );
		}

		$this->storage = new \Notice_Vault\Notices\Notice_Storage();

		$this->load_dependencies();
		$this->define_admin_hooks();
		$this->define_notice_hooks();

		// The cleanup cron callback must be registered on EVERY request. wp-cron.php
		// bootstraps WordPress without WP_ADMIN, so an admin-gated registration would
		// leave the scheduled event with no listener and expired notices would never
		// be swept. Registering a single action is negligible on the front end.
		Cleanup::register_hook();

		// Scheduling is a write and only needs to happen in admin.
		if ( is_admin() ) {
			Cleanup::maybe_schedule();
		}

		// Register GDPR personal-data exporter/eraser for captured notices.
		Privacy::init();
	}

	/**
	 * Load required dependencies.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function load_dependencies() {
		// Dependencies are autoloaded via PSR-4.
		// This method is here for any manual requires if needed.
	}

	/**
	 * Define admin-related hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function define_admin_hooks() {
		// Only load admin components in admin area.
		if ( ! is_admin() ) {
			return;
		}

		// Initialize Settings Page.
		$settings_page = new \Notice_Vault\Admin\Settings_Page();
		$this->loader->add_action( 'admin_menu', $settings_page, 'add_settings_page' );
		$this->loader->add_action( 'admin_init', $settings_page, 'register_settings' );
		$this->loader->add_action( 'admin_enqueue_scripts', $settings_page, 'enqueue_assets' );
		$this->loader->add_filter( 'plugin_action_links_' . NOTICE_VAULT_PLUGIN_BASENAME, $settings_page, 'add_plugin_action_links' );

		// Initialize Notice Popup.
		$notice_popup = new \Notice_Vault\Admin\Notice_Popup( $this->storage );
		$this->loader->add_action( 'admin_enqueue_scripts', $notice_popup, 'enqueue_assets' );
		$this->loader->add_action( 'admin_footer', $notice_popup, 'render_popup' );
		$this->loader->add_action( 'wp_ajax_notice_vault_get_notices', $notice_popup, 'ajax_get_notices' );
		$this->loader->add_action( 'wp_ajax_notice_vault_mark_read', $notice_popup, 'ajax_mark_read' );
		$this->loader->add_action( 'wp_ajax_notice_vault_dismiss_notice', $notice_popup, 'ajax_dismiss_notice' );
		$this->loader->add_action( 'wp_ajax_notice_vault_mark_all_read', $notice_popup, 'ajax_mark_all_read' );
		$this->loader->add_action( 'wp_ajax_notice_vault_clear_all', $notice_popup, 'ajax_clear_all' );

		// Initialize Admin Toolbar.
		$admin_toolbar = new \Notice_Vault\Toolbar\Admin_Toolbar( $this->storage );
		$this->loader->add_action( 'admin_bar_menu', $admin_toolbar, 'add_toolbar_item', 999 );
	}

	/**
	 * Define notice capture hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function define_notice_hooks() {
		// Only capture notices in admin area.
		if ( ! is_admin() ) {
			return;
		}

		// Initialize Notice Capture.
		// NOTE: all_admin_notices fires *after* the three specialized hooks, so its
		// buffer is independent and must be bracketed separately.
		$notice_capture = new \Notice_Vault\Notices\Notice_Capture( $this->storage );
		$this->loader->add_action( 'admin_notices', $notice_capture, 'start_capture', 0 );
		$this->loader->add_action( 'admin_notices', $notice_capture, 'end_capture', 9999 );
		$this->loader->add_action( 'network_admin_notices', $notice_capture, 'start_capture', 0 );
		$this->loader->add_action( 'network_admin_notices', $notice_capture, 'end_capture', 9999 );
		$this->loader->add_action( 'user_admin_notices', $notice_capture, 'start_capture', 0 );
		$this->loader->add_action( 'user_admin_notices', $notice_capture, 'end_capture', 9999 );
		$this->loader->add_action( 'all_admin_notices', $notice_capture, 'start_capture', 0 );
		$this->loader->add_action( 'all_admin_notices', $notice_capture, 'end_capture', 9999 );

		// in_admin_header fires earlier in admin-header.php than the notice hooks and
		// is where several plugins now render promotional banners (Elementor, Yoast,
		// Jetpack, Wordfence and others). It is a general-purpose hook rather than a
		// notices hook — WooCommerce builds its admin nav there — so this pair runs in
		// strict mode and returns anything that isn't notice-shaped to the page.
		// Priority 1, not 0: core renders the whole admin bar on this hook at 0
		// (default-filters.php), and sharing its priority left the order to
		// registration sequence alone.
		$this->loader->add_action( 'in_admin_header', $notice_capture, 'start_header_capture', 1 );
		$this->loader->add_action( 'in_admin_header', $notice_capture, 'end_capture', 9999 );
	}

	/**
	 * Run the plugin.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * Get the loader.
	 *
	 * @since 1.0.0
	 * @return Loader
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Get plugin version.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Get the shared Notice_Storage instance.
	 *
	 * @since 1.0.0
	 * @return \Notice_Vault\Notices\Notice_Storage
	 */
	public function get_storage() {
		return $this->storage;
	}
}
