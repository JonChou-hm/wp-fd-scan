<?php
/**
 * Plugin Name:       Labelpijl - EU Energy Label for WooCommerce
 * Plugin URI:        https://digivibetech.com/labelpijl/
 * Description:       Show the EU energy class arrow, the official energy label and the product information sheet from the EU product registry on WooCommerce products.
 * Version:           0.1.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            DigiVibeTech
 * Author URI:        https://digivibetech.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       labelpijl
 * Domain Path:       /languages
 *
 * @package Labelpijl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LABELPIJL_VERSION', '0.1.2' );
define( 'LABELPIJL_FILE', __FILE__ );
define( 'LABELPIJL_DIR', plugin_dir_path( __FILE__ ) );

require_once LABELPIJL_DIR . 'includes/class-labelpijl-eprel.php';
require_once LABELPIJL_DIR . 'includes/class-labelpijl-plugin.php';
require_once LABELPIJL_DIR . 'includes/class-labelpijl-admin.php';

add_action( 'plugins_loaded', array( 'Labelpijl_Plugin', 'instance' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LABELPIJL_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', LABELPIJL_FILE, true );
		}
	}
);
