<?php
/**
 * Plugin Name:       Risaksin – Service Bundle Pricing
 * Description:       Give customers an automatic discount when they buy certain services together. Set up service groups and bundle discounts under WooCommerce → Bundle Discounts, with no coding.
 * Version:           0.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            InfinityTechCare
 * Author URI:        https://profiles.wordpress.org/infinitytechcare/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       risaksin-service-bundle-pricing
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:      11.3
 *
 * @package RisaksinServiceBundlePricing
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Plugin constants.
 */
define( 'RISAKSIN_VERSION', '0.1.1' );
define( 'RISAKSIN_PLUGIN_FILE', __FILE__ );
define( 'RISAKSIN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RISAKSIN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'RISAKSIN_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Minimal PSR-4-style autoloader for the plugin's classes.
 *
 * All classes live under includes/ and follow the naming convention:
 *   class-risaksin-<slug>.php  =>  RISAKSIN_<Slug>
 */
spl_autoload_register(
	function ( $class_name ) {
		if ( strpos( $class_name, 'RISAKSIN_' ) !== 0 ) {
			return;
		}

		$slug = strtolower( str_replace( array( 'RISAKSIN_', '_' ), array( '', '-' ), $class_name ) );
		$file = RISAKSIN_PLUGIN_DIR . 'includes/class-risaksin-' . $slug . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS)
 * and the Cart and Checkout blocks.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Bootstrap the plugin once all plugins are loaded.
 * We defer initialization until we know WooCommerce is present.
 */
add_action( 'plugins_loaded', 'risaksin_bootstrap' );

/**
 * Bootstrap: verify WooCommerce is active, then boot the plugin.
 * WordPress.org loads the translations for the plugin's slug on its own.
 */
function risaksin_bootstrap() {
	// Require WooCommerce.
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'risaksin_woocommerce_missing_notice' );
		add_action( 'network_admin_notices', 'risaksin_woocommerce_missing_notice' );
		return;
	}

	// Boot.
	RISAKSIN_Plugin::instance()->init();
}

/**
 * Error only on site/network Plugins screens while WooCommerce is inactive.
 */
function risaksin_woocommerce_missing_notice() {
	if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
		return;
	}

	echo '<div class="notice notice-error"><p>';
	echo esc_html__(
		'Risaksin – Service Bundle Pricing requires WooCommerce. Install and activate WooCommerce from the Plugins screen.',
		'risaksin-service-bundle-pricing'
	);
	echo '</p></div>';
}
