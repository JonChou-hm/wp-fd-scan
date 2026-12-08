<?php
/**
 * Plugin Name:          Checkout.shop Curator Sales for WooCommerce
 * Description:          Connects your WooCommerce store to Check Out (checkout.shop): sales from curators' links and coupons reach the Check Out dashboard.
 * Version:              1.1.4
 * Requires at least:    5.8
 * Requires PHP:         7.2
 * Requires Plugins:     woocommerce
 * Author:               Check Out
 * Author URI:           https://checkout.shop
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          checkout-shop
 * WC requires at least: 6.0
 * WC tested up to:      11.3
 */

defined( 'ABSPATH' ) || exit;

define( 'CHECKOUT_SHOP_VERSION', '1.1.4' );
define( 'CHECKOUT_SHOP_FILE', __FILE__ );
define( 'CHECKOUT_SHOP_MIN_WOOCOMMERCE', '6.0' );

require_once __DIR__ . '/includes/class-connection.php';
require_once __DIR__ . '/includes/class-admin-page.php';
require_once __DIR__ . '/includes/class-click.php';
require_once __DIR__ . '/includes/class-coupon-link.php';
require_once __DIR__ . '/includes/class-cache-compat.php';
require_once __DIR__ . '/includes/class-rest.php';

if ( ! defined( 'CHECKOUT_SHOP_API_URL' ) ) {
	define( 'CHECKOUT_SHOP_API_URL', Checkout_Shop_Connection::PRODUCTION_API_URL );
}

if ( ! defined( 'CHECKOUT_SHOP_DASHBOARD_URL' ) ) {
	define( 'CHECKOUT_SHOP_DASHBOARD_URL', Checkout_Shop_Connection::PRODUCTION_DASHBOARD_URL );
}

register_activation_hook( CHECKOUT_SHOP_FILE, array( 'Checkout_Shop_Admin_Page', 'activate' ) );

add_action( 'before_woocommerce_init', 'checkout_shop_declare_compatibility' );
add_action( 'plugins_loaded', 'checkout_shop_boot' );

function checkout_shop_declare_compatibility() {
	$features = '\Automattic\WooCommerce\Utilities\FeaturesUtil';

	if ( ! class_exists( $features ) ) {
		return;
	}

	call_user_func( array( $features, 'declare_compatibility' ), 'custom_order_tables', CHECKOUT_SHOP_FILE, true );
	call_user_func( array( $features, 'declare_compatibility' ), 'cart_checkout_blocks', CHECKOUT_SHOP_FILE, true );
}

function checkout_shop_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		Checkout_Shop_Admin_Page::register_without_woocommerce();
		return;
	}

	Checkout_Shop_Connection::register();
	Checkout_Shop_Admin_Page::register();
	Checkout_Shop_Click::register();
	Checkout_Shop_Coupon_Link::register();
	Checkout_Shop_Cache_Compat::register();
	Checkout_Shop_Rest::register();
}
