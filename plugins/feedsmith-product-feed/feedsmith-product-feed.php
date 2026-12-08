<?php
/**
 * Plugin Name: Feedsmith Product Feed
 * Plugin URI: https://feedsmith.app
 * Description: Lets Feedsmith read your WooCommerce product catalogue through one read-only, key-protected endpoint.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * WC tested up to: 11.3
 * Author: Feedsmith
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: feedsmith-product-feed
 *
 * @package Feedsmith_Product_Feed
 */

defined( 'ABSPATH' ) || exit;

define( 'FEEDSMITH_VERSION', '1.0.0' );
define( 'FEEDSMITH_KEY_OPTION', 'feedsmith_key_hash' );
define( 'FEEDSMITH_ROUTE', '/feedsmith/v1/products' );

/**
 * The plugin does not touch orders; this only stops the HPOS incompatibility warning.
 */
function feedsmith_declare_hpos() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'feedsmith_declare_hpos' );

/**
 * Load the plugin only when WooCommerce is running.
 */
function feedsmith_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'feedsmith_missing_woocommerce_notice' );
		return;
	}
	require_once __DIR__ . '/includes/feedsmith-auth.php';
	require_once __DIR__ . '/includes/feedsmith-meta.php';
	require_once __DIR__ . '/includes/feedsmith-rest.php';
	if ( is_admin() ) {
		require_once __DIR__ . '/includes/feedsmith-admin.php';
	}
}
add_action( 'plugins_loaded', 'feedsmith_init' );

/**
 * Admin notice shown when WooCommerce is inactive.
 */
function feedsmith_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Feedsmith Product Feed needs WooCommerce to be installed and active.', 'feedsmith-product-feed' ) . '</p></div>';
}

/**
 * Add a settings link on the plugins page.
 *
 * @param string[] $links Existing links.
 * @return string[]
 */
function feedsmith_plugin_links( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( admin_url( 'admin.php?page=feedsmith-product-feed' ) ) . '">' . esc_html__( 'Settings', 'feedsmith-product-feed' ) . '</a>'
	);
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'feedsmith_plugin_links' );
