<?php
/**
 * Plugin Name:       NPC Low Stock Notice for WooCommerce
 * Description:       Show "Only 3 left in stock" on the product page when stock runs low, with your own wording and threshold.
 * Version:           0.1.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            NPC
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       npc-low-stock-notice-for-woocommerce
 * WC requires at least: 7.0
 * WC tested up to:     11.2
 *
 * @package NPC
 */

defined( 'ABSPATH' ) || exit;

define( 'NPC_LSN_VERSION', '0.1.1' );
define( 'NPC_LSN_DIR', plugin_dir_path( __FILE__ ) );

require_once NPC_LSN_DIR . 'includes/class-npc-lsn-settings.php';
require_once NPC_LSN_DIR . 'includes/class-npc-lsn-frontend.php';

// NPC reads the product's stock through WooCommerce's own API and stores nothing on orders.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		( new NPC_LSN_Frontend() )->hooks();
		if ( is_admin() ) {
			( new NPC_LSN_Settings() )->hooks();
		}
	}
);
