<?php
/**
 * Plugin Name:       LocalTools EU E-Invoice for WooCommerce
 * Plugin URI:        https://localtoolsstudio.xyz/tools/eu-einvoice-woocommerce/
 * Description:       100% local, zero-cloud EN 16931 CII XML e-invoice generator for WooCommerce (ZUGFeRD 2.5, Factur-X 1.09, XRechnung). HPOS compatible.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            LocalTools Studio
 * Author URI:        https://localtoolsstudio.xyz
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       localtools-eu-einvoice-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   11.3.1
 *
 * @package LocalTools\EuEinvoice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LT_EU_EINVOICE_VERSION', '1.0.0' );
define( 'LT_EU_EINVOICE_FILE', __FILE__ );
define( 'LT_EU_EINVOICE_DIR', plugin_dir_path( __FILE__ ) );
define( 'LT_EU_EINVOICE_URL', plugin_dir_url( __FILE__ ) );

// Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once LT_EU_EINVOICE_DIR . 'includes/class-lt-eueinvoice-settings.php';
require_once LT_EU_EINVOICE_DIR . 'includes/class-lt-eueinvoice-xml-generator.php';
require_once LT_EU_EINVOICE_DIR . 'includes/class-lt-eueinvoice-order-metabox.php';

/**
 * Bootstrap plugin after all plugins are loaded.
 */
function lt_eu_einvoice_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'lt_eu_einvoice_wc_missing_notice' );
		return;
	}

	\LocalTools\EuEinvoice\Settings::instance();
	\LocalTools\EuEinvoice\Order_Metabox::instance();

	/**
	 * Fires after LocalTools EU E-Invoice core is initialized.
	 * Allows companion add-ons to register extensions cleanly.
	 */
	do_action( 'lt_eu_einvoice_loaded' );
}
add_action( 'plugins_loaded', 'lt_eu_einvoice_init' );

/**
 * Admin notice when WooCommerce is inactive.
 */
function lt_eu_einvoice_wc_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'LocalTools EU E-Invoice for WooCommerce requires WooCommerce to be installed and active.', 'localtools-eu-einvoice-for-woocommerce' );
	echo '</p></div>';
}

/**
 * Add Settings quick link on the Plugins list page.
 *
 * @param array $links Existing action links.
 * @return array
 */
function lt_eu_einvoice_plugin_action_links( $links ) {
	$settings_url  = admin_url( 'admin.php?page=lt-eu-einvoice-settings' );
	$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'localtools-eu-einvoice-for-woocommerce' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'lt_eu_einvoice_plugin_action_links' );
