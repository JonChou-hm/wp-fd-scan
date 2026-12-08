<?php
/**
 * Main plugin loader.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-agent.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-access.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-analysis-cache.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-cron.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-queue.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-rest.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-runtime-admin.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-runtime-bridge.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-runtime-error-analyzer.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-trace.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-tracker.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-vektor.php';

class MyObserver_Network_Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var MyObserver_Network_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return MyObserver_Network_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Activation hook callback.
	 *
	 * @return void
	 */
	public static function activate() {
		MyObserver_Network_Cron::instance();
		MyObserver_Network_Identifiers::migrate_options();

		$settings = MyObserver_Network_Vektor::settings();
		MyObserver_Network_Identifiers::update_option( 'vektor_settings', $settings );

		if ( false === MyObserver_Network_Identifiers::get_option( 'settings_initialized', false ) ) {
			MyObserver_Network_Identifiers::update_option( 'settings_initialized', time() );
		}

		$legacy_next = wp_next_scheduled( MyObserver_Network_Identifiers::legacy_queue_cron_hook() );
		if ( ! wp_next_scheduled( MyObserver_Network_Identifiers::queue_cron_hook() ) ) {
			wp_schedule_event(
				$legacy_next ? (int) $legacy_next : time() + 60,
				MyObserver_Network_Identifiers::queue_cron_schedule(),
				MyObserver_Network_Identifiers::queue_cron_hook()
			);
		}

		wp_clear_scheduled_hook( MyObserver_Network_Identifiers::legacy_queue_cron_hook() );
	}

	/**
	 * Deactivation hook callback.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( MyObserver_Network_Identifiers::queue_cron_hook() );
		wp_clear_scheduled_hook( MyObserver_Network_Identifiers::legacy_queue_cron_hook() );
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 0 );
	}

	/**
	 * Initialize plugin services.
	 *
	 * @return void
	 */
	public function init() {
		MyObserver_Network_Trace::instance();
		MyObserver_Network_Runtime_Admin::instance();
		MyObserver_Network_Cron::instance();
		MyObserver_Network_REST::instance();
		MyObserver_Network_Tracker::instance();
	}
}
