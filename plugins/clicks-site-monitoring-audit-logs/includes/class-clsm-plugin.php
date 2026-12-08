<?php
/**
 * The core plugin class.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Plugin
 *
 * Coordinator singleton for loading and initializing all components.
 */
class CLSM_Plugin {

	/**
	 * The loader that's responsible for maintaining and registering all hooks.
	 *
	 * @var      CLSM_Loader    $loader    Maintains and registers all hooks.
	 */
	protected $loader;

	/**
	 * Unique identifier of this plugin.
	 *
	 * @var      string    $plugin_name    The string used to identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @var      string    $version    The current version of the plugin.
	 */
	protected $version;

	/**
	 * Singleton instance.
	 *
	 * @var      CLSM_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CLSM_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton.
	 */
	private function __construct() {
		$this->plugin_name = 'clicks-site-monitoring-audit-logs';
		$this->version     = CLSM_VERSION;

		$this->load_dependencies();
		$this->define_cron_schedules();
		$this->define_admin_hooks();
		$this->define_monitoring_hooks();
	}

	/**
	 * Load core files and modules.
	 */
	private function load_dependencies() {
		// Core structures
		require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-loader.php';
		require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-db.php';
		require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-settings.php';
		require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-cleanup.php';

		// Modules - Error Logger (Must load very early to catch boots errors)
		require_once CLSM_PLUGIN_DIR . 'includes/modules/error-logger/class-clsm-error-handler.php';
		require_once CLSM_PLUGIN_DIR . 'includes/modules/error-logger/class-clsm-error-logger.php';

		// Modules - Cron Monitor
		require_once CLSM_PLUGIN_DIR . 'includes/modules/cron-monitor/class-clsm-cron-logger.php';
		require_once CLSM_PLUGIN_DIR . 'includes/modules/cron-monitor/class-clsm-cron-monitor.php';

		// Modules - Activity Audit
		require_once CLSM_PLUGIN_DIR . 'includes/modules/activity-audit/class-clsm-login-tracker.php';
		require_once CLSM_PLUGIN_DIR . 'includes/modules/activity-audit/class-clsm-account-tracker.php';
		require_once CLSM_PLUGIN_DIR . 'includes/modules/activity-audit/class-clsm-plugin-theme-tracker.php';
		require_once CLSM_PLUGIN_DIR . 'includes/modules/activity-audit/class-clsm-user-switching-bridge.php';

		// Modules - Alerts
		require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/class-clsm-alert-rules.php';
		require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/class-clsm-alert-manager.php';
		require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/class-clsm-digest.php';

		// Admin
		if ( is_admin() ) {
			require_once CLSM_PLUGIN_DIR . 'admin/class-clsm-admin.php';
		}

		$this->loader = new CLSM_Loader();
	}



	/**
	 * Register custom schedules.
	 */
	private function define_cron_schedules() {
		$this->loader->add_filter( 'cron_schedules', $this, 'add_cron_schedules' );
	}

	/**
	 * Add custom schedules.
	 *
	 * @param array $schedules
	 * @return array
	 */
	public function add_cron_schedules( $schedules ) {
		$schedules['five_minutes'] = array(
			'interval' => 300,
			'display'  => esc_html__( 'Every 5 Minutes', 'clicks-site-monitoring-audit-logs' ),
		);
		return $schedules;
	}

	/**
	 * Hook up admin-specific settings/dashboards.
	 */
	private function define_admin_hooks() {
		if ( is_admin() ) {
			$plugin_admin = new CLSM_Admin( $this->plugin_name, $this->version );
			$this->loader->add_action( 'admin_menu', $plugin_admin, 'register_menu_pages' );
			$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_assets' );
			$this->loader->add_action( 'wp_dashboard_setup', $plugin_admin, 'add_dashboard_widget' );
			
			// Ajax & settings post actions
			$this->loader->add_action( 'wp_ajax_clsm_send_test_notification', $plugin_admin, 'ajax_send_test_notification' );
			$this->loader->add_action( 'admin_post_clsm_save_settings', $plugin_admin, 'handle_save_settings' );
			$this->loader->add_action( 'admin_post_clsm_save_alerts', $plugin_admin, 'handle_save_alerts' );
			$this->loader->add_action( 'admin_post_clsm_export_csv', $plugin_admin, 'handle_export_csv' );
			$this->loader->add_action( 'admin_post_clsm_trigger_cron', $plugin_admin, 'handle_trigger_cron' );
		}
	}

	/**
	 * Hook up monitoring and logger engines.
	 */
	private function define_monitoring_hooks() {
		// Initialize the early error handler immediately
		CLSM_Error_Handler::get_instance();

		// Cron Monitor bootstrapping
		$cron_monitor = new CLSM_Cron_Monitor();
		$this->loader->add_action( 'init', $cron_monitor, 'bootstrap' );
		$this->loader->add_action( 'clsm_cron_watch', $cron_monitor, 'run_late_jobs_check' );

		// Activity Audit logs hook setup
		$login_tracker = new CLSM_Login_Tracker();
		$this->loader->add_action( 'wp_login', $login_tracker, 'log_login_success', 10, 2 );
		$this->loader->add_action( 'wp_login_failed', $login_tracker, 'log_login_failed', 10, 2 );

		$account_tracker = new CLSM_Account_Tracker();
		$this->loader->add_action( 'set_user_role', $account_tracker, 'log_role_change', 10, 3 );
		$this->loader->add_action( 'user_register', $account_tracker, 'log_user_registration' );
		$this->loader->add_action( 'password_reset', $account_tracker, 'log_password_reset', 10, 2 );

		$plugin_theme_tracker = new CLSM_Plugin_Theme_Tracker();
		$this->loader->add_action( 'activated_plugin', $plugin_theme_tracker, 'log_plugin_activation', 10, 2 );
		$this->loader->add_action( 'deactivated_plugin', $plugin_theme_tracker, 'log_plugin_deactivation', 10, 2 );
		$this->loader->add_action( 'upgrader_process_complete', $plugin_theme_tracker, 'log_upgrades', 10, 2 );
		$this->loader->add_action( 'switch_theme', $plugin_theme_tracker, 'log_theme_switch', 10, 2 );

		$user_switching_bridge = new CLSM_User_Switching_Bridge();
		$this->loader->add_action( 'switch_to_user', $user_switching_bridge, 'log_switch_to', 10, 2 );
		$this->loader->add_action( 'switch_back_user', $user_switching_bridge, 'log_switch_back', 10, 2 );

		// Retention cleanup cron hook
		$cleanup = new CLSM_Cleanup();
		$this->loader->add_action( 'clsm_daily_cleanup', $cleanup, 'run' );

		// Digest alert cron hook
		$digest = new CLSM_Digest();
		$this->loader->add_action( 'clsm_digest_dispatch', $digest, 'dispatch' );

		// Ensure table upgrades check on admin init
		if ( is_admin() ) {
			$this->loader->add_action( 'admin_init', 'CLSM_DB', 'check_upgrade' );
		}
	}

	/**
	 * Run the loader to register all hooks.
	 */
	public function run() {
		$this->loader->run();
	}
}




