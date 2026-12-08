<?php

/**
 * Plugin Name: Storzen – Elementor Builder with Widgets & Conversion Modules for WooCommerce
 * Plugin URI:  https://storzen.webtend.net/
 * Description: Build converting WooCommerce stores with Elementor — 35+ widgets + 15 conversion modules: variation swatches, wishlist, quick view, back in stock, sticky add to cart, compare, order bump & more.
 * Version:     1.1.7
 * Tested up to: 7.1
 * WC requires at least: 7.0
 * WC tested up to: 11.2
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author:      WebTend
 * Author URI:  https://webtend.net/
 * Text Domain: storzen
 * Domain Path:  /languages
 * License:     GPL v2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 *
 */

if (! defined('ABSPATH')) {
	die;
}

/*
 * Bail out early if the premium "Storzen Pro" plugin is active.
 *
 * Both plugins share the same constants, classes, hooks and assets, so running
 * them together would cause fatal "already defined / declared" conflicts. When
 * Pro is present it supersedes the free version, so we simply stop loading here.
 *
 * We check by plugin path (not by constant) because plugin load order is not
 * guaranteed — the free plugin may boot before Pro has had a chance to define
 * its STORZEN_PRO_* constants.
 *
 * @since 1.1.1
 */
if (! function_exists('storzen_is_pro_active')) {
	function storzen_is_pro_active() {
		// Already loaded in this request (Pro booted before us).
		if ( defined( 'STORZEN_PRO_VERSION' ) || class_exists( 'Storzen_Pro_Init', false ) ) {
			return true;
		}

		if (! function_exists('is_plugin_active')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$pro = 'storzen-pro/storzen-pro.php';
		// Covers both single-site and network (multisite) activation.
		return is_plugin_active($pro) || (is_multisite() && is_plugin_active_for_network($pro));
	}
}

// Declared before the Pro early-return below: WooCommerce records these
// against this plugin FILE, so they must run even when Pro supersedes
// this plugin's runtime. Otherwise WC reports storzen as "uncertain"
// and shows the incompatible-plugins notice.
// Declare WooCommerce feature compatibility.
add_action(
	'before_woocommerce_init',
	static function() {
		if ( ! class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		/*
		 * HPOS (High-Performance Order Storage) — fully compatible.
		 * Storzen never queries wp_posts for orders; it uses WC CRUD
		 * methods and hooks only.
		 */
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);

		/*
		 * Cart & Checkout Blocks — compatible.
		 *
		 * Storzen's only globally-registered classic-checkout code is the
		 * checkout/form-coupon.php template override, which detects the Blocks
		 * checkout via CartCheckoutUtils::is_checkout_block_default() and
		 * returns the unmodified template. The shipping bar registers the
		 * Blocks-side hook when the checkout page uses the block. The Elementor
		 * checkout widget's woocommerce_checkout_* hooks run only inside its
		 * own render(), i.e. only on pages where the merchant placed a classic
		 * checkout widget.
		 *
		 * Nothing here modifies or breaks the Blocks checkout, so declare true.
		 */
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'cart_checkout_blocks',
			__FILE__,
			true
		);
	}
);

if (storzen_is_pro_active()) {
	return;
}

/*
 * Clean-up: versions up to 1.1.7 scheduled a daily 'storzen_license_check' event.
 * The free plugin no longer contains any license manager, so remove the orphaned event.
 *
 * @since 1.1.8
 */
add_action(
	'init',
	static function () {
		if (wp_next_scheduled('storzen_license_check')) {
			wp_clear_scheduled_hook('storzen_license_check');
		}
	}
);

/*
 * Define Plugin Dir Path
 * @since 1.0.0
 */
define('STORZEN_FILE',      __FILE__);
define('STORZEN_ROOT_PATH', plugin_dir_path(__FILE__));
define('STORZEN_ROOT_URL',  plugin_dir_url(__FILE__));
define('STORZEN_INC',       STORZEN_ROOT_PATH . 'inc');
define('STORZEN_CSS',       STORZEN_ROOT_URL  . 'assets/css');
define('STORZEN_JS',        STORZEN_ROOT_URL  . 'assets/js');
define('STORZEN_IMG',       STORZEN_ROOT_URL  . 'assets/img');
define('STORZEN_ELEMENTOR', STORZEN_ROOT_PATH . 'elementor');

/*
 * Alias the bare Storzen_* constants used by shared module classes.
 * Modules copied from the free plugin reference STORZEN_ROOT_URL, STORZEN_INC,
 * and STORZEN_VERSION directly — aliasing here lets us keep those files
 * byte-identical with the free plugin so future updates merge cleanly.
 *
 * Guarded with defined() in case the standalone free plugin tried to define
 * them first (the free plugin self-disables when Pro is active, but the
 * guard is defensive and harmless).
 *
 * @since 1.0.9
 */
