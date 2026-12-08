<?php
/**
 * Plugin Name: Hupiko
 * Plugin URI: https://hupiko.com
 * Description: Hupiko WooCommerce enhancements - order, checkout, catalog, coupon tools and Turkey e-commerce compliance documents (Preliminary Information Form, Distance Sales Agreement).
 * Version: 1.0.1
 * Author: Hupiko
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hupiko
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * WC tested up to: 10.9
 */

defined( 'ABSPATH' ) || exit;

define( 'HUPIKO_VERSION', '1.0.1' );
define( 'HUPIKO_FILE', __FILE__ );
define( 'HUPIKO_DIR', plugin_dir_path( __FILE__ ) );
define( 'HUPIKO_URL', plugin_dir_url( __FILE__ ) );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
	}
} );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p><strong>Hupiko:</strong> ' . esc_html__( 'WooCommerce is required for this plugin to work.', 'hupiko' ) . '</p></div>';
		} );
		return;
	}
	require_once HUPIKO_DIR . 'includes/class-hupiko.php';
	Hupiko::instance();
} );

register_deactivation_hook( __FILE__, function () {
	require_once HUPIKO_DIR . 'includes/scheduled-hooks.php';
	hupiko_clear_scheduled_hooks();

	require_once HUPIKO_DIR . 'includes/modules/change_log.php';
	Hupiko_Change_Log::teardown();
} );
