<?php
/**
 * Plugin Name:       ShopAltAI
 * Plugin URI:        https://shopaltai.com/integrations/wordpress
 * Description:       Generate product listings and image alt text with ShopAltAI, without leaving wp-admin. Thin API client — all generation happens on ShopAltAI's servers; this plugin pulls your live WordPress/WooCommerce content, sends it for generation, and writes the result back after you review it.
 * Version:           2.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ShopAltAI
 * Author URI:        https://shopaltai.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:        shopaltai
 *
 * @package ShopAltAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'SHOPALTAI_VERSION', '2.3.0' );
define( 'SHOPALTAI_PLUGIN_FILE', __FILE__ );
define( 'SHOPALTAI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHOPALTAI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
// Every generation call is server-to-server (this plugin's PHP backend to
// ShopAltAI's API) — no AI logic runs in WordPress itself, same thin-
// client architecture as the WaytoSEO plugin.
define( 'SHOPALTAI_API_BASE', 'https://shopaltai.com/api/integrations/wordpress' );

require_once SHOPALTAI_PLUGIN_DIR . 'includes/class-shopaltai-api-client.php';
require_once SHOPALTAI_PLUGIN_DIR . 'includes/class-shopaltai-seo-meta.php';
require_once SHOPALTAI_PLUGIN_DIR . 'includes/class-shopaltai-admin-ui.php';
require_once SHOPALTAI_PLUGIN_DIR . 'includes/class-shopaltai-async-job.php';
require_once SHOPALTAI_PLUGIN_DIR . 'includes/class-shopaltai-settings.php';
require_once SHOPALTAI_PLUGIN_DIR . 'includes/class-shopaltai-product-generator.php';
require_once SHOPALTAI_PLUGIN_DIR . 'includes/class-shopaltai-alt-text-generator.php';

/**
 * Boots the plugin — registers the admin menu and hands each screen off to
 * its own class. Every screen is manual-trigger only (per spec: no
 * webhooks, no auto-generation on new content — a screen just reflects
 * current WordPress state whenever it's opened).
 */
class ShopAltAI_Plugin {

	const MENU_SLUG = 'shopaltai';

