<?php
/**
 * Plugin Name:       PersoNailit
 * Description:       Product personalization system for WooCommerce. Lets store owners add configurable personalization fields (text, image upload, color swatches, box swatches, and combinations) to any product.
 * Version:           1.1.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:  11.2
 * Requires Plugins:  woocommerce
 * Plugin URI:        https://personailit.ridehome.shop
 * Author:            RideHome
 * Author URI:        https://ridehome.shop
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       personailit
 * Domain Path:       /languages
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERSONAILIT_VERSION', '1.1.1' );
define( 'PERSONAILIT_PATH', plugin_dir_path( __FILE__ ) );
define( 'PERSONAILIT_URL', plugin_dir_url( __FILE__ ) );
define( 'PERSONAILIT_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Name of the recurring cron event that sweeps expired temporary uploads.
 * Shared between activation, deactivation and PersoNailit_Upload so there is
 * a single source of truth for the hook name.
 */
define( 'PERSONAILIT_CLEANUP_CRON_HOOK', 'personailit_cleanup_temp_uploads' );

/**
 * Name of the single-file cleanup event scheduled right after each upload
 * (see PersoNailit_Upload::schedule_cleanup()). Kept as a constant, next to
 * PERSONAILIT_CLEANUP_CRON_HOOK above, for the same reason: one source of
 * truth for the hook name instead of repeating the string in every place
 * that registers or fires it.
 */
define( 'PERSONAILIT_REMOVE_TEMP_FILE_HOOK', 'personailit_remove_temp_file' );

/**
 * Activation callback.
 *
 * Runs a minimal environment check and schedules the recurring cleanup of
 * expired temporary uploads. Intentionally does NOT hard-fail activation
 * when WooCommerce is missing, since WordPress does not allow an activation
 * hook to abort activation cleanly pre-5.8; the plugins_loaded check below
 * still shows an admin notice and no-ops the rest of the plugin.
 *
 * On WP 6.5+, the 'Requires Plugins: woocommerce' header above already
 * prevents activation natively (WordPress blocks it and shows its own
 * notice before this code ever runs). The manual check here remains as a
 * fallback for older WP versions and for the case where WooCommerce is
 * deactivated *after* PersoNailit is already active.
 *
 * @return void
 */
function personailit_activate() {

	if ( ! wp_next_scheduled( PERSONAILIT_CLEANUP_CRON_HOOK ) ) {
		wp_schedule_event( time(), 'daily', PERSONAILIT_CLEANUP_CRON_HOOK );
	}
}
register_activation_hook( __FILE__, 'personailit_activate' );

/**
 * Deactivation callback.
 *
 * Clears the recurring cleanup cron event. Does NOT delete uploaded files
 * or product meta on deactivation (that is what uninstall.php is for) —
 * deactivating a plugin should be reversible.
 *
 * @return void
 */
function personailit_deactivate() {

	$timestamp = wp_next_scheduled( PERSONAILIT_CLEANUP_CRON_HOOK );

	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, PERSONAILIT_CLEANUP_CRON_HOOK );
	}
}
register_deactivation_hook( __FILE__, 'personailit_deactivate' );

// Public template functions (e.g. personailit_get_listing_swatches_html()),
// see includes/functions.php and docs/hooks.md.
require_once PERSONAILIT_PATH . 'includes/functions.php';

/**
 * NOTE: load_plugin_textdomain() does not need to be called here — since
 * WordPress 4.6, plugins hosted on WordPress.org have their translations
 * loaded automatically by slug ("personailit"), and this plugin requires
 * WP 6.0+ (see readme.txt).
 */

