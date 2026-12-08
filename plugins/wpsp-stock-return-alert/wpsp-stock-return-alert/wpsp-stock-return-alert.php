<?php
/**
 * Plugin Name:       WPSP Stock Return Alert
 * Plugin URI:        https://wpsmallplugins.com/wpsp-stock-return-alert
 * Description:       Lets visitors ask to be emailed the moment an out-of-stock WooCommerce product is back in stock.
 * Version:           1.4.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.8
 * WC tested up to:   11.2
 * Author:            WP Small Plugins
 * Author URI:        https://wpsmallplugins.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpsp-stock-return-alert
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPSP_STOCK_RETURN_ALERT_FILE', __FILE__ );
define( 'WPSP_STOCK_RETURN_ALERT_VERSION', '1.4.2' );

require_once plugin_dir_path( __FILE__ ) . 'includes/class-config.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-validator.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-activator.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-abuse-guard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-subscription.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-privacy.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-frontend.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-settings.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( \WPSPStockReturnAlert\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \WPSPStockReturnAlert\Activator::class, 'deactivate' ) );

/**
 * Boots the plugin.
 *
 * @since  1.0.0
 * @return void
 */
function wpsp_stock_return_alert_init(): void {
	\WPSPStockReturnAlert\Plugin::get_instance();
}
add_action( 'plugins_loaded', 'wpsp_stock_return_alert_init' );
