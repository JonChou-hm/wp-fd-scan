<?php
/**
 * Plugin Name:       Dotes Fiscal
 * Plugin URI:        https://dotes.com.br/plugins/dotes-fiscal-nfe/
 * Description:       Brazilian fiscal data for WooCommerce: NCM, origin, CEST, CFOP, IBS/CBS tax classification and more on products and variations, bulk editing, an A1 digital certificate monitor with expiry alerts and a "ready for NF-e" store checklist.
 * Version:           1.1.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Dotes
 * Author URI:        https://dotes.com.br/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dotes-fiscal
 * Domain Path:       /languages
 * WC requires at least: 8.0
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOTES_FISCAL_VERSION', '1.1.2' );
define( 'DOTES_FISCAL_PLUGIN_FILE', __FILE__ );
define( 'DOTES_FISCAL_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'DOTES_FISCAL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/vendor/dotes-support/dotes-support.php'; // Shared "Pro support" sub-tab of the Dotes plugins.
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/functions.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/api.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-settings.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-ncm.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-cclasstrib.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-fields.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-product-panel.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-catalog.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-product-list.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-bulk.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-pkcs12-legacy.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-certificate-reader.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-vault.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-certificate.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-expiry.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-diagnostic.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-onboarding.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-admin-page.php';
require_once DOTES_FISCAL_PLUGIN_PATH . 'includes/class-dotes-fiscal-admin-tabs.php';

/**
 * Declares compatibility with the WooCommerce order tables (HPOS): the plugin
 * only stores product data and never reads or writes orders.
 */
function dotes_fiscal_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'dotes_fiscal_declare_compatibility' );

Dotes_Fiscal_Settings::init();
Dotes_Fiscal_Certificate::init();
Dotes_Fiscal_Expiry::init();
Dotes_Fiscal_Onboarding::init();
Dotes_Fiscal_Admin_Page::init();
Dotes_Fiscal_Admin_Tabs::init();

/**
 * Product screens: only when WooCommerce is loaded.
 */
function dotes_fiscal_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	Dotes_Fiscal_Product_Panel::init();
	Dotes_Fiscal_Product_List::init();
	Dotes_Fiscal_Bulk::init();
}
add_action( 'plugins_loaded', 'dotes_fiscal_boot', 20 );

/**
 * Activation: daily expiry check and the welcome redirect.
 *
 * @param bool $network_wide Whether the plugin was network activated.
 */
function dotes_fiscal_activate( $network_wide = false ) {
	Dotes_Fiscal_Expiry::schedule();
	if ( ! $network_wide ) {
		add_option( 'dotes_fiscal_do_activation_redirect', true, '', false );
	}
}
register_activation_hook( __FILE__, 'dotes_fiscal_activate' );

/**
 * Deactivation: removes the daily event (the data stays).
 */
function dotes_fiscal_deactivate() {
	wp_clear_scheduled_hook( Dotes_Fiscal_Expiry::HOOK );
}
register_deactivation_hook( __FILE__, 'dotes_fiscal_deactivate' );

/**
 * Redirects to the plugin page once after activation, unless activated in bulk.
 */
function dotes_fiscal_activation_redirect() {
	if ( ! get_option( 'dotes_fiscal_do_activation_redirect', false ) ) {
		return;
	}
	delete_option( 'dotes_fiscal_do_activation_redirect' );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag set by core on bulk activation.
	if ( isset( $_GET['activate-multi'] ) || wp_doing_ajax() || ! current_user_can( dotes_fiscal_capability() ) ) {
		return;
	}

	wp_safe_redirect( admin_url( 'admin.php?page=' . Dotes_Fiscal_Admin_Page::SLUG ) );
	exit;
}
add_action( 'admin_init', 'dotes_fiscal_activation_redirect' );
