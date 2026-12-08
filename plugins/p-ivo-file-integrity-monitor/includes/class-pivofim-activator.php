<?php
defined( 'ABSPATH' ) || exit;

class Pivofim_Activator {

	public static function activate() {
		self::create_tables();
		self::maybe_set_default_settings();

		update_option( 'pivofim_db_version', PIVOFIM_DB_VERSION );

		if ( false === get_option( 'pivofim_baseline_ready' ) ) {
			update_option( 'pivofim_baseline_ready', false );
		}

		self::maybe_schedule_cron();

		if ( ! wp_next_scheduled( 'pivofim_initial_baseline_scan' ) ) {
			wp_schedule_single_event( time() + 30, 'pivofim_initial_baseline_scan' );
		}
	}

	/**
	 * Registers the plugin's custom cron intervals. Called here for
	 * the activation request itself, and again permanently from
	 * class-pivofim-cron.php on every request via the 'cron_schedules'
	 * filter — WP-Cron needs the schedule key to resolve on the request that
	 * actually runs the cron, not just on the activation request. Delegates
	 * entirely to Pivofim_Scan_Schedule.
	 */
	public static function register_cron_schedules( $schedules ) {
		return Pivofim_Scan_Schedule::register_custom_schedules( $schedules );
	}

	public static function get_scan_interval_key() {
		$default  = self::get_default_interval();
		$settings = get_option( 'pivofim_settings', array() );
		$interval = isset( $settings['scan_interval'] ) ? $settings['scan_interval'] : $default;
		$allowed  = self::get_allowed_intervals();

		return in_array( $interval, $allowed, true ) ? $interval : $default;
	}

	/**
	 * Single source of truth for which cron interval keys are valid, shared
	 * by cron scheduling here and by Pivofim_Settings' sanitize/render logic so
	 * the two never drift out of sync. Delegates to Pivofim_Scan_Schedule.
	 */
	public static function get_allowed_intervals() {
		return Pivofim_Scan_Schedule::get_allowed_intervals();
	}

	public static function get_default_interval() {
		return Pivofim_Scan_Schedule::get_default_interval();
	}

	private static function maybe_schedule_cron() {
		if ( wp_next_scheduled( 'pivofim_scan_event' ) ) {
			return;
		}

		add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedules' ) );

		wp_schedule_event( Pivofim_Cron::get_scan_schedule_start_time(), self::get_scan_interval_key(), 'pivofim_scan_event' );
	}

	/**
	 * A plain `false !== get_option(...)` check here is a known WP footgun:
	 * once Pivofim_Settings::register_settings() has run (register_setting()'s
	 * 'default' => array()), get_option() returns array() instead of false
	 * for a missing row, and this "already set?" check would short-circuit
	 * incorrectly. Not reachable today — activation never happens after
	 * this plugin's own admin_init has fired in the same request — but a
	 * sentinel default costs nothing and removes the trap entirely.
	 */
	private static function maybe_set_default_settings() {
		$sentinel = '__pivofim_unset__';

		if ( $sentinel !== get_option( 'pivofim_settings', $sentinel ) ) {
			return;
		}

		update_option(
			'pivofim_settings',
			array(
				'scan_interval'             => self::get_default_interval(),
				'notification_emails'       => array( get_option( 'admin_email' ) ),
				'excluded_paths'            => array( '/cache/', '.log', 'node_modules', '.git' ),
				'batch_size'                => 500,
				'notification_cooldown'     => 15 * MINUTE_IN_SECONDS,
				'delete_data_on_uninstall'  => false,
			)
		);
	}

	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$files_table     = $wpdb->prefix . PIVOFIM_TABLE_FILES;
		$events_table    = $wpdb->prefix . PIVOFIM_TABLE_EVENTS;

		$sql_files = "CREATE TABLE {$files_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			file_path varchar(500) NOT NULL,
			file_hash varchar(64) NOT NULL,
			file_size bigint(20) unsigned NOT NULL DEFAULT 0,
			file_mtime bigint(20) unsigned NOT NULL DEFAULT 0,
			source_type varchar(20) NOT NULL DEFAULT '',
			source_slug varchar(191) NOT NULL DEFAULT '',
			last_scan_cycle bigint(20) unsigned NOT NULL DEFAULT 0,
			last_verified datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY file_path (file_path(191))
		) {$charset_collate};";

		$sql_events = "CREATE TABLE {$events_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			file_path varchar(500) NOT NULL,
			change_type varchar(20) NOT NULL,
			detection_source varchar(20) NOT NULL DEFAULT 'baseline',
			old_hash varchar(64) NOT NULL DEFAULT '',
			new_hash varchar(64) NOT NULL DEFAULT '',
			detected_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'new',
			notified_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY file_path (file_path(191)),
			KEY status (status)
		) {$charset_collate};";

		dbDelta( $sql_files );
		dbDelta( $sql_events );
	}
}
