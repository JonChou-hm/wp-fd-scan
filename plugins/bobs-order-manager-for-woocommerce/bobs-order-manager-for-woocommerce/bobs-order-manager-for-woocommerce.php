<?php
/**
 * Plugin Name: Bobs Order Manager for WooCommerce
 * Description: WooCommerce documents, PDF invoices, picking and packing lists, delivery estimates, dispatch, order fulfilment and parcel tracking.
 * Version: 1.0.15
 * Author: Bobs Stuff
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bobs-order-manager-for-woocommerce
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * WC requires at least: 8.2
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Prevent the renamed plugin from colliding with the earlier development preview.
if ( defined( 'BOST_FILE' ) && BOST_FILE !== __FILE__ ) {
    register_activation_hook( __FILE__, static function () {
        wp_die( esc_html__( 'Please deactivate Bobs Simple Order Tracking before activating Bobs Delivery & Tracking. Shipment data will be preserved.', 'bobs-order-manager-for-woocommerce' ) );
    } );
    return;
}
define( 'BOST_VERSION', '1.0.15' );
define( 'BOST_FILE', __FILE__ );
define( 'BOST_DIR', plugin_dir_path( __FILE__ ) );

require_once BOST_DIR . 'includes/class-bobsorma-migration.php';
add_action( 'plugins_loaded', array( 'BOBSORMA_Legacy_Migration', 'migrate_options_and_tables' ), 1 );
add_action( 'admin_init', array( 'BOBSORMA_Legacy_Migration', 'migrate_meta' ), 1 );
add_action( 'admin_notices', array( 'BOBSORMA_Legacy_Migration', 'admin_notice' ) );
register_activation_hook( __FILE__, array( 'BOBSORMA_Legacy_Migration', 'migrate_options_and_tables' ) );

add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

require_once BOST_DIR . 'includes/class-bobsorma-simple-pdf.php';
require_once BOST_DIR . 'includes/class-bobsorma-documents.php';
require_once BOST_DIR . 'includes/class-bobsorma-doc-quick.php';
require_once BOST_DIR . 'includes/class-bobsorma-history.php';
require_once BOST_DIR . 'includes/class-bobsorma-fulfilment.php';
require_once BOST_DIR . 'includes/class-bobsorma-mobile.php';
require_once BOST_DIR . 'includes/class-bost-plugin.php';
require_once BOST_DIR . 'includes/class-bobsorma-estimates.php';
register_activation_hook( __FILE__, array( 'BOST_Plugin', 'activate' ) );
register_activation_hook( __FILE__, array( 'BOBSORMA_Documents', 'install' ) );
add_action( 'plugins_loaded', array( 'BOST_Plugin', 'boot' ), 20 );
add_action( 'plugins_loaded', array( 'BOBSORMA_Estimates', 'boot' ), 21 );
add_action( 'plugins_loaded', array( 'BOBSORMA_Documents', 'boot' ), 22 );

register_activation_hook( __FILE__, array( 'BOBSORMA_Mobile', 'install' ) );
add_action( 'plugins_loaded', array( 'BOBSORMA_Mobile', 'boot' ), 26 );
