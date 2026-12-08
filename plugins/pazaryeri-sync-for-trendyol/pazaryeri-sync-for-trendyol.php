<?php
/**
 * Plugin Name:       Pazaryeri Sync for Trendyol
 * Description:       Keep your Trendyol stock in sync with WooCommerce, matched by barcode.
 * Version:           0.2.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Ahmed Esa
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pazaryeri-sync-for-trendyol
 * WC requires at least: 8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'TYSYNC_VERSION', '0.2.2' );
define( 'TYSYNC_FILE', __FILE__ );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WooTrendyolSync\\';
		if ( strpos( $class_name, $prefix ) !== 0 ) {
			return;
		}
		$file = __DIR__ . '/includes/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'WooTrendyolSync\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WooTrendyolSync\\Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'WooTrendyolSync\\Plugin', 'boot' ) );
