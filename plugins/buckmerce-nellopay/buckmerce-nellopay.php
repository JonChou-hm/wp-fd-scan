<?php
/**
 * Plugin Name: Buckmerce – Bank Payments via Nello Pay for WooCommerce
 * Description: Secure Pay by Bank payments for WooCommerce using Nello Pay.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Anton Lokotkov
 * Author URI: https://lokotkov.dev/
 * Plugin URI: https://github.com/Buckmerce/NelloPay
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: buckmerce-nellopay
 * Domain Path: /languages
 * WC requires at least: 8.7
 * WC tested up to: 11.2
 *
 * @package Buckmerce\NelloPay
 */

defined( 'ABSPATH' ) || exit;

define( 'BUCKMERCE_NELLOPAY_VERSION', '1.0.0' );
define( 'BUCKMERCE_NELLOPAY_FILE', __FILE__ );
define( 'BUCKMERCE_NELLOPAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'BUCKMERCE_NELLOPAY_URL', plugin_dir_url( __FILE__ ) );

// The plugin has no bundled third-party library: every class it runs lives in src/.
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'Buckmerce\\NelloPay\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = BUCKMERCE_NELLOPAY_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BUCKMERCE_NELLOPAY_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BUCKMERCE_NELLOPAY_FILE, true );
		}
	}
);

// Bundled translations (languages/). WordPress 6.8+ registers this directory from the plugin
// headers while it loads plugins; WordPress 6.6 and 6.7 do not, so it is registered here, at the
// same moment. Registering it later (on `init`) leaves the whole plugin untranslated for the
// request whenever another plugin lists the payment gateways first. Nothing is loaded here:
// WordPress reads the files on first use, and a WordPress.org language pack keeps priority.
if ( isset( $GLOBALS['wp_textdomain_registry'] ) && $GLOBALS['wp_textdomain_registry'] instanceof WP_Textdomain_Registry ) {
	$GLOBALS['wp_textdomain_registry']->set_custom_path( 'buckmerce-nellopay', BUCKMERCE_NELLOPAY_DIR . 'languages' );
}

register_activation_hook( __FILE__, array( '\\Buckmerce\\NelloPay\\Persistence\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\Buckmerce\\NelloPay\\Background\\Scheduler', 'unschedule_all' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		\Buckmerce\NelloPay\Bootstrap::boot();
	},
	20
);
