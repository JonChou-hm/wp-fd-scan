<?php
/**
 * Plugin Name:          Webkul Commerce Sync for Salesforce and WooCommerce
 * Plugin URI:           https://profiles.wordpress.org/webkul/
 * Description:          Connect one or more Salesforce orgs to WooCommerce. Send orders, customers and products to Salesforce with flexible feeds, field mapping, filters and logs.
 * Version:              1.0.0
 * Author:               Webkul
 * Author URI:           https://webkul.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          webkul-commerce-sync-for-salesforce-and-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.0
 * WC tested up to:      11.3
 *
 * @package Webkul\SalesforceConnector
 */

defined( 'ABSPATH' ) || exit;

define( 'WKSFC_VERSION', '1.0.0' );
define( 'WKSFC_FILE', __FILE__ );
define( 'WKSFC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WKSFC_URL', plugin_dir_url( __FILE__ ) );
define( 'WKSFC_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Version of the extension API (PHP hooks + JS registry) exposed to add-ons such as Pro.
 * Add-ons declare the API version they were built for; a different MAJOR version is rejected.
 */
define( 'WKSFC_EXTENSION_API', '1.0' );

/** Minimum versions checked at runtime. */
define( 'WKSFC_MIN_WC', '9.0' );
define( 'WKSFC_MIN_PHP', '7.4' );

require_once WKSFC_DIR . 'includes/autoload.php';
require_once WKSFC_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( \Webkul\SalesforceConnector\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Webkul\SalesforceConnector\Installer::class, 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WKSFC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WKSFC_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		$errors = \Webkul\SalesforceConnector\Requirements::check();
		if ( ! empty( $errors ) ) {
			\Webkul\SalesforceConnector\Requirements::show_notice( $errors );
			return;
		}
		\Webkul\SalesforceConnector\Plugin::instance()->boot();
	},
	10
);
