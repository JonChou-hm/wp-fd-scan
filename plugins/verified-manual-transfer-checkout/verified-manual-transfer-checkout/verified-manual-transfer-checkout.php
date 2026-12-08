<?php
/**
 * Plugin Name: VERIFIED Manual Transfer Checkout for WooCommerce
 * Description: Accept PayPal, Venmo, Zelle and Cash App payments (USD) and Interac e-Transfer (CAD) in WooCommerce as manual payment methods. Customers pay from their own app using a unique order memo; you confirm receipt from the order screen.
 * Version: 1.5.0
 * Requires Plugins: woocommerce
 * Requires at least: 6.4
 * WC requires at least: 8.0
 * WC tested up to: 10.9.4
 * Requires PHP: 7.4
 * Author: VERIFIED Credit Card Processing
 * Author URI: https://VerifiedCreditCardProcessing.com
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: verified-manual-transfer-checkout
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

// The previous directory names install as separate plugins. Let the older
// active copy own checkout until the merchant deactivates it.
$vvzc_legacy_plugins = array(
	'verified-venmo-zelle-cashapp-checkout/verified-venmo-zelle-cashapp-checkout.php',
	'verified-paypal-venmo-zelle-cashapp-checkout/verified-paypal-venmo-zelle-cashapp-checkout.php',
);
$vvzc_active_plugins = (array) get_option( 'active_plugins', array() );
if ( is_multisite() ) {
	$vvzc_active_plugins = array_merge( $vvzc_active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
}
$vvzc_legacy_active = array_filter(
	array_diff( array_intersect( $vvzc_legacy_plugins, $vvzc_active_plugins ), array( plugin_basename( __FILE__ ) ) ),
	static function ( $plugin ) {
		return is_file( WP_PLUGIN_DIR . '/' . $plugin );
	}
);
if ( defined( 'VVZC_PLUGIN_FILE' ) || $vvzc_legacy_active ) {
	$vvzc_upgrade_notice = static function () {
		$screen = get_current_screen();
		if ( $screen && 'plugins' === $screen->base && current_user_can( 'activate_plugins' ) ) {
			wp_admin_notice(
				esc_html__( 'An earlier standalone VERIFIED checkout plugin is active. Deactivate it here, or ask your network administrator to do so, to start using VERIFIED Manual Transfer Checkout. Your payment settings and orders are stored in WooCommerce.', 'verified-manual-transfer-checkout' ),
				array( 'type' => 'warning' )
			);
		}
	};
	add_action( 'admin_notices', $vvzc_upgrade_notice );
	add_action( 'network_admin_notices', $vvzc_upgrade_notice );
	return;
}

define( 'VVZC_PLUGIN_FILE', __FILE__ );
define( 'VVZC_PLUGIN_VERSION', '1.5.0' );

// Bundled Canadian French. A language pack from translate.wordpress.org, when one
// is installed for the site's locale, takes precedence; otherwise every French
// locale (fr_CA, fr_FR, fr_BE...) uses the bundled fr_CA translation.
add_action(
	'init',
	static function () {
		$locale = determine_locale();
		if ( 0 !== strpos( $locale, 'fr' ) ) {
			return;
		}
		if ( is_readable( WP_LANG_DIR . '/plugins/verified-manual-transfer-checkout-' . $locale . '.mo' ) ) {
			return;
		}
		load_textdomain( 'verified-manual-transfer-checkout', __DIR__ . '/languages/verified-manual-transfer-checkout-fr_CA.mo', $locale );
	},
	1
);

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', VVZC_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', VVZC_PLUGIN_FILE, true );
	}
} );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			$screen = get_current_screen();
			if ( $screen && 'plugins' === $screen->base && current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'VERIFIED Manual Transfer Checkout requires WooCommerce. Activate WooCommerce to use these payment methods.', 'verified-manual-transfer-checkout' ) . '</p></div>';
			}
		} );
		return;
	}

	if ( is_admin() ) {
		require_once __DIR__ . '/includes/class-vvzc-admin-notices.php';
		VVZC_Admin_Notices::bootstrap();
	}

	// Give older bundled builds ownership when they registered the manual module before plugins_loaded.
	if ( class_exists( 'VCCP_Manual_Payments', false ) ) {
		return;
	}

	require_once __DIR__ . '/includes/manual-payments/class-vccp-manual-payments.php';
	VVZC_Manual_Payments::bootstrap();

	add_filter( 'plugin_action_links_' . plugin_basename( VVZC_PLUGIN_FILE ), function ( $links ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $links;
		}
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Payment settings', 'verified-manual-transfer-checkout' ) . '</a>' );
		if ( class_exists( 'VVZC_Admin_Notices', false ) ) {
			$links[] = VVZC_Admin_Notices::addon_link();
		}
		return $links;
	} );
}, 1 );

register_deactivation_hook( VVZC_PLUGIN_FILE, function () {
	if ( class_exists( 'VCCP_Manual_Payments', false ) || ( defined( 'VCCP_MANUAL_HANDOFF_VERSION' ) && VCCP_MANUAL_HANDOFF_VERSION >= 1 ) ) {
		// Keep reconciliation available in Crypto Checkout even when all
		// methods are disabled. WordPress handles the user's deactivation.
		update_option( 'vccp_manual_payments_in_use', 'yes', true );
	} else {
		wp_clear_scheduled_hook( 'vccp_manual_hourly_sweep' );
		delete_transient( 'vccp_manual_reported_count' );
	}
} );
