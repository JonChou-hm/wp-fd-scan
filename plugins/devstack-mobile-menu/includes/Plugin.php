<?php
/**
 * DS Mobile Menu — Core Plugin Orchestrator
 *
 * Singleton entry point. Bootstraps all sub-systems and wires them together
 * through the Loader. Never performs business logic directly — delegates
 * everything to dedicated service classes.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu;

defined( 'ABSPATH' ) || exit;

use DSMobileMenu\Admin\Admin;
use DSMobileMenu\Ajax\ImportExportAjax;
use DSMobileMenu\Ajax\MenuItemsAjax;
use DSMobileMenu\Ajax\StyleAjax;
use DSMobileMenu\Core\Assets;
use DSMobileMenu\Core\FrontEnd;
use DSMobileMenu\Core\Renderer;
use DSMobileMenu\Core\StyleGenerator;
use DSMobileMenu\Core\Visibility;
use DSMobileMenu\WooCommerce\CartBadge;
use DSMobileMenu\WooCommerce\WooIntegration;

/**
 * Main plugin class (Singleton).
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @since  1.0.0
	 * @var    static|null
	 */
	private static ?self $instance = null;

	/**
	 * Hook loader.
	 *
	 * @since 1.0.0
	 * @var   Loader
	 */
	private Loader $loader;

	/**
	 * Core services.
	 */
	private Visibility $visibility;
	private StyleGenerator $style_gen;
	private Renderer $renderer;
	private Assets $assets;
	private FrontEnd $frontend;

	/**
	 * Plugin version.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private string $version;

	/**
	 * Private constructor — use Plugin::instance().
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->version = DSMM_VERSION;
		$this->loader  = new Loader();

		$this->register_services();
		$this->loader->run();

		/**
		 * Fires when the DS Mobile Menu plugin has finished loading.
		 *
		 * @since 1.0.0
		 * @param Plugin $instance The main plugin instance.
		 */
		do_action( 'dsmm_loaded', $this );
	}

	/**
	 * Retrieve or create the singleton instance.
	 *
	 * @since  1.0.0
	 * @return static
	 */
	public static function instance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	/**
	 * Prevent cloning of the singleton.
	 *
	 * @since 1.0.0
	 */
	private function __clone() {}

	// ---------------------------------------------------------------------------
	// Service registration
	// ---------------------------------------------------------------------------

	/**
	 * Instantiate all services and register their hooks.
	 *
	 * @since 1.0.0
	 */
	private function register_services(): void {
		// --- Core services ---
		$this->visibility = new Visibility();
		$this->style_gen  = new StyleGenerator();
		$this->renderer   = new Renderer( $this->visibility, $this->style_gen );
		$this->assets     = new Assets( $this->style_gen, $this->visibility );
		$this->frontend   = new FrontEnd( $this->renderer, $this->visibility, $this->assets );

		// Front-end.
		$this->loader->add_action( 'wp_enqueue_scripts', $this->assets, 'enqueue' );
		$this->loader->add_action( 'wp_footer', $this->frontend, 'output_nav', 100 );

		// --- Admin ---
		if ( is_admin() ) {
			$admin = new Admin();
			$this->loader->add_action( 'admin_menu', $admin, 'register_pages' );
			$this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_assets' );
			$this->loader->add_filter( 'plugin_action_links_' . plugin_basename( DSMM_FILE ), $admin, 'add_action_links' );
		}

		// --- AJAX handlers (admin-only — no nopriv needed for settings) ---
		$menu_ajax  = new MenuItemsAjax();
		$style_ajax = new StyleAjax( $this->style_gen );
		$ie_ajax    = new ImportExportAjax();

		$this->loader->add_action( 'wp_ajax_dsmm_save_menu_items', $menu_ajax, 'handle' );
		$this->loader->add_action( 'wp_ajax_dsmm_save_general', $menu_ajax, 'handle_general' );
		$this->loader->add_action( 'wp_ajax_dsmm_save_visibility', $menu_ajax, 'handle_visibility' );
		$this->loader->add_action( 'wp_ajax_dsmm_save_layout', $menu_ajax, 'handle_layout' );
		$this->loader->add_action( 'wp_ajax_dsmm_save_style', $style_ajax, 'handle' );
		$this->loader->add_action( 'wp_ajax_dsmm_export_settings', $ie_ajax, 'handle_export' );
		$this->loader->add_action( 'wp_ajax_dsmm_import_settings', $ie_ajax, 'handle_import' );
		$this->loader->add_action( 'wp_ajax_dsmm_reset_settings', $ie_ajax, 'handle_reset' );

		// --- WooCommerce integration ---
		if ( class_exists( 'WooCommerce' ) ) {
			$cart_badge = new CartBadge();
			$this->loader->add_filter(
				'woocommerce_add_to_cart_fragments',
				$cart_badge,
				'add_fragment',
				10,
				1
			);
			$this->loader->add_action( 'wp_ajax_dsmm_get_cart_count', $cart_badge, 'ajax_cart_count' );
			$this->loader->add_action( 'wp_ajax_nopriv_dsmm_get_cart_count', $cart_badge, 'ajax_cart_count' );
		}
	}

	// ---------------------------------------------------------------------------
	// Accessors
	// ---------------------------------------------------------------------------

	/**
	 * Get the plugin version.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function get_version(): string {
		return $this->version;
	}

	/**
	 * Get the hook Loader instance.
	 *
	 * @since  1.0.0
	 * @return Loader
	 */
	public function get_loader(): Loader {
		return $this->loader;
	}

	/**
	 * Get the Visibility service.
	 *
	 * @since 1.0.0
	 * @return Visibility
	 */
	public function get_visibility(): Visibility {
		return $this->visibility;
	}

	/**
	 * Get the StyleGenerator service.
	 *
	 * @since 1.0.0
	 * @return StyleGenerator
	 */
	public function get_style_generator(): StyleGenerator {
		return $this->style_gen;
	}

	/**
	 * Get the Renderer service.
	 *
	 * @since 1.0.0
	 * @return Renderer
	 */
	public function get_renderer(): Renderer {
		return $this->renderer;
	}

	/**
	 * Get the Assets service.
	 *
	 * @since 1.0.0
	 * @return Assets
	 */
	public function get_assets(): Assets {
		return $this->assets;
	}

	/**
	 * Get the FrontEnd service.
	 *
	 * @since 1.0.0
	 * @return FrontEnd
	 */
	public function get_frontend(): FrontEnd {
		return $this->frontend;
	}
}
