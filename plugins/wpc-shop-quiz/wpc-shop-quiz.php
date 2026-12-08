<?php
/*
Plugin Name: WPC Shop Quiz - Product Finder for WooCommerce
Plugin URI: https://wpclever.net/
Description: Guided selling quiz builder — help shoppers find the right product through interactive question flows with visual choices & smart result mapping.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: wpc-shop-quiz
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 1.2.2
Requires at least: 5.9
Requires PHP: 7.4
WC requires at least: 3.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WPCSQ_VERSION' ) && define( 'WPCSQ_VERSION', '1.2.2' );
! defined( 'WPCSQ_FILE' ) && define( 'WPCSQ_FILE', __FILE__ );
! defined( 'WPCSQ_URI' ) && define( 'WPCSQ_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WPCSQ_DIR' ) && define( 'WPCSQ_DIR', plugin_dir_path( __FILE__ ) );
! defined( 'WPCSQ_DB_PREFIX' ) && define( 'WPCSQ_DB_PREFIX', 'wpc_sq_' );

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
	'file'    => __FILE__,
	'version' => WPCSQ_VERSION,
	'prefix'  => 'wpcsq',
] );

if ( ! function_exists( 'wpcsq_init' ) ) {
	add_action( 'plugins_loaded', 'wpcsq_init', 11 );

	function wpcsq_init() {
		if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '3.0', '>=' ) ) {
			return null;
		}

		require_once 'includes/class-helper.php';
		require_once 'includes/class-quiz.php';
		require_once 'includes/class-templates.php';
		require_once 'includes/class-result-engine.php';
		require_once 'includes/class-analytics.php';
		require_once 'includes/class-share.php';
		require_once 'includes/class-webhook.php';
		require_once 'includes/class-frontend.php';
		require_once 'includes/class-backend.php';

		// Instantiate all classes
		Wpcsq_Helper::instance();
		Wpcsq_Quiz::instance();
		Wpcsq_Result_Engine::instance();
		Wpcsq_Analytics::instance();
		Wpcsq_Share::instance();
		Wpcsq_Webhook::instance();
		Wpcsq_Frontend::instance();
		Wpcsq_Backend::instance();

		// Auto-create/update tables when version changes
		wpcsq_maybe_update_db();
	}
}

if ( ! function_exists( 'wpcsq_maybe_update_db' ) ) {
	function wpcsq_maybe_update_db() {
		$installed_version = get_option( 'wpcsq_db_version', '' );

		if ( $installed_version !== WPCSQ_VERSION ) {
			Wpcsq_Helper::create_tables();
			Wpcsq_Share::create_table();

			// Schedule cleanup cron
			if ( ! wp_next_scheduled( 'wpcsq_cleanup_sessions' ) ) {
				wp_schedule_event( time(), 'daily', 'wpcsq_cleanup_sessions' );
			}

			update_option( 'wpcsq_db_version', WPCSQ_VERSION );
		}
	}
}

// Create DB tables on activation
register_activation_hook( __FILE__, 'wpcsq_activate' );

if ( ! function_exists( 'wpcsq_activate' ) ) {
	function wpcsq_activate() {
		require_once 'includes/class-helper.php';
		require_once 'includes/class-share.php';
		Wpcsq_Helper::create_tables();
		Wpcsq_Share::create_table();
		Wpcsq_Share::flush_rules();

		if ( ! wp_next_scheduled( 'wpcsq_cleanup_sessions' ) ) {
			wp_schedule_event( time(), 'daily', 'wpcsq_cleanup_sessions' );
		}
	}
}

// Cleanup on deactivation
register_deactivation_hook( __FILE__, 'wpcsq_deactivate' );

if ( ! function_exists( 'wpcsq_deactivate' ) ) {
	function wpcsq_deactivate() {
		wp_clear_scheduled_hook( 'wpcsq_cleanup_sessions' );
	}
}
