<?php
/**
 * Database schema management.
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
 * Class CLSM_DB
 *
 * Manages creation and upgrading of plugin database tables.
 */
class CLSM_DB {

	/**
	 * Current database version.
	 * Incremented when schema changes.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Create or update custom database tables.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// 1. Cron execution log
		$table_cron_log = $wpdb->prefix . 'clsm_cron_log';
		$sql_cron_log   = "CREATE TABLE $table_cron_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hook_name varchar(191) NOT NULL,
			args_hash varchar(64) NOT NULL,
			scheduled_time datetime NOT NULL,
			executed_time datetime DEFAULT NULL,
			duration_ms int(10) unsigned DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			error_message text DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY hook_name (hook_name),
			KEY status (status)
		) $charset_collate;";

		// 2. PHP Error log
		$table_error_log = $wpdb->prefix . 'clsm_error_log';
		$sql_error_log   = "CREATE TABLE $table_error_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(20) NOT NULL,
			message text NOT NULL,
			file varchar(500) NOT NULL,
			line int(10) unsigned NOT NULL,
			source_component varchar(191) NOT NULL,
			stack_trace longtext DEFAULT NULL,
			occurrence_count int(10) unsigned DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY level (level),
			KEY source_component (source_component)
		) $charset_collate;";

		// 3. User Activity log
		$table_activity_log = $wpdb->prefix . 'clsm_activity_log';
		$sql_activity_log   = "CREATE TABLE $table_activity_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_type varchar(60) NOT NULL,
			user_id bigint(20) unsigned DEFAULT NULL,
			target_user_id bigint(20) unsigned DEFAULT NULL,
			ip_address varchar(45) DEFAULT NULL,
			user_agent varchar(255) DEFAULT NULL,
			description text NOT NULL,
			meta longtext DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_type (event_type),
			KEY created_at (created_at)
		) $charset_collate;";

		// 4. Alert log
		$table_alert_log = $wpdb->prefix . 'clsm_alert_log';
		$sql_alert_log   = "CREATE TABLE $table_alert_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			channel varchar(30) NOT NULL,
			event_type varchar(60) NOT NULL,
			payload longtext NOT NULL,
			status varchar(20) NOT NULL,
			response_summary text DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY channel (channel),
			KEY event_type (event_type)
		) $charset_collate;";

		dbDelta( $sql_cron_log );
		dbDelta( $sql_error_log );
		dbDelta( $sql_activity_log );
		dbDelta( $sql_alert_log );

		update_option( 'clsm_db_version', self::DB_VERSION );
	}

	/**
	 * Check if database updates are needed.
	 */
	public static function check_upgrade() {
		$installed_version = get_option( 'clsm_db_version' );
		if ( $installed_version !== self::DB_VERSION ) {
			self::create_tables();
		}
	}
}



