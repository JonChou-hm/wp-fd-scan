<?php
/**
 * Plugin Name: Order Export Integrity Monitor Lite for WooCommerce
 * Description: Read-only check that compares the order IDs in an uploaded CSV export against the WooCommerce orders in a date range and lists missing, unexpected and duplicated IDs with their CSV row numbers. No order changes, no stored data, no external requests.
 * Version: 0.1.1
 * Requires at least: 7.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 11.2
 * WC tested up to: 11.3
 * Author: WormOps
 * Author URI: https://wormops.app
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: order-export-integrity-monitor-lite
 */
defined( 'ABSPATH' ) || exit;

define( 'OEIML_VERSION', '0.1.1' );
define( 'OEIML_DIR', plugin_dir_path( __FILE__ ) );

require_once OEIML_DIR . 'includes/class-oeiml-csv.php';
require_once OEIML_DIR . 'includes/class-oeiml-compare.php';

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Order Export Integrity Monitor Lite requires WooCommerce to be active.', 'order-export-integrity-monitor-lite' ) . '</p></div>';
		} );
		return;
	}
	require_once OEIML_DIR . 'includes/class-oeiml-orders.php';
	require_once OEIML_DIR . 'includes/class-oeiml-admin.php';
	OEIML_Admin::init();
} );
