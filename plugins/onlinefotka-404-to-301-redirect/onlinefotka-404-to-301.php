<?php
/**
 * Plugin Name: Onlinefotka 404 to 301 Redirect
 * Description: Automatically redirect 404 errors to any page, log every miss, notify by email, and manage custom redirect rules — with full WooCommerce support.
 * Version:     1.0.2
 * Author:      Onlinefotka
 * Author URI:  https://onlinefotka.sk
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: onlinefotka-404-to-301-redirect
 * Domain Path: /languages
 * Requires at least: 6.5
 * Tested up to: 7.1
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'OF4301_VERSION',  '1.0.2' );
define( 'OF4301_FILE',     __FILE__ );
define( 'OF4301_PATH',     plugin_dir_path( __FILE__ ) );
define( 'OF4301_URL',      plugin_dir_url( __FILE__ ) );
define( 'OF4301_BASENAME', plugin_basename( __FILE__ ) );

// WooCommerce HPOS + Blocks compatibility declaration.
add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

add_action( 'plugins_loaded', static function () {
	require_once OF4301_PATH . 'includes/class-of4301-core.php';
	OF4301_Core::instance();
}, 5 );

// Force our bundled translations — runs on init after WP auto-loads from wp-content/languages/plugins/.
add_action( 'init', static function () {
	$locale  = determine_locale();
	$bundled = OF4301_PATH . 'languages/onlinefotka-404-to-301-redirect-' . $locale . '.mo';
	if ( file_exists( $bundled ) ) {
		unload_textdomain( 'onlinefotka-404-to-301-redirect', true );
		load_textdomain( 'onlinefotka-404-to-301-redirect', $bundled, $locale );
	}
}, 1 );

register_activation_hook( __FILE__, static function () {
	require_once OF4301_PATH . 'includes/class-of4301-installer.php';
	OF4301_Installer::install();
} );

register_deactivation_hook( __FILE__, static function () {
	wp_clear_scheduled_hook( 'of4301_auto_clean_logs' );
	wp_clear_scheduled_hook( 'of4301_digest_email' );
} );

register_uninstall_hook( __FILE__, [ 'OF4301_Installer', 'uninstall' ] );
