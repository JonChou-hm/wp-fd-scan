<?php
/**
 * Plugin Name:       Lynx Catalog
 * Plugin URI:        https://lynx-market.cloud
 * Description:       Exports your WooCommerce products as static catalogs for procurement systems: CIF 3.0 (SAP Ariba), BMEcat 1.2 and BMEcat 2005, with UNSPSC and eCl@ss codes.
 * Version:           0.2.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Lynx Market
 * License:           GPL-2.0-or-later
 * Text Domain:       lynx-catalog
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.9
 * WC tested up to:   11.2
 *
 * @package LynxCatalog
 */

defined( 'ABSPATH' ) || exit;

define( 'LYNX_CATALOG_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-lynx-catalog-cif.php';
require_once __DIR__ . '/includes/class-lynx-catalog-bmecat.php';
require_once __DIR__ . '/includes/class-lynx-catalog-codes.php';
require_once __DIR__ . '/includes/class-lynx-catalog-items.php';
require_once __DIR__ . '/includes/class-lynx-catalog-export.php';
require_once __DIR__ . '/includes/class-lynx-catalog-service.php';

register_deactivation_hook( __FILE__, static fn() => wp_clear_scheduled_hook( Lynx_Catalog_Service::CRON ) );

// Reads products only, never orders: compatible with HPOS.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LYNX_CATALOG_FILE, true );
		}
	}
);

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'lynx-catalog', false, dirname( plugin_basename( LYNX_CATALOG_FILE ) ) . '/languages' );
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		Lynx_Catalog_Codes::init();
		Lynx_Catalog_Export::init();
		Lynx_Catalog_Service::init();
	}
);
