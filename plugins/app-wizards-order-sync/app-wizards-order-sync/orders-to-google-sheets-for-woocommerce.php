<?php
/**
 * Plugin Name:       App Wizards Order Sync for Google Sheets and WooCommerce
 * Plugin URI:        https://pluginwizards.com/plugins/orders-to-google-sheets/
 * Description:       Send every WooCommerce order to a Google Sheet automatically, and keep each row updated when the order changes.
 * Version:           1.1.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Plugin Wizards
 * Author URI:        https://pluginwizards.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       app-wizards-order-sync
 * WC requires at least: 9.0
 * WC tested up to:   11.2
 *
  *
 * @package AppWizards\OrdersToGoogleSheets
 */

defined( 'ABSPATH' ) || exit;

if ( function_exists( 'otgs_fs' ) ) {
	// The other copy of this plugin (free or Pro) is already running. This copy registers itself with it
	// and stops here: when the Pro copy is activated, the free copy is then switched off automatically.
	if ( otgs_fs() ) {
		otgs_fs()->set_basename( false, __FILE__ );
	}
	return;
}

define( 'OTGS_VERSION', '1.1.0' );
define( 'OTGS_FILE', __FILE__ );
define( 'OTGS_PATH', plugin_dir_path( __FILE__ ) );
define( 'OTGS_URL', plugin_dir_url( __FILE__ ) );
define( 'OTGS_BASENAME', plugin_basename( __FILE__ ) );
define( 'OTGS_SLUG', 'app-wizards-order-sync' );
define( 'OTGS_PREFIX', 'otgs_' ); // Option and hook prefix.

// Freemius (licensing, updates, opt-in) must load before anything else.
require_once OTGS_PATH . 'includes/freemius.php';

/**
 * Autoload classes from /includes.
 * AppWizards\OrdersToGoogleSheets\Foo\BarBaz => includes/foo/class-bar-baz.php
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'AppWizards\OrdersToGoogleSheets\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );
		$name     = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $name ) );
		$dir      = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file     = OTGS_PATH . 'includes/' . $dir . 'class-' . $name . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

require_once OTGS_PATH . 'includes/functions.php';

// Activation must be registered at file scope: plugins_loaded has already fired when WordPress activates a plugin.
register_activation_hook( __FILE__, array( 'AppWizards\OrdersToGoogleSheets\\Admin', 'on_activate' ) );

// Declare WooCommerce feature compatibility as early as possible.
add_action( 'before_woocommerce_init', array( 'AppWizards\OrdersToGoogleSheets\\Compat', 'declare' ) );

// Boot once all plugins are loaded so WooCommerce is available.
add_action( 'plugins_loaded', array( 'AppWizards\OrdersToGoogleSheets\\Plugin', 'instance' ), 20 );
