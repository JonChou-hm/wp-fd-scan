<?php
/**
 * Plugin Name: ShopFlow for asana
 * Requires Plugins: woocommerce
 * Description: Automatically sync WooCommerce orders to Asana tasks.
 * Version: 1.0.1
 * Author: Xplodman
 * Author URI: https://github.com/xplodman/
 * License: GPL2
 * Text Domain: shopflow-for-asana
 *
 * @package shopflow-for-asana
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'XSFFA_PLUGIN_URL', plugins_url( '', __FILE__ ) . '/' );
define( 'XSFFA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'XSFFA_PLUGIN_BASEDIR', plugin_basename( __FILE__ ) . '/' );
define( 'XSFFA_PLUGIN_REL_PATH', dirname( XSFFA_PLUGIN_BASEDIR ) . '/' );
define( 'XSFFA_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );

// Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
// This plugin only ever accesses order data through wc_get_order()/wc_get_orders(),
// so it doesn't touch the legacy post tables directly and is HPOS-safe.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

// Autoload classes.
require_once XSFFA_PLUGIN_PATH . 'includes/class-xsffa-core.php';
require_once XSFFA_PLUGIN_PATH . 'includes/class-xsffa-orders-table.php';
require_once XSFFA_PLUGIN_PATH . 'includes/class-xsffa-settings.php';
require_once XSFFA_PLUGIN_PATH . 'includes/class-xsffa-handler.php';
require_once XSFFA_PLUGIN_PATH . 'includes/class-xsffa-asana-api.php';
require_once XSFFA_PLUGIN_PATH . 'includes/helpers.php';

/**
 * Initialize XSFFA_Core plugin.
 *
 * @return XSFFA_Core The ShopFlow plugin instance.
 */
function xsffa_core() {
	static $instance;

	// The first call to instance() initializes the plugin.
	if ( ! ( $instance instanceof XSFFA_Core ) ) {
		$instance = XSFFA_Core::instance();
	}

	return $instance;
}

// Create an instance of the ShopFlow plugin.
xsffa_core();
