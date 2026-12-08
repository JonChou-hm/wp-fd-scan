<?php
/**
 * Plugin Name: Joyvo Marketplace
 * Plugin URI:  https://www.joyvo.com/plugins/joyvo-marketplace
 * Description: Turn your WooCommerce store into a multi-vendor marketplace with seller stores, a seller dashboard, commissions and payouts, run from wp-admin.
 * Version:     1.3.5
 * Author:      Joyvo
 * Author URI:  https://www.joyvo.com/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: joyvo-marketplace
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 *
 * Owner 2026-10-05: "Where on God's green earth is my marketplace plug-in like dokan". Dokan-class multi-vendor for
 * WooCommerce, with stronger wp-admin control. Audit-pinned by `marketplace_plugin_intact`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JVMK_VERSION', '1.3.5' );
define( 'JVMK_FILE', __FILE__ );
define( 'JVMK_DIR', plugin_dir_path( __FILE__ ) );
define( 'JVMK_URL', plugin_dir_url( __FILE__ ) );
define( 'JVMK_OPT', 'jvmk_settings' );
define( 'JVMK_ROLE', 'jvmk_vendor' );
define( 'JVMK_BRAND', 'Joyvo' );
define( 'JVMK_DEFAULT_API', 'https://www.joyvo.com' );

require_once JVMK_DIR . 'includes/class-jvmk-install.php';
require_once JVMK_DIR . 'includes/class-jvmk-settings.php';
require_once JVMK_DIR . 'includes/class-jvmk-vendor.php';
require_once JVMK_DIR . 'includes/class-jvmk-ledger.php';
require_once JVMK_DIR . 'includes/class-jvmk-orders.php';
require_once JVMK_DIR . 'includes/class-jvmk-pro.php';
require_once JVMK_DIR . 'includes/class-jvmk-store.php';
require_once JVMK_DIR . 'includes/class-jvmk-dashboard.php';
require_once JVMK_DIR . 'includes/class-jvmk-admin.php';
require_once JVMK_DIR . 'includes/class-jvmk-more.php';
require_once JVMK_DIR . 'includes/class-jvmk-admin-more.php';
// Marketplace Pro (2026-11-25): in the plugin from joyvo.com only. The WordPress.org build ships without pro/ - nothing locked
// sits in it - and the marketplace runs the same without it. Pin: marketplace_pro_files_optional_intact.
if ( file_exists( JVMK_DIR . 'pro/loader.php' ) ) {
	require_once JVMK_DIR . 'pro/loader.php';
}

// Works with WooCommerce's order tables (HPOS): orders are read through wc_get_order() / WC_Order only.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'JVMK_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'JVMK_Install', 'deactivate' ) );

/**
 * Boot after WooCommerce is loaded; tell the admin when it is missing.
 */
function jvmk_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Joyvo Marketplace needs WooCommerce. Install and activate WooCommerce to start selling.', 'joyvo-marketplace' ) . '</p></div>';
			}
		);
		return;
	}
	JVMK_Install::maybe_upgrade();
	JVMK_Vendor::init();
	JVMK_Orders::init();
	JVMK_Store::init();
	JVMK_Dashboard::init();
	JVMK_More::init();
	JVMK_Pro::init();
	if ( is_admin() ) {
		JVMK_Admin::init();
		JVMK_Admin_More::init();
	}
}
add_action( 'plugins_loaded', 'jvmk_boot', 20 );

/**
 * Front-end styles.
 */
function jvmk_assets() {
	wp_enqueue_style( 'jvmk', JVMK_URL . 'assets/jvmk.css', array(), JVMK_VERSION );
}
add_action( 'wp_enqueue_scripts', 'jvmk_assets' );

// Translations: WordPress loads them for this plugin by its text domain (joyvo-marketplace) - no manual loading needed since WordPress 4.6.
