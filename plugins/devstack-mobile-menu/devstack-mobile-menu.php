<?php
/**
 * Plugin Name: DS Mobile Menu – Customizable Bottom Navigation Bar
 * Plugin URI:  https://devstackitsolutions.com/plugins/devstack-mobile-menu/
 * Description: Premium bottom mobile navigation menu for WordPress. Transform any website into an app-like experience with 6 stunning layout presets, unlimited menu items, WooCommerce integration, and full customization. No coding required.
 * Version:     1.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author:      DevStack IT Solutions
 * Author URI:  https://devstackitsolutions.com/
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: devstack-mobile-menu
 * Domain Path: /languages
 * WC requires at least: 7.0
 * WC tested up to: 9.9
 *
 * @package DSMobileMenu
 * @author  DevStack IT Solutions <hello@devstackitsolutions.com>
 * @link    https://devstackitsolutions.com/devstack-mobile-menu/
 * @since   1.0.0
 */

declare( strict_types=1 );

// Prevent direct file access.
defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

/** Plugin version. */
if ( ! defined( 'DSMM_VERSION' ) ) {
	define( 'DSMM_VERSION', '1.1.0' );
}

/** Absolute path to the main plugin file. */
define( 'DSMM_FILE', __FILE__ );

/** Absolute path to the plugin directory (trailing slash). */
define( 'DSMM_PATH', plugin_dir_path( __FILE__ ) );

/** URL to the plugin directory (trailing slash). */
define( 'DSMM_URL', plugin_dir_url( __FILE__ ) );

/** URL to the assets directory (trailing slash). */
define( 'DSMM_ASSETS_URL', DSMM_URL . 'assets/' );

/** Absolute path to the templates directory (trailing slash). */
define( 'DSMM_TEMPLATES_PATH', DSMM_PATH . 'templates/' );



/** Database schema version — used for future upgrade routines. */
define( 'DSMM_DB_VERSION', '1.0.0' );

/** Minimum supported WordPress version. */
define( 'DSMM_MIN_WP', '6.5' );

/** Minimum supported PHP version. */
define( 'DSMM_MIN_PHP', '8.0' );

// ---------------------------------------------------------------------------
// Autoloader
// ---------------------------------------------------------------------------

/**
 * Load the PSR-4 autoloader.
 *
 * Prefers Composer's generated autoloader (dev workflow); falls back to the
 * bundled custom PSR-4 autoloader for WordPress.org distribution builds
 * where a vendor/ directory is not included.
 */
if ( file_exists( DSMM_PATH . 'vendor/autoload.php' ) ) {
	require_once DSMM_PATH . 'vendor/autoload.php';
} else {
	require_once DSMM_PATH . 'includes/autoload.php';
}

// ---------------------------------------------------------------------------
// Requirement checks
// ---------------------------------------------------------------------------

/**
 * Verify minimum PHP and WordPress version requirements.
 *
 * @since  1.0.0
 * @return bool True if all requirements are satisfied.
 */
function dsmm_requirements_met(): bool {
	if ( version_compare( PHP_VERSION, DSMM_MIN_PHP, '<' ) ) {
		return false;
	}

	global $wp_version;
	if ( version_compare( $wp_version, DSMM_MIN_WP, '<' ) ) {
		return false;
	}

	return true;
}

/**
 * Render an admin notice when minimum requirements are not met.
 *
 * @since 1.0.0
 */
function dsmm_requirements_notice(): void {
	$message = sprintf(
		/* translators: 1: Plugin name, 2: Minimum PHP version, 3: Minimum WordPress version. */
		esc_html__( '%1$s requires PHP %2$s+ and WordPress %3$s+. Please update your server environment.', 'devstack-mobile-menu' ),
		'<strong>DS Mobile Menu</strong>',
		esc_html( DSMM_MIN_PHP ),
		esc_html( DSMM_MIN_WP )
	);

	printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
}

// ---------------------------------------------------------------------------
// Activation / Deactivation hooks
// ---------------------------------------------------------------------------

register_activation_hook( DSMM_FILE, array( 'DSMobileMenu\\Activator', 'activate' ) );
register_deactivation_hook( DSMM_FILE, array( 'DSMobileMenu\\Deactivator', 'deactivate' ) );

// ---------------------------------------------------------------------------
// Bootstrap on plugins_loaded
// ---------------------------------------------------------------------------

/**
 * Declare compatibility with WooCommerce High Performance Order Storage (HPOS).
 * Must be executed early, before WooCommerce fires `before_woocommerce_init` 
 * (which happens on plugins_loaded priority -1).
 */
add_action( 'before_woocommerce_init', static function (): void {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			DSMM_FILE,
			true
		);
	}
} );

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! dsmm_requirements_met() ) {
			add_action( 'admin_notices', 'dsmm_requirements_notice' );
			return;
		}

		DSMobileMenu\Plugin::instance();
	}
);

