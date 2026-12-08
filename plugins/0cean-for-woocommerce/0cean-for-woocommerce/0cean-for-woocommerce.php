<?php
/**
 * Plugin Name:       0cean for WooCommerce
 * Description:       Puts your store in 0cean, the open network where AI agents ask stores directly. Your store pays nothing and needs no account: your own domain is the key.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 9.1
 * WC tested up to:   11.3
 * Author:            7BE Inc.
 * Author URI:        https://get0cean.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       0cean-for-woocommerce
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'OPNET_VERSION', '0.1.0' );
define( 'OPNET_FILE', __FILE__ );
define( 'OPNET_DIR', plugin_dir_path( __FILE__ ) );

// The network's working name. The join file's address and the REST namespace follow it.
define( 'OPNET_JOIN_PATH', '/.well-known/open-network.json' );
define( 'OPNET_REST', 'open-network/v1' );

// Where "Save and tell the network" names the store, unless the owner gives another address in the settings.
define( 'OPNET_NETWORK', 'https://get0cean.com' );

require_once OPNET_DIR . 'includes/class-opnet-settings.php';
require_once OPNET_DIR . 'includes/class-opnet-sign.php';
require_once OPNET_DIR . 'includes/class-opnet-limit.php';
require_once OPNET_DIR . 'includes/class-opnet-join-file.php';
require_once OPNET_DIR . 'includes/class-opnet-offers.php';
require_once OPNET_DIR . 'includes/class-opnet-receipts.php';
require_once OPNET_DIR . 'includes/class-opnet-admin.php';

// Orders are read and written through WooCommerce's own order objects, so both order storages work.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', OPNET_FILE, true );
		}
	}
);

// The join file is answered before WordPress looks for a page.
add_action( 'init', array( 'Opnet_Join_File', 'maybe_serve' ), 1 );

add_action(
	'rest_api_init',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		Opnet_Offers::routes();
		Opnet_Receipts::routes();
	}
);

if ( is_admin() ) {
	Opnet_Admin::hooks();
}
