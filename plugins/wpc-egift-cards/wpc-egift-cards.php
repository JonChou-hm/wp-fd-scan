<?php
/*
Plugin Name: WPC eGift Cards for WooCommerce
Plugin URI: https://wpclever.net/
Description: Sell, manage, and redeem digital gift cards with beautiful templates, analytics, and a powerful balance engine.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: wpc-egift-cards
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 1.2.0
Requires at least: 5.9
WC requires at least: 3.0
WC tested up to: 11.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WPCGC_VERSION' ) && define( 'WPCGC_VERSION', '1.2.0' );
! defined( 'WPCGC_FILE' ) && define( 'WPCGC_FILE', __FILE__ );
! defined( 'WPCGC_URI' ) && define( 'WPCGC_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WPCGC_DIR' ) && define( 'WPCGC_DIR', plugin_dir_path( __FILE__ ) );

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
        'file'    => __FILE__,
        'version' => WPCGC_VERSION,
        'prefix'  => 'wpcgc',
] );

// Load install class early — needed for activation hook and cron_schedules filter
require_once WPCGC_DIR . 'includes/class-wpcgc-install.php';

if ( ! function_exists( 'wpcgc_init' ) ) {
	add_action( 'plugins_loaded', 'wpcgc_init', 11 );

	function wpcgc_init() {
		if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '3.0', '>=' ) ) {
			add_action( 'admin_notices', 'wpcgc_notice_wc' );

			return null;
		}

		// Auto-upgrade DB schema if version changed (no reactivation needed)
		Wpcgc_Install::maybe_upgrade();

		// Load includes
		require_once WPCGC_DIR . 'includes/class-wpcgc-card-manager.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-balance-engine.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-delivery-engine.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-analytics.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-product-type.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-cart-handler.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-order-handler.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-account.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-admin.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-compatibility.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc.php';

		return Wpcgc::instance();
	}
}

if ( ! function_exists( 'wpcgc_notice_wc' ) ) {
	function wpcgc_notice_wc() {
		?>
        <div class="error">
            <p><strong>WPC eGift Cards</strong> requires WooCommerce version 3.0 or greater.</p>
        </div>
		<?php
	}
}

// Activation hook — create tables
register_activation_hook( __FILE__, [ 'Wpcgc_Install', 'activate' ] );
