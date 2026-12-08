<?php
/**
 * Plugin Name: Wetail Payments - Swish
 * Plugin URI: https://wetail.io
 * Description: Enables Swish as a payment gateway in WooCommerce.
 * Author: Wetail AB
 * Version: 1.3.0
 * License: GPLv3 or later
 * Plugin URI: https://wetail.io/swish
 * License URI: http://www.gnu.org/licenses/gpl-3.0.txt
 * Language: sv_SE
 * Text domain: wetail-payments-swish
 * Domain Path:  /languages
 * Requires Plugins: woocommerce
 * Requires PHP: 7.3
 * Requires at least: 5.9
 */

namespace Wetail\Payments\Swish;

defined( 'ABSPATH' ) || die();

/**
 * Local constants
 */
define( __NAMESPACE__ . '\PATH', __DIR__ );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
define( __NAMESPACE__ . '\SLUG', explode( '/', json_decode( file_get_contents( PATH . '/composer.json' ), true )['name'] )[1] );
define( __NAMESPACE__ . '\INDEX', __FILE__ );
define( __NAMESPACE__ . '\NAME', basename( __DIR__ ) );
define( __NAMESPACE__ . '\PLUGIN_ID', basename( __DIR__ ) . 'plugin.php/' . basename( INDEX ) );
define( __NAMESPACE__ . '\URL', dirname( plugins_url() ) . '/' . basename( dirname( __DIR__ ) ) . '/' . NAME );
define( __NAMESPACE__ . '\SWISH_API_BASEURL_STAGE', 'https://stage.swish-api.wetail.services' );
define( __NAMESPACE__ . '\SWISH_API_BASEURL_PRODUCTION', 'https://swish-api.wetail.services' );
define( __NAMESPACE__ . '\QR_CODE_SIZE', 300 );
define( __NAMESPACE__ . '\QR_CODE_BORDER_SIZE', 5 );
/**
 * Autoloader init
 */
require_once 'class-autoloader.php';

define( __NAMESPACE__ . '\VERSION', "1.1.0" );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/*
 * Deactivate plugin if WooCommerce is deactivated
 */
if ( ! in_array(
	'woocommerce/woocommerce.php',
	apply_filters( 'active_plugins', get_option( 'active_plugins' ) ),
	true
) ) {

	deactivate_plugins( plugin_basename( __FILE__ ) );
	add_action( 'admin_notices', __NAMESPACE__ . '\deactivate_notice' );

	return;
}

register_activation_hook(__FILE__, function() {
	add_option('wetail_swish_show_activation_popup', 'yes');
});

/**
 * Displays an error notice and removes the activation notice
 * if WooCommerce is not activated when Wetail Swish is activated.
 *
 * This method outputs an error message indicating that the Wetail Swish plugin
 * requires WooCommerce to be activated. It also removes the "Plugin activated" notice.
 *
 * @return void
 */
function deactivate_notice() {
	echo '<div class="error"><p>';
	// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
	esc_html_e( 'Wetail Swish plugin requires WooCommerce to be activated. The plugin has been deactivated.', 'wetail-payments-swish' );
	echo '</p></div>';

	// Remove "Plugin activated" notice.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['activate'] ) ) {
		unset( $_GET['activate'] );
	}
}

/**
 * Load the plugin
 */
Wetail_Payments_Swish::load();