add_action( 'plugins_loaded', function () {

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="error"><p>' .
				esc_html__( 'PersoNailit requires WooCommerce to be installed and active.', 'personailit' ) .
				'</p></div>';
		} );
		return;
	}

	// --- Layer 1: element system (depends on nothing else) ---
	// Each element type lives in its own folder under
	// includes/elements/ (e.g. includes/elements/color/class-element-color.php)
	// and is NOT manually included here: PersoNailit_Elements discovers
	// them on its own via glob(). Adding a new element just means
	// creating that folder — nothing else needs to be touched.
	require_once PERSONAILIT_PATH . 'includes/class-field-renderer.php';
	require_once PERSONAILIT_PATH . 'includes/elements/class-element-interface.php';
	require_once PERSONAILIT_PATH . 'includes/elements/class-element-defaults-interface.php';
	require_once PERSONAILIT_PATH . 'includes/elements/class-element-choice-interface.php';
	require_once PERSONAILIT_PATH . 'includes/elements/class-element-instance-settings.php';
	require_once PERSONAILIT_PATH . 'includes/class-elements.php';
	require_once PERSONAILIT_PATH . 'includes/class-combinations.php';
	require_once PERSONAILIT_PATH . 'includes/panel/shop/class-shop-swatches.php';
	require_once PERSONAILIT_PATH . 'includes/class-upload.php';
	require_once PERSONAILIT_PATH . 'includes/class-settings.php';
	require_once PERSONAILIT_PATH . 'includes/class-style-presets.php';

	// --- Layer 2: modules that consume the element system ---
	// class-products.php is split into three files — the orchestrating
	// class (WooCommerce hooks + panel skeleton) and two collaborators,
	// one per product panel tab. All three live in includes/products/,
	// the same way includes/admin/ and includes/elements/ already group
	// their own files.
	require_once PERSONAILIT_PATH . 'includes/products/class-products-elements.php';
	require_once PERSONAILIT_PATH . 'includes/products/combinations/class-products-combinations.php';
	require_once PERSONAILIT_PATH . 'includes/products/class-products-style-presets.php';
	require_once PERSONAILIT_PATH . 'includes/products/class-products.php';
	new PersoNailit_Products();

	require_once PERSONAILIT_PATH . 'includes/class-frontend.php';
	new PersoNailit_Frontend();

	// Shop swatches (the logic class is loaded in Layer 1).
	require_once PERSONAILIT_PATH . 'includes/panel/shop/class-shop-swatches-frontend.php';
	new PersoNailit_Shop_Swatches_Frontend();

	// Product panel (phones).
	require_once PERSONAILIT_PATH . 'includes/panel/class-product-panel.php';
	new PersoNailit_Product_Panel();

	// class-cart.php is split into three collaborators (validation,
	// order display/meta, price/stock) — see the docblock of
	// PersoNailit_Cart for the rationale. They live in includes/cart/.
	require_once PERSONAILIT_PATH . 'includes/cart/class-cart-validation.php';
	require_once PERSONAILIT_PATH . 'includes/cart/class-cart-order-data.php';
	require_once PERSONAILIT_PATH . 'includes/cart/class-cart-pricing.php';
	require_once PERSONAILIT_PATH . 'includes/cart/class-cart.php';
	new PersoNailit_Cart();

	new PersoNailit_Upload();

	// --- Layer 4: admin ---
	require_once PERSONAILIT_PATH . 'includes/admin/class-admin-menu.php';
	$personailit_admin_menu = new PersoNailit_Admin_Menu();

	require_once PERSONAILIT_PATH . 'includes/admin/class-admin-global-settings.php';
	new PersoNailit_Admin_Global_Settings();

	require_once PERSONAILIT_PATH . 'includes/admin/class-admin-element-settings.php';
	new PersoNailit_Admin_Element_Settings();

	require_once PERSONAILIT_PATH . 'includes/admin/class-admin-style-presets.php';
	new PersoNailit_Admin_Style_Presets();

	// --- Layer 3: more standalone utilities ---
	// After Layer 4 because enqueue_admin_assets() needs the
	// hook_suffix already set on $personailit_admin_menu to know
	// whether the current admin page is ours.
	require_once PERSONAILIT_PATH . 'includes/class-assets.php';
	new PersoNailit_Assets( $personailit_admin_menu );
} );