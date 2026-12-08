<?php
/**
 * Plugin Name:       Kairopop: AI Popups & Offers
 * Description:       Companion scans your WooCommerce store and suggests popup campaigns that fit it.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.5
 * Author:            Wheelluck
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kairopop
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

define( 'KAIROPOP_VERSION', '1.0.0' );
define( 'KAIROPOP_FILE', __FILE__ );

/*
 * Which Kairopop API the site talks to, first match wins:
 * a KAIROPOP_API_URL constant (wp-config.php, local stacks: see compose.yaml),
 * a KAIROPOP_API_URL environment variable, the api-url.php the test build ships
 * (bin/package test), then the live API.
 */
if ( ! defined( 'KAIROPOP_API_URL' ) ) {
	$kairopop_api_url = getenv( 'KAIROPOP_API_URL' );
	if ( ! $kairopop_api_url && is_readable( __DIR__ . '/api-url.php' ) ) {
		$kairopop_api_url = require __DIR__ . '/api-url.php';
	}
	define( 'KAIROPOP_API_URL', $kairopop_api_url ? $kairopop_api_url : 'https://kairopop.wheelluck.com' );
	unset( $kairopop_api_url );
}

require_once __DIR__ . '/includes/class-kairopop-signer.php';
require_once __DIR__ . '/includes/class-kairopop-api-client.php';
require_once __DIR__ . '/includes/class-kairopop-connection.php';
require_once __DIR__ . '/includes/class-kairopop-webhooks.php';
require_once __DIR__ . '/includes/class-kairopop-orders.php';
require_once __DIR__ . '/includes/class-kairopop-storefront.php';
require_once __DIR__ . '/includes/class-kairopop-rest.php';
require_once __DIR__ . '/includes/class-kairopop-admin-page.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KAIROPOP_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KAIROPOP_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		Kairopop_Rest::init();
		Kairopop_Orders::init();
		Kairopop_Storefront::init();
		if ( is_admin() ) {
			Kairopop_Admin_Page::init();
		}
	}
);

register_activation_hook( __FILE__, array( 'Kairopop_Connection', 'site_id' ) );
register_deactivation_hook( __FILE__, array( 'Kairopop_Connection', 'disconnect' ) );
