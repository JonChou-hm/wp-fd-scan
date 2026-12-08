<?php
/**
 * Plugin Name:       Cerquito – Print on Demand for Online Stores
 * Description:       Print on demand for your online store: orders with Cerquito products go to production and tracking returns to your store. Requires WooCommerce.
 * Version:           1.3.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Cerquito
 * Author URI:        https://cerquito.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cerquito
 * WC requires at least: 7.0
 * WC tested up to:   11.2
 *
 * @package Cerquito
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Upgrading from the pre-1.3.0 folder (cerquito-woocommerce): if the old copy is still active it already
 * defined the constants and functions below, so stop here instead of a fatal "cannot redeclare" error.
 */
if ( defined( 'CERQUITO_WC_VERSION' ) ) {
	return;
}

if ( ! defined( 'CERQUITO_WC_VERSION' ) ) {
	define( 'CERQUITO_WC_VERSION', '1.3.2' );
}
if ( ! defined( 'CERQUITO_WC_FILE' ) ) {
	define( 'CERQUITO_WC_FILE', __FILE__ );
}
if ( ! defined( 'CERQUITO_WC_DIR' ) ) {
	define( 'CERQUITO_WC_DIR', plugin_dir_path( __FILE__ ) );
}
/*
 * Base address of the Cerquito edge functions (no trailing slash). The build script
 * (tools/build-woo-plugin.py --api-url ...) replaces the placeholder below; a site can also
 * override it by defining CERQUITO_API_URL in wp-config.php BEFORE this plugin loads.
 */
if ( ! defined( 'CERQUITO_API_URL' ) ) {
	define( 'CERQUITO_API_URL', 'https://vjtvejrlcamvqavfmsqw.supabase.co/functions/v1' );
}

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (custom order tables).
 * The plugin only uses the WC_Order CRUD API, never the posts table, for orders.
 */
function cerquito_wc_declare_hpos_compat() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CERQUITO_WC_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'cerquito_wc_declare_hpos_compat' );

/**
 * Spanish first: every Spanish locale (es_MX, es_ES, es_AR, ...) uses the es_MX catalogue;
 * any other locale falls back to the English strings in the source.
 */
function cerquito_wc_load_textdomain() {
	$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	if ( 'es' === $locale || 0 === strpos( $locale, 'es_' ) ) {
		$mo = CERQUITO_WC_DIR . 'languages/cerquito-es_MX.mo';
		if ( file_exists( $mo ) ) {
			load_textdomain( 'cerquito', $mo );
			return;
		}
	}
}
add_action( 'init', 'cerquito_wc_load_textdomain', 0 );

/**
 * Admin notice when WooCommerce is not active.
 */
function cerquito_wc_missing_wc_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Cerquito needs WooCommerce to be installed and active.', 'cerquito' ) . '</p></div>';
}

/**
 * Load the plugin once all plugins are loaded.
 */
function cerquito_wc_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'cerquito_wc_missing_wc_notice' );
		return;
	}
	require_once CERQUITO_WC_DIR . 'includes/class-cerquito-settings.php';
	require_once CERQUITO_WC_DIR . 'includes/class-cerquito-products.php';
	require_once CERQUITO_WC_DIR . 'includes/class-cerquito-webhooks.php';
	require_once CERQUITO_WC_DIR . 'includes/class-cerquito-publisher.php';
	require_once CERQUITO_WC_DIR . 'includes/class-cerquito-test-orders.php';
	require_once CERQUITO_WC_DIR . 'includes/class-cerquito-rest.php';

	Cerquito_Settings::init();
	Cerquito_Products::init();
	Cerquito_Webhooks::init();
	Cerquito_Test_Orders::init();
	Cerquito_REST::init();
}
add_action( 'plugins_loaded', 'cerquito_wc_boot' );

/**
 * Settings link on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function cerquito_wc_action_links( $links ) {
	$url  = admin_url( 'admin.php?page=cerquito' );
	$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'cerquito' ) . '</a>';
	array_unshift( $links, $link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'cerquito_wc_action_links' );

/**
 * On deactivation, drop any delivery still waiting in WP-Cron. The connection itself stays
 * (deactivating is not disconnecting); uninstall.php and the Disconnect button do that.
 */
function cerquito_wc_deactivate() {
	if ( function_exists( 'wp_unschedule_hook' ) ) {
		wp_unschedule_hook( 'cerquito_wc_deliver' );
	}
}
register_deactivation_hook( __FILE__, 'cerquito_wc_deactivate' );
