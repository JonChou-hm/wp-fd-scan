<?php
/**
 * Plugin Name:       Mirror Try
 * Plugin URI:        https://mirrortry.com
 * Description:       Live virtual try-on for your store: shoppers see your clothes on themselves through their camera, then add them to the cart.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Mirror Try
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mirror-try
 * WC requires at least: 7.0
 *
 * @package MirrorTry
 */

defined( 'ABSPATH' ) || exit;

define( 'MIRRORTRY_VERSION', '0.1.0' );
define( 'MIRRORTRY_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-mirrortry-variants.php';
require_once __DIR__ . '/includes/class-mirrortry-trigger.php';
require_once __DIR__ . '/includes/class-mirrortry-settings.php';
require_once __DIR__ . '/includes/class-mirrortry-woo.php';
require_once __DIR__ . '/includes/class-mirrortry-plugin.php';

// WooCommerce's order tables (HPOS): the plugin never touches orders.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MIRRORTRY_FILE, true );
		}
	}
);

Mirrortry_Settings::register();
Mirrortry_Plugin::register();
