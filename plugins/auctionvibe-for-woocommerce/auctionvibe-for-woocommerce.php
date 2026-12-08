<?php
/**
 * Plugin Name:       AuctionVibe for WooCommerce
 * Description:       A professional, theme-agnostic WooCommerce Auction solution featuring AJAX live bidding, automatic order creation, and advanced bidding restrictions.
 * Version:           1.3.2
 * Author:            auctionvibewp
 * Author URI:        https://profiles.wordpress.org/auctionvibewp/
 * License:           GPLv2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       auctionvibe-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   9.8
 *
 * @package AuctionVibe
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'AUCTVIBE_VERSION', '1.3.2' );
define( 'AUCTVIBE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUCTVIBE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare WooCommerce HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Autoloader for PSR-4 compliance.
 *
 * @param string $class_name The class name to autoload.
 */
spl_autoload_register(
	function ( $class_name ) {
		$prefix = 'Auctvibe\\';
		$len    = strlen( $prefix );

		// Does the class use the namespace prefix?
		if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class_name, $len );
		$class_parts    = explode( '\\', $relative_class );

		// Route custom namespaces to directories.
		if ( isset( $class_parts[0] ) ) {
			if ( 'Admin' === $class_parts[0] ) {
				array_shift( $class_parts );
				$base_dir = AUCTVIBE_PLUGIN_DIR . 'admin/';
			} elseif ( 'Public_Area' === $class_parts[0] ) {
				array_shift( $class_parts );
				$base_dir = AUCTVIBE_PLUGIN_DIR . 'public/';
			} else {
				$base_dir = AUCTVIBE_PLUGIN_DIR . 'includes/';
			}
		} else {
			$base_dir = AUCTVIBE_PLUGIN_DIR . 'includes/';
		}

		// Convert namespace separators to directory separators,
		// and class names to lowercase, replacing underscores with hyphens (WordPress standard).
		$file_name = 'class-' . str_replace( '_', '-', strtolower( array_pop( $class_parts ) ) ) . '.php';

		$path = $base_dir;
		if ( ! empty( $class_parts ) ) {
			$path .= strtolower( implode( '/', $class_parts ) ) . '/';
		}
		$file = $path . $file_name;

		// Path traversal prevention: validate resolved path stays within plugin directory.
		$real_file       = realpath( $file );
		$real_plugin_dir = realpath( AUCTVIBE_PLUGIN_DIR );
		if ( false === $real_file || false === $real_plugin_dir || 0 !== strpos( $real_file, $real_plugin_dir ) ) {
			return;
		}

		include $file;
	}
);

/**
 * The code that runs during plugin activation.
 */
function auctvibe_activate_plugin() {
	if ( class_exists( 'Auctvibe\\AUCTVIBE_Install' ) ) {
		\Auctvibe\AUCTVIBE_Install::install();
	}
	// Flush rewrite rules on activation to register custom endpoints.
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'auctvibe_activate_plugin' );

/**
 * The code that runs during plugin deactivation.
 */
function auctvibe_deactivate_plugin() {
	// Clear scheduled cron events.
	$timestamp = wp_next_scheduled( 'auctvibe_hourly_cron' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'auctvibe_hourly_cron' );
	}
	// Remove rewrite flush flag so it re-runs on reactivation.
	delete_option( 'auctvibe_my_bids_flushed' );
	// Reset sample import flag.
	delete_option( 'auctvibe_samples_imported' );
	// Flush rewrite rules to remove custom endpoints.
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'auctvibe_deactivate_plugin' );

/**
 * Begins execution of the plugin after all plugins are loaded.
 * Using plugins_loaded ensures WooCommerce is fully initialized before we run.
 */
function auctvibe_run_plugin() {
	// Apply any pending database schema upgrades before the plugin runs.
	// Activation hooks do not fire on dashboard updates, so this guarantees
	// existing installs migrate safely when the schema version changes.
	if ( class_exists( 'Auctvibe\\AUCTVIBE_Install' ) ) {
		\Auctvibe\AUCTVIBE_Install::maybe_upgrade();
	}

	if ( class_exists( 'Auctvibe\\Auctvibe_Plugin' ) ) {
		$plugin = new \Auctvibe\Auctvibe_Plugin();
		$plugin->run();
	}
}
add_action( 'plugins_loaded', 'auctvibe_run_plugin' );
