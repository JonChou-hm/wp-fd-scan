<?php
/**
 * Plugin Name:       Sales Lens – Sales Reports & Comparisons for WooCommerce
 * Description:       Interactive WooCommerce sales reports: day, week, month, quarter, year or custom ranges, compared with any previous period or last year. Standard sales breakdown, customers, products, categories, coupons, locations, heatmap, trends, CSV export and an AI view.
 * Version:           2.2.0
 * Requires at least: 5.3
 * Requires PHP:      7.0
 * Requires Plugins:  woocommerce
 * Author:            RTJ
 * Author URI:        https://tools.zentechy.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sales-lens
 * WC requires at least: 4.0
 * WC tested up to:   10.3
 *
 * @package SalesLens
 */

defined( 'ABSPATH' ) || exit;

define( 'SALES_LENS_VERSION', '2.2.0' );
define( 'SALES_LENS_FILE', __FILE__ );
define( 'SALES_LENS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SALES_LENS_URL', plugin_dir_url( __FILE__ ) );

/*
 * Simple PSR-4 style autoloader for the SalesLens namespace.
 * SalesLens\Admin_Page => includes/class-admin-page.php
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'SalesLens\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$name = strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) );
		$file = SALES_LENS_DIR . 'includes/class-' . $name . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/*
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
 * All order reads go through wc_get_orders(), so both storage engines work.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SALES_LENS_FILE, true );
		}
	}
);

register_activation_hook( SALES_LENS_FILE, array( 'SalesLens\\Plugin', 'activate' ) );
register_deactivation_hook( SALES_LENS_FILE, array( 'SalesLens\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'SalesLens\\Plugin', 'instance' ), 20 );
