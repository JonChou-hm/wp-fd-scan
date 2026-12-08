<?php
/*
Plugin Name: WPC Grouped Product for WooCommerce
Plugin URI: https://wpclever.net/
Description: WPC Grouped Product helps you make up standalone products that are presented as a group.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: wpc-grouped-product
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 5.3.6
Requires at least: 5.9
WC requires at least: 3.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WOOSG_VERSION' ) && define( 'WOOSG_VERSION', '5.3.6' );
! defined( 'WOOSG_LITE' ) && define( 'WOOSG_LITE', __FILE__ );
! defined( 'WOOSG_FILE' ) && define( 'WOOSG_FILE', __FILE__ );
! defined( 'WOOSG_URI' ) && define( 'WOOSG_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WOOSG_DIR' ) && define( 'WOOSG_DIR', plugin_dir_path( __FILE__ ) );
! defined( 'WOOSG_SUPPORT' ) && define( 'WOOSG_SUPPORT', 'https://wpclever.net/support/?utm_source=support&utm_medium=woosg&utm_campaign=wporg' );
! defined( 'WOOSG_REVIEWS' ) && define( 'WOOSG_REVIEWS', 'https://wordpress.org/support/plugin/wpc-grouped-product/reviews/' );
! defined( 'WOOSG_CHANGELOG' ) && define( 'WOOSG_CHANGELOG', 'https://wordpress.org/plugins/wpc-grouped-product/#developers' );
! defined( 'WOOSG_DISCUSSION' ) && define( 'WOOSG_DISCUSSION', 'https://wordpress.org/support/plugin/wpc-grouped-product' );

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
	'file'    => __FILE__,
	'version' => WOOSG_VERSION,
	'prefix'  => 'woosg',
] );

if ( ! function_exists( 'woosg_init' ) ) {
    add_action( 'plugins_loaded', 'woosg_init', 11 );

    function woosg_init() {
        if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '3.0', '>=' ) ) {
            add_action( 'admin_notices', 'woosg_notice_wc' );

            return null;
        }

        require_once 'includes/class-helper.php';
        require_once 'includes/class-product.php';
        require_once 'includes/class-woosg.php';
    }
}

if ( ! function_exists( 'woosg_notice_wc' ) ) {
    function woosg_notice_wc() {
        ?>
        <div class="error">
            <p><strong>WPC Grouped Product</strong> requires WooCommerce version 3.0 or greater.</p>
        </div>
        <?php
    }
}
