<?php
/**
 * DealPulse Lite - Sales Countdown Timer & Discount for WooCommerce.
 *
 * @link              https://wpextender.dev/
 * @since             1.0.0
 * @package           WPEXT_Dealpulse
 *
 * @wordpress-plugin
 * Plugin Name:       DealPulse Lite - Sales Countdown Timer & Discount for WooCommerce
 * Plugin URI:        https://wpextender.dev/product/dealpulse-pro/
 * Description:       Run rule-based WooCommerce promo deals with countdown urgency and dynamic discounts.
 * Version:           1.0.1
 * Author:            wpextender
 * Author URI:        https://wpextender.dev/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dealpulse
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:  11.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Bail out if another copy of DealPulse (e.g. a renamed folder) is already loaded.
if ( defined( 'WPEXT_DEALPULSE_VERSION' ) ) {
	return;
}

define( 'WPEXT_DEALPULSE_FILE', __FILE__ );
define( 'WPEXT_DEALPULSE_BASENAME', plugin_basename( __FILE__ ) );
define( 'WPEXT_DEALPULSE_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPEXT_DEALPULSE_URL', plugin_dir_url( __FILE__ ) );
define( 'WPEXT_DEALPULSE_VERSION', '1.0.1' );
define( 'WPEXT_DEALPULSE_PLUGIN_NAME', 'wpext-dealpulse' );
define( 'WPEXT_DEALPULSE_OPTION_NAME', 'wpext_dealpulse_settings' );

/**
 * Plugin activation.
 */
function wpext_dealpulse_activate() {
	require_once WPEXT_DEALPULSE_PATH . 'includes/class-activator.php';
	WPEXT_DEALPULSE_Activator::activate();
}

/**
 * Plugin deactivation.
 */
function wpext_dealpulse_deactivate() {
	require_once WPEXT_DEALPULSE_PATH . 'includes/class-deactivator.php';
	WPEXT_DEALPULSE_Deactivator::deactivate();
}

/**
 * Declare compatibility with WooCommerce features (HPOS and cart/checkout blocks).
 *
 * Must be hooked at file load: `before_woocommerce_init` fires before `init`.
 */
function wpext_dealpulse_declare_wc_compatibility() {
	if ( class_exists( 'Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'wpext_dealpulse_declare_wc_compatibility' );

register_activation_hook( __FILE__, 'wpext_dealpulse_activate' );
register_deactivation_hook( __FILE__, 'wpext_dealpulse_deactivate' );

require WPEXT_DEALPULSE_PATH . 'includes/main.php';

/**
 * Boot plugin.
 */
function wpext_dealpulse_run() {
	$plugin = new WPEXT_Dealpulse();
	$plugin->run();
}
wpext_dealpulse_run();
