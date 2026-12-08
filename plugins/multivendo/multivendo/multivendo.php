<?php
/**
 * Plugin Name:          MultiVendo – Multi-Vendor Marketplace for WooCommerce
 * Plugin URI:           https://woo.multivendo.com
 * Description:          Turn your WooCommerce store into a multi-vendor marketplace. Sellers manage their products and orders in the MultiVendo dashboard; you approve products and earn a commission on every sale.
 * Version:              1.0.0
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * Author:               MultiVendo
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          multivendo
 *
 * @package MultiVendo
 */

defined( 'ABSPATH' ) || exit;

define( 'MULTIVENDO_VERSION', '1.0.0' );
define( 'MULTIVENDO_FILE', __FILE__ );
define( 'MULTIVENDO_DIR', plugin_dir_path( __FILE__ ) );

// The MultiVendo API. Overridable for staging and local development, e.g.
// define( 'MULTIVENDO_API_URL', 'https://my-tunnel.trycloudflare.com' ); in wp-config.php.
if ( ! defined( 'MULTIVENDO_API_URL' ) ) {
	define( 'MULTIVENDO_API_URL', 'https://woo-api.multivendo.com' );
}

require_once MULTIVENDO_DIR . 'includes/class-multivendo-connection.php';
require_once MULTIVENDO_DIR . 'includes/class-multivendo-rest.php';
require_once MULTIVENDO_DIR . 'includes/class-multivendo-admin.php';
require_once MULTIVENDO_DIR . 'includes/class-multivendo-diagnostics.php';
require_once MULTIVENDO_DIR . 'includes/class-multivendo-storefront.php';

// MultiVendo reads orders through the WooCommerce REST API only, so it works
// with both order storages.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MULTIVENDO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MULTIVENDO_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		MultiVendo_Rest::init();

		if ( is_admin() ) {
			MultiVendo_Admin::init();
		}

		MultiVendo_Storefront::init();
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		MultiVendo_Connection::notify( 'activated' );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		MultiVendo_Connection::notify( 'deactivated' );
	}
);
