<?php
/**
 * Plugin bootstrap.
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component together. Single instance.
 */
final class Plugin {

	/**
	 * Option that stores the cache version. Bumping it invalidates every cached report.
	 */
	const CACHE_VERSION_OPTION = 'sales_lens_cache_version';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get (and boot) the plugin.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Register hooks. Bails early (with an admin notice) when WooCommerce is missing.
	 */
	private function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		// Any order change makes cached reports stale.
		foreach ( array( 'woocommerce_order_status_changed', 'woocommerce_order_refunded', 'woocommerce_update_order', 'woocommerce_delete_order', 'woocommerce_trash_order' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush_cache' ) );
		}

		( new Settings() )->register();
		( new Admin_Page() )->register();
		( new Rest_Controller() )->register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'sales-lens', Cli_Command::class );
		}
	}

	/**
	 * Notice shown when WooCommerce is not active.
	 */
	public function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Sales Lens needs WooCommerce to be installed and active.', 'sales-lens' ) . '</p></div>';
	}

	/**
	 * Invalidate cached reports by bumping the cache version (cheap, no transient scan).
	 */
	public static function flush_cache() {
		update_option( self::CACHE_VERSION_OPTION, (string) time(), false );
	}

	/**
	 * Current cache version.
	 *
	 * @return string
	 */
	public static function cache_version() {
		return (string) get_option( self::CACHE_VERSION_OPTION, '1' );
	}

	/**
	 * Activation: set defaults.
	 */
	public static function activate() {
		add_option( self::CACHE_VERSION_OPTION, (string) time(), '', false );
	}

	/**
	 * Deactivation: nothing to unschedule yet; keep data.
	 */
	public static function deactivate() {
		self::flush_cache();
	}
}
