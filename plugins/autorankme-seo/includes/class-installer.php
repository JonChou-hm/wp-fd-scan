<?php
/**
 * Activation / deactivation hooks: create the jobs table, schedule cron.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Installer {

	const JOBS_TABLE = 'autorankme_jobs';

	public static function activate() {
		global $wpdb;

		$table   = $wpdb->prefix . self::JOBS_TABLE;
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			job_type VARCHAR(50) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'queued',
			payload LONGTEXT,
			result LONGTEXT,
			error_message TEXT,
			post_id BIGINT UNSIGNED,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY status (status),
			KEY post_id (post_id)
		) $charset;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		if ( ! wp_next_scheduled( 'autorankme_process_jobs' ) ) {
			wp_schedule_event( time(), 'every_minute', 'autorankme_process_jobs' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'autorankme_process_jobs' );
	}
}

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['every_minute'] = array(
			'interval' => 60,
			'display'  => __( 'Every Minute (AutoRankMe)', 'autorankme-seo' ),
		);
		return $schedules;
	}
);
