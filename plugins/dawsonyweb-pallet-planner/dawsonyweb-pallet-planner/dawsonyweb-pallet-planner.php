<?php
/**
 * Plugin Name: DawsonyWeb Pallet Planner and 3D Load Calculator
 * Description: Plan upright carton loads with 3D pallet views, layer diagrams, saved plans and optional WooCommerce product measurements.
 * Version: 1.0.2
 * Author: DawsonyWeb
 * Author URI: https://dawsony.com
 * Plugin URI: https://dawsony.com/plugins/
 * Requires at least: 6.8
 * Requires PHP: 8.1
 * Text Domain: dawsonyweb-pallet-planner
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package DawsonyWebPalletPlanner
 */
defined( 'ABSPATH' ) || exit;
define( 'DWPP_VERSION', '1.0.2' );
define( 'DWPP_FILE', __FILE__ );
define( 'DWPP_DIR', __DIR__ . '/' );
define( 'DWPP_URL', plugin_dir_url( __FILE__ ) );
spl_autoload_register(
	static function ( $name ) {
		$prefix = 'DWPP\\';
		if ( str_starts_with( $name, $prefix ) ) {
			$class = substr( $name, strlen( $prefix ) );
			if ( preg_match( '/^[A-Za-z]+$/D', $class ) && is_file( DWPP_DIR . 'includes/' . $class . '.php' ) ) {
				require_once DWPP_DIR . 'includes/' . $class . '.php';
			}
		}
	}
);
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DWPP_FILE, true );
		}
	}
);
add_action( 'plugins_loaded', array( \DWPP\Plugin::class, 'boot' ), 20 );
