<?php
/**
 * Plugin Name:       Uruamerica Order Consolidator for WooCommerce
 * Plugin URI:        https://uruamerica.com/plugins/wc-consolidado-pedidos
 * Description:       Consolidate WooCommerce orders into a single picking list by date range. See exactly how many units of each product you need to prepare — in seconds. Free version consolidates Completed orders. Upgrade to Pro for time filters, status selection, CSV and PDF export.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            UruAmerica
 * Author URI:        https://plugins.uruamerica.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       uruamerica-order-consolidator
 * Domain Path:       /languages
 * WC requires at least: 5.0
 * WC tested up to:   9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'UAOC_VERSION',     '1.0.0' );
define( 'UAOC_PLUGIN_FILE', __FILE__ );
define( 'UAOC_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'UAOC_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'UAOC_IS_PRO',      false );

// Declare HPOS compatibility
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
} );

// Admin notice if WooCommerce is not active
add_action( 'admin_notices', 'uaoc_notice_woocommerce_required' );
function uaoc_notice_woocommerce_required() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'Uruamerica Order Consolidator requires WooCommerce to be installed and active.', 'uruamerica-order-consolidator' );
        echo '</p></div>';
    }
}

// Load plugin classes
add_action( 'plugins_loaded', function() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return;
    }
    require_once UAOC_PLUGIN_DIR . 'includes/class-uaoc-admin.php';
    require_once UAOC_PLUGIN_DIR . 'includes/class-uaoc-query.php';
    require_once UAOC_PLUGIN_DIR . 'includes/class-uaoc-export.php';
    UAOC_Admin::init();
} );
