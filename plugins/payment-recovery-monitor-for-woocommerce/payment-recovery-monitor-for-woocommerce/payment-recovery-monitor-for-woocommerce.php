<?php
/**
 * Plugin Name: Payment Recovery & Monitor for WooCommerce
 * Description: Monitor payment-related WooCommerce orders, investigate incident history, and guide safe manual recovery.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Roopesh Bahree
 * Text Domain: payment-recovery-monitor-for-woocommerce
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Payment_Recovery_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'PRMW_VERSION', '1.0.5' );
define( 'PRMW_FILE', __FILE__ );
define( 'PRMW_PATH', plugin_dir_path( __FILE__ ) );
define( 'PRMW_URL', plugin_dir_url( __FILE__ ) );

/** Declare compatibility with WooCommerce HPOS. */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PRMW_FILE, true );
		}
	}
);

require_once PRMW_PATH . 'includes/class-prmw-notifications.php';
require_once PRMW_PATH . 'includes/class-prmw-storage.php';
require_once PRMW_PATH . 'includes/class-prmw-monitor.php';
require_once PRMW_PATH . 'includes/class-prmw-admin.php';

register_activation_hook( __FILE__, array( 'PRMW_Storage', 'install' ) );
register_deactivation_hook( __FILE__, array( 'PRMW_Monitor', 'unschedule_daily_scan' ) );

/**
 * Bootstrap after WordPress reaches init. WooCommerce-dependent checks are
 * deliberately deferred so WooCommerce's text domain cannot be triggered
 * during the plugins_loaded phase (WordPress 6.7+ early-translation notice).
 */
add_action(
	'init',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-warning"><p>' . esc_html__( 'Payment Recovery & Monitor for WooCommerce requires WooCommerce to be installed and active.', 'payment-recovery-monitor-for-woocommerce' ) . '</p></div>';
					}
				}
			);
			return;
		}

		PRMW_Monitor::init();
		if ( is_admin() ) {
			PRMW_Admin::init();
		}
	},
	20
);
