<?php
/**
 * Core plugin bootstrap.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

final class EDBO_Plugin {

	/**
	 * @var EDBO_Plugin|null
	 */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->includes();
		$this->init_hooks();
	}

	private function includes() {
		require_once EDBO_PLUGIN_DIR . 'includes/class-security.php';
		require_once EDBO_PLUGIN_DIR . 'includes/class-database.php';
		require_once EDBO_PLUGIN_DIR . 'includes/class-cleanup.php';
		require_once EDBO_PLUGIN_DIR . 'includes/class-scheduler.php';

		if ( is_admin() ) {
			require_once EDBO_PLUGIN_DIR . 'includes/class-admin.php';
		}
	}

	private function init_hooks() {
		EDBO_Scheduler::init();

		if ( is_admin() ) {
			EDBO_Admin::init();
		}

		add_filter( 'plugin_action_links_' . EDBO_PLUGIN_BASENAME, array( $this, 'add_settings_link' ) );
	}

	/**
	 * Add a "Database Optimizer" quick link on the Plugins screen.
	 *
	 * @param array $links
	 * @return array
	 */
	public function add_settings_link( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=elevoire-database-optimizer' ) ),
			esc_html__( 'Overview', 'elevoire-database-optimizer' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Runs on plugin activation.
	 */
	public static function activate() {
		add_option( 'edbo_revisions_keep', 5 );
		add_option( 'edbo_auto_drafts_age_days', 7 );
		add_option( 'edbo_trash_age_days', 30 );
		add_option( 'edbo_schedule_enabled', false );
		add_option( 'edbo_schedule_frequency', 'weekly' );
		add_option( 'edbo_schedule_modules', array() );
		add_option( 'edbo_db_version', EDBO_VERSION );

		set_transient( 'edbo_activation_notice', true, MINUTE_IN_SECONDS );

		// Scheduling stays off until the admin explicitly enables it;
		// nothing is scheduled here even though sync_schedule() is safe
		// to call (it no-ops when disabled).
		require_once EDBO_PLUGIN_DIR . 'includes/class-scheduler.php';
		EDBO_Scheduler::sync_schedule();
	}

	/**
	 * Runs on plugin deactivation. Only clears the cron event; settings
	 * and any content are left untouched (that's what uninstall.php is
	 * for, and even it never touches WordPress content).
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( EDBO_Scheduler::HOOK );
		delete_option( EDBO_Scheduler::LOCK_OPTION );
	}
}