// Constants already defined above.
/*
 * The free plugin has no license manager and no license checks. STORZEN_IS_PRO is
 * kept only as a compatibility constant for code shared with the separate
 * "Storzen Pro" plugin (which supersedes this plugin and defines it as 'yes').
 */
if ( ! defined( 'STORZEN_IS_PRO' ) ) {
	define( 'STORZEN_IS_PRO', 'no' );
}

/** Plugin version **/
define('STORZEN_VERSION', '1.1.7');

// Shared modules reference STORZEN_VERSION — alias it to the Pro version so
// cache-busting query strings stay accurate across Pro updates.

// ── Storzen framework (bundled inside lib/storzen/) ──────────────────────
// Registers its own PK_* constants only if standalone Storzen is NOT active.
if (! defined('SZ_VERSION')) {
	define('SZ_VERSION', '3.1.0');
	define('SZ_FILE',    __FILE__);
	define('SZ_DIR',     STORZEN_ROOT_PATH . 'lib/storzen/');
	define('SZ_URL',     STORZEN_ROOT_URL  . 'lib/storzen/');
}

// PSR-4 autoloader for Storzen namespace
if (! class_exists('Storzen\\Panel')) {
	spl_autoload_register(function ($class) {
		if (strpos($class, 'Storzen\\') !== 0) {
			return;
		}
		$rel  = str_replace(array('Storzen\\', '\\'), array('', '/'), $class);
		$path = SZ_DIR . 'framework/' . $rel . '.php';
		if (file_exists($path)) {
			require_once $path;
		}
	});
}

/**
 * Load plugin textdomain.
 */
// Translation loading is handled automatically by WordPress (since WP 4.6) using the plugin slug.

/*
 * Require plugin init file
 */
// Load core init class.
if ( file_exists( STORZEN_INC . '/class-storzen-init.php' ) ) {
	require_once STORZEN_INC . '/class-storzen-init.php';
}

// Load setup health helpers (used by the wizard and the Modules screen).
if ( file_exists( STORZEN_INC . '/class-storzen-setup-health.php' ) ) {
	require_once STORZEN_INC . '/class-storzen-setup-health.php';
}

// Load setup wizard.
if ( file_exists( STORZEN_INC . '/class-storzen-setup-wizard.php' ) ) {
	require_once STORZEN_INC . '/class-storzen-setup-wizard.php';
}

// Instantiate setup wizard (hooks register in constructor).
add_action(
	'plugins_loaded',
	static function() {
		if ( class_exists( 'Storzen_Setup_Wizard' ) ) {
			new Storzen_Setup_Wizard();
		}
	},
	11
);

// Load product meta helper.
if ( file_exists( STORZEN_INC . '/product-meta-storzen.php' ) ) {
	require_once STORZEN_INC . '/product-meta-storzen.php'; // v1.1.4
}

/**
 * Add "Settings" and "Go Pro" action links on the WordPress Plugins screen,
 * shown directly under the plugin name (alongside Activate / Deactivate).
 *
 * The "Go Pro" link is only added when the free version is running. When the
 * Pro license is active (STORZEN_IS_PRO === 'yes'), only the Settings link
 * appears, which is the correct behaviour for paying customers.
 *
 * @since 1.1.1
 *
 * @param string[] $links Existing action links.
 * @return string[] Modified action links.
 */
function storzen_plugin_action_links($links) {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url(admin_url('admin.php?page=storzen')),
		esc_html__('Settings', 'storzen')
	);

	$wizard_link = sprintf(
		'<a href="%s" style="color:#7c3aed;font-weight:600;">%s</a>',
		esc_url(admin_url('admin.php?page=storzen-setup-wizard')),
		esc_html__('⚡ Setup Wizard', 'storzen')
	);

	// Prepend Settings link so it appears first.
	array_unshift($links, $wizard_link);
	array_unshift($links, $settings_link);

	// Only show "Go Pro" when running the free / unlicensed version.
	if (! defined('STORZEN_IS_PRO') || STORZEN_IS_PRO !== 'yes') {
		$go_pro_link = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer" style="color:#f5610b;font-weight:600;">%s</a>',
			esc_url('https://webtend.net/storzen'),
			esc_html__('Go Pro', 'storzen')
		);

		// Insert "Go Pro" right after Settings (index 1).
		array_splice($links, 1, 0, array($go_pro_link));
	}

	return $links;
}

// Reset wizard on activation so the notice shows again.
register_activation_hook( __FILE__, array( 'Storzen_Setup_Wizard', 'on_activation' ) );
// Set redirect flag for setup wizard.
register_activation_hook( __FILE__, static function() {
	add_option( 'storzen_wizard_redirect', '1', '', false ); // autoload=false — transient-like flag, not needed on every page
} );



add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'storzen_plugin_action_links');
