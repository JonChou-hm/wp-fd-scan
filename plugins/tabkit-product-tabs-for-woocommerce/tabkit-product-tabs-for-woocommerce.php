<?php
/**
 * Plugin Name:       TabKit – Product Tabs for WooCommerce
 * Description:       Add custom and reusable tabs to your WooCommerce products, manage the default tabs, and migrate from YIKES Custom Product Tabs in one click.
 * Version:           1.0.2
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            TabKit
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tabkit-product-tabs-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 11.2
 * WC tested up to:   11.3
 *
 * @package TabKit
 */

defined( 'ABSPATH' ) || exit;

define( 'TABKIT_VERSION', '1.0.2' );
define( 'TABKIT_MIN_PHP', '7.4' );
define( 'TABKIT_FILE', __FILE__ );
define( 'TABKIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'TABKIT_URL', plugin_dir_url( __FILE__ ) );

/**
 * Whether a requirement notice may be shown: only to users who can manage
 * plugins, and only on the Plugins screen or the Dashboard.
 *
 * @return bool
 */
function tabkit_can_show_requirement_notice() {
	if ( ! current_user_can( 'activate_plugins' ) || ! function_exists( 'get_current_screen' ) ) {
		return false;
	}
	$screen = get_current_screen();
	return $screen && in_array( $screen->id, array( 'plugins', 'dashboard' ), true );
}

/**
 * Admin notice shown when the PHP version is too old.
 */
function tabkit_php_version_notice() {
	if ( ! tabkit_can_show_requirement_notice() ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: 1: required PHP version, 2: current PHP version. */
			__( 'TabKit – Product Tabs requires PHP %1$s or newer. Your server runs PHP %2$s, so the plugin is not running.', 'tabkit-product-tabs-for-woocommerce' ),
			TABKIT_MIN_PHP,
			PHP_VERSION
		)
	);
	echo '</p></div>';
}

/**
 * Admin notice shown when WooCommerce is not active.
 */
function tabkit_missing_woocommerce_notice() {
	if ( ! tabkit_can_show_requirement_notice() ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	esc_html_e( 'TabKit – Product Tabs requires WooCommerce. Please install and activate WooCommerce to use it.', 'tabkit-product-tabs-for-woocommerce' );
	echo '</p></div>';
}

/*
 * Stop before loading any other file on an unsupported PHP version, so newer
 * syntax in those files can never cause a fatal error.
 */
if ( version_compare( PHP_VERSION, TABKIT_MIN_PHP, '<' ) ) {
	add_action( 'admin_notices', 'tabkit_php_version_notice' );
	return;
}

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 */
function tabkit_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TABKIT_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'tabkit_declare_wc_compatibility' );

/**
 * Boot the plugin once all plugins are loaded. The other plugin files are
 * loaded only when WooCommerce is active.
 */
function tabkit_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'tabkit_missing_woocommerce_notice' );
		return;
	}

	require_once TABKIT_DIR . 'includes/functions.php';
	require_once TABKIT_DIR . 'includes/class-tabkit-saved-tabs.php';
	require_once TABKIT_DIR . 'includes/class-tabkit-product-admin.php';
	require_once TABKIT_DIR . 'includes/class-tabkit-frontend.php';
	require_once TABKIT_DIR . 'includes/class-tabkit-migration.php';
	require_once TABKIT_DIR . 'includes/class-tabkit-settings.php';

	TabKit_Saved_Tabs::init();
	TabKit_Product_Admin::init();
	TabKit_Frontend::init();
	TabKit_Migration::init();
	TabKit_Settings::init();
}
add_action( 'plugins_loaded', 'tabkit_boot' );