	/**
	 * Registers every hook and hands each screen's own init() a chance to
	 * register its hooks too.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'current_screen', array( __CLASS__, 'suppress_foreign_notices' ) );

		ShopAltAI_Settings::init();
		ShopAltAI_Async_Job::init();
		ShopAltAI_Product_Generator::init();
		ShopAltAI_Alt_Text_Generator::init();
	}

	/**
	 * Other plugins (MonsterInsights, Action Scheduler, Breadcrumb NavXT,
	 * etc.) render their own admin_notices on every wp-admin screen,
	 * including ours — cluttering the space between the branded banner
	 * and the actual page content with unrelated notices. Clears every
	 * other plugin's admin_notices/all_admin_notices callback specifically
	 * on ShopAltAI's own screens. Safe to clear entirely here: none of
	 * these screens register anything of their own on these hooks — the
	 * one inline notice on Settings ("Settings saved") is rendered
	 * directly in render_page(), not via admin_notices.
	 *
	 * Hooked on current_screen (fires after admin_init, where notices are
	 * normally registered, but before admin_notices actually runs) so this
	 * reliably clears callbacks other plugins already added.
	 *
	 * Scoped to this plugin's own three screens ONLY — matched by exact
	 * screen id, not a substring check, so another plugin whose own screen
	 * id happens to contain "shopaltai" can't have its notices cleared by
	 * this too. Never runs on any screen outside this list, and never
	 * touches the front end (this hook only fires in wp-admin).
	 */
	public static function suppress_foreign_notices() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::own_screen_ids(), true ) ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	/**
	 * The three screen ids WordPress actually assigns to the pages
	 * registered in register_admin_menu() below. The Settings submenu
	 * reuses MENU_SLUG as its own menu_slug (add_submenu_page's documented
	 * way of making a submenu double as the top-level page), so it never
	 * gets a separate id of its own — it shares the top-level page's
	 * toplevel_page_{slug} id. Product Generator and Alt Text Generator
	 * have distinct submenu slugs, so each gets its own
	 * {parent_slug}_page_{submenu_slug} id, per WordPress's own
	 * hook-naming convention (get_plugin_page_hookname).
	 */
	protected static function own_screen_ids() {
		return array(
			'toplevel_page_' . self::MENU_SLUG,
			self::MENU_SLUG . '_page_shopaltai-product-generator',
			self::MENU_SLUG . '_page_shopaltai-alt-text-generator',
		);
	}

	/**
	 * Registers the top-level ShopAltAI menu and its three submenu screens.
	 */
	public static function register_admin_menu() {
		add_menu_page(
			__( 'ShopAltAI', 'shopaltai' ),
			__( 'ShopAltAI', 'shopaltai' ),
			'manage_options',
			self::MENU_SLUG,
			array( 'ShopAltAI_Settings', 'render_page' ),
			self::menu_icon(),
			58
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'shopaltai' ),
			__( 'Settings', 'shopaltai' ),
			'manage_options',
			self::MENU_SLUG,
			array( 'ShopAltAI_Settings', 'render_page' )
		);

		// Registered on manage_options, not manage_woocommerce — the latter
		// is only granted to roles by WooCommerce's own activation routine,
		// so on a site that has never had WooCommerce active, even an
		// Administrator lacks it and WordPress's own menu-capability check
		// would 403 this page before ShopAltAI_Product_Generator::
		// render_page()'s own "WooCommerce isn't active" notice ever gets a
		// chance to render (confirmed directly: current_user_can(
		// 'manage_woocommerce' ) is false for an Administrator on a clean
		// install). manage_options lets the page load so that graceful
		// notice actually works; the real generate/apply AJAX actions
		// still check manage_woocommerce themselves (see
		// ShopAltAI_Product_Generator::ajax_generate()/ajax_apply()),
		// which is correct there since WooCommerce must genuinely be
		// active for those to ever be reachable through the UI.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Product Generator', 'shopaltai' ),
			__( 'Product Generator', 'shopaltai' ),
			'manage_options',
			'shopaltai-product-generator',
			array( 'ShopAltAI_Product_Generator', 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Alt Text Generator', 'shopaltai' ),
			__( 'Alt Text Generator', 'shopaltai' ),
			'upload_files',
			'shopaltai-alt-text-generator',
			array( 'ShopAltAI_Alt_Text_Generator', 'render_page' )
		);
	}

	/**
	 * Base64 SVG data URI for the admin-menu icon, built from the same
	 * icon.svg used in the branded banner (ShopAltAI_Admin_UI::render_banner)
	 * — one source asset, not a re-drawn icon per placement. WordPress
	 * masks/tints any SVG data URI menu icon to match the admin color
	 * scheme (standard core behavior, same as every other wp-admin menu
	 * icon), so it renders as a monochrome silhouette here rather than in
	 * full color — the icon's actual violet/cyan colors show in the
	 * banner instead, which isn't subject to that treatment.
	 */
	protected static function menu_icon() {
		$path = SHOPALTAI_PLUGIN_DIR . 'assets/icon.svg';
		if ( ! file_exists( $path ) ) {
			return 'dashicons-sparkles';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading this plugin's own bundled local asset file, not a remote URL; wp_remote_get() doesn't apply here.
		$svg = file_get_contents( $path );
		if ( false === $svg ) {
			return 'dashicons-sparkles';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- not obfuscation: building a "data:image/svg+xml;base64,..." data URI, the standard way add_menu_page()'s $icon_url argument accepts an inline SVG icon.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Loaded only on our own admin pages — one shared admin.js/admin.css
	 * for every screen (select-all + cap, sequential generate with a
	 * progress list, accept/edit review rows) rather than duplicating that
	 * logic per screen.
	 *
	 * @param string $hook The current admin page's hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( strpos( $hook, self::MENU_SLUG ) === false ) {
			return;
		}

		wp_enqueue_style( 'shopaltai-admin', SHOPALTAI_PLUGIN_URL . 'assets/admin.css', array(), SHOPALTAI_VERSION );
		wp_enqueue_script( 'shopaltai-admin', SHOPALTAI_PLUGIN_URL . 'assets/admin.js', array( 'jquery' ), SHOPALTAI_VERSION, true );
		wp_localize_script(
			'shopaltai-admin',
			'ShopAltAI',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'shopaltai_admin' ),
				'maxBatch'  => 20,
				// Settings screen only (admin.js no-ops its own selectors
				// elsewhere) — whether to auto-run the connection test on
				// load, same as the inline script this replaced used to
				// decide with PHP's own $has_key.
				'hasApiKey' => '' !== ShopAltAI_Settings::get_api_key(),
				// Translated strings the Settings screen's "Test connection"
				// button needs — passed through here instead of esc_js()
				// inside an inline <script> block (WordPress.org plugin
				// review: inline scripts should go through wp_localize_script
				// so translations and output stay on the same enqueue/escape
				// path as everything else, and Content-Security-Policy sites
				// aren't broken by a same-origin-only inline script).
				'i18n'      => array(
					'testing'          => __( 'Testing…', 'shopaltai' ),
					'connected'        => __( 'Connected', 'shopaltai' ),
					'connectionFailed' => __( 'Connection failed', 'shopaltai' ),
				),
			)
		);
	}
}

ShopAltAI_Plugin::init();
