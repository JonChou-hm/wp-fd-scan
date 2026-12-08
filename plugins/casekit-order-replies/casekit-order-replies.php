<?php
/**
 * Plugin Name: CaseKit Order Replies
 * Description: Draft clear, personal WooCommerce support replies with CaseKit, plus an unrestricted local reply tool.
 * Version: 0.4.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * WC tested up to: 11.1
 * Author: CaseKit
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: casekit-order-replies
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The pre-release plugin uses these same class and constant names. Let it
// continue running until the merchant deactivates it, avoiding a PHP fatal.
$casekit_legacy_plugin = 'casekit-ai-order-replies/casekit-ai-order-replies.php';
$casekit_network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
$casekit_legacy_active = in_array( $casekit_legacy_plugin, (array) get_option( 'active_plugins', array() ), true ) || isset( $casekit_network_plugins[ $casekit_legacy_plugin ] );
if ( $casekit_legacy_active || defined( 'CASEKIT_REPLIES_FILE' ) || class_exists( 'CaseKit_Order_Replies', false ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Deactivate the older CaseKit AI Order Replies plugin to use CaseKit Order Replies.', 'casekit-order-replies' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'CASEKIT_REPLIES_VERSION', '0.4.0' );
define( 'CASEKIT_REPLIES_FILE', __FILE__ );
define( 'CASEKIT_REPLIES_DIR', plugin_dir_path( __FILE__ ) );
define( 'CASEKIT_REPLIES_URL', plugin_dir_url( __FILE__ ) );

// WooCommerce requires an explicit declaration for stores using HPOS.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CASEKIT_REPLIES_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_order' ) ) {
			add_action(
			'admin_notices',
			static function () {
				$screen = get_current_screen();
				if ( $screen && 'plugins' === $screen->id && current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'CaseKit Order Replies for WooCommerce needs WooCommerce to be active.', 'casekit-order-replies' ) . '</p></div>';
				}
			}
			);
			return;
		}

		require_once CASEKIT_REPLIES_DIR . 'includes/class-casekit-draft-engine.php';
		require_once CASEKIT_REPLIES_DIR . 'includes/class-casekit-managed.php';
		require_once CASEKIT_REPLIES_DIR . 'includes/class-casekit-order-replies.php';
		CaseKit_Managed::init();
		CaseKit_Order_Replies::init();
	},
	20
);
