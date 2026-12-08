<?php
/**
 * Plugin Name: ParcelCue Tracking for WooCommerce
 * Description: Add shipment tracking to WooCommerce orders, automatically complete eligible orders, and sync tracking details to PayPal when possible.
 * Version: 1.1.12
 * Author: StoreOpsWP
 * Author URI: https://storeopswp.com/
 * Text Domain: parcelcue-tracking-for-woocommerce
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'PARCELCUE_PTS_VERSION' ) ) {
    define( 'PARCELCUE_PTS_VERSION', '1.1.12' );
}

define( 'PARCELCUE_PTS_FILE', __FILE__ );
define( 'PARCELCUE_PTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'PARCELCUE_PTS_URL', plugin_dir_url( __FILE__ ) );

add_action( 'before_woocommerce_init', function() {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

require_once PARCELCUE_PTS_DIR . 'includes/class-parcelcue-pts.php';

add_action( 'plugins_loaded', function() {
    ParcelCue_PTS::instance();
} );
