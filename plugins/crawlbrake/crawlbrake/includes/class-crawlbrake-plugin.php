<?php
/**
 * Plugin bootstrap.
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class CrawlBrake_Plugin {

	/**
	 * Instance.
	 *
	 * @var CrawlBrake_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CrawlBrake_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function boot() {
		// As early as possible after all plugins are loaded, before WooCommerce
		// initialises sessions, carts or product queries.
		add_action( 'plugins_loaded', array( 'CrawlBrake_Gate', 'run' ), -9999 );
		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ), 5 );

		CrawlBrake_Robots::init();

		add_action( 'crawlbrake_daily', array( 'CrawlBrake_Stats', 'prune' ) );

		foreach ( array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $opt ) {
			add_action( 'update_option_' . $opt, array( 'CrawlBrake_Request', 'flush_woo_paths' ) );
		}
		add_action( 'save_post_page', array( 'CrawlBrake_Request', 'flush_woo_paths' ) );

		if ( is_admin() && class_exists( 'CrawlBrake_Admin' ) ) {
			CrawlBrake_Admin::init();
		}
	}

	/**
	 * Run DB upgrades when the version changes.
	 */
	public function maybe_upgrade() {
		if ( get_option( 'crawlbrake_db_version' ) !== CRAWLBRAKE_DB_VERSION ) {
			CrawlBrake_Stats::install();
		}
		if ( ! wp_next_scheduled( 'crawlbrake_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'crawlbrake_daily' );
		}
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		CrawlBrake_Stats::install();
		if ( false === get_option( CrawlBrake_Settings::OPTION ) ) {
			add_option( CrawlBrake_Settings::OPTION, CrawlBrake_Settings::defaults(), '', true );
		}
		add_option( 'crawlbrake_installed_at', time(), '', false );
		set_transient( 'crawlbrake_activation_redirect', 1, 60 );
		CrawlBrake_Request::flush_woo_paths();
		if ( ! wp_next_scheduled( 'crawlbrake_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'crawlbrake_daily' );
		}
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'crawlbrake_daily' );
		wp_clear_scheduled_hook( 'crawlbrake_weekly_report' );
	}
}
