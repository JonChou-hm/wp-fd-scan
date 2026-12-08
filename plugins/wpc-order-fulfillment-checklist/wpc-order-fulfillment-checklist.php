<?php
/*
Plugin Name: WPC Order Fulfillment Checklist for WooCommerce
Plugin URI: https://wpclever.net/
Description: Adds a fulfillment checklist to each order, helping shop managers track every processing step without missing anything.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: wpc-order-fulfillment-checklist
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 1.0.3
Requires at least: 5.9
WC requires at least: 3.0
WC tested up to: 11.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WPCFC_VERSION' ) && define( 'WPCFC_VERSION', '1.0.3' );
! defined( 'WPCFC_FILE' ) && define( 'WPCFC_FILE', __FILE__ );
! defined( 'WPCFC_URI' ) && define( 'WPCFC_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WPCFC_DIR' ) && define( 'WPCFC_DIR', plugin_dir_path( __FILE__ ) );
! defined( 'WPCFC_REVIEWS' ) && define( 'WPCFC_REVIEWS', 'https://wordpress.org/support/plugin/wpc-order-fulfillment-checklist/reviews/' );
! defined( 'WPCFC_CHANGELOG' ) && define( 'WPCFC_CHANGELOG', 'https://wordpress.org/plugins/wpc-order-fulfillment-checklist/#developers' );
! defined( 'WPCFC_DISCUSSION' ) && define( 'WPCFC_DISCUSSION', 'https://wordpress.org/support/plugin/wpc-order-fulfillment-checklist' );

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
        'file'    => __FILE__,
        'version' => WPCFC_VERSION,
        'prefix'  => 'wpcfc',
] );

if ( ! function_exists( 'wpcfc_init' ) ) {
	add_action( 'plugins_loaded', 'wpcfc_init', 11 );

	function wpcfc_init() {
		if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '3.0', '>=' ) ) {
			add_action( 'admin_notices', 'wpcfc_notice_wc' );

			return null;
		}

		// Load classes
		require_once 'includes/class-wpcfc.php';
		require_once 'includes/class-options.php';
		require_once 'includes/class-checklist.php';
	}
}

if ( ! function_exists( 'wpcfc_notice_wc' ) ) {
	function wpcfc_notice_wc() {
		?>
        <div class="error">
            <p><strong>WPC Order Fulfillment Checklist</strong> requires WooCommerce version 3.0 or greater.</p>
        </div>
		<?php
	}
}
