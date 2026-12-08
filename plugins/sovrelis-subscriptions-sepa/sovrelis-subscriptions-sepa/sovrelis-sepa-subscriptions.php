<?php
/**
 * Plugin Name:          Sovrelis Subscriptions & SEPA
 * Description:          Lightweight HPOS-compatible WooCommerce subscription engine with strict SEPA Direct Debit filtering, mixed-cart guard, and SEPA mandate compliance.
 * Version:              1.0.0
 * Requires at least:    6.4
 * Requires PHP:         8.1
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 * Author:               Sovrelis
 * Author URI:           https://sovrelis.fr
 * License:              GPL-3.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:          sovrelis-subscriptions-sepa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SOVRELIS_SEPA_VERSION', '1.0.0' );
define( 'SOVRELIS_SEPA_DB_VERSION', '1.0.0' );
define( 'SOVRELIS_SEPA_FILE', __FILE__ );
define( 'SOVRELIS_SEPA_PATH', plugin_dir_path( __FILE__ ) );
define( 'SOVRELIS_SEPA_URL', plugin_dir_url( __FILE__ ) );
define( 'SOVRELIS_SEPA_BASENAME', plugin_basename( __FILE__ ) );

require_once SOVRELIS_SEPA_PATH . 'includes/class-installer.php';

register_activation_hook( __FILE__, array( 'Sovrelis_Sepa_Installer', 'activate' ) );

/**
 * Declares official compatibility with WooCommerce High-Performance Order Storage (HPOS).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);

/**
 * Bootstraps the plugin once WooCommerce is loaded.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( 'Sovrelis Subscriptions & SEPA requires WooCommerce to be installed and active.', 'sovrelis-subscriptions-sepa' );
					echo '</p></div>';
				}
			);
			return;
		}

		require_once SOVRELIS_SEPA_PATH . 'includes/class-sovrelis-sepa-plugin.php';
		Sovrelis_Sepa_Plugin::instance();
	},
	20
);