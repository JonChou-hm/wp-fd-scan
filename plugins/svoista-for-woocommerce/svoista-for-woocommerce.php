<?php
/**
 * Plugin Name:          Svoista for WooCommerce
 * Plugin URI:           https://svoista.com/en/brands
 * Description:          Counts the orders shoppers from Svoista place in your store. Sends no customer data.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Svoista
 * Author URI:           https://svoista.com/en
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          svoista-for-woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.2
 *
 * @package Svoista_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'SVOISTA_WC_VERSION', '1.0.0' );
define( 'SVOISTA_WC_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-svoista-wc.php';

Svoista_WC::init();

register_activation_hook( __FILE__, array( 'Svoista_WC', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Svoista_WC', 'deactivate' ) );

// Works with WooCommerce's order tables (HPOS) and with the block checkout.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SVOISTA_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SVOISTA_WC_FILE, true );
		}
	}
);
