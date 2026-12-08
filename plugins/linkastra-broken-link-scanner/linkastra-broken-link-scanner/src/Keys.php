<?php
/**
 * Central list of every option, transient, cron hook and table the plugin owns.
 *
 * Keeping these in one place guarantees deactivation and uninstall clean up
 * exactly what the plugin creates — nothing more, nothing less.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Names of persistent WordPress objects owned by the plugin.
 */
final class Keys {

	/** Prefix shared by every option, transient and table. */
	const PREFIX = 'linkastra_bls_';

	/** Installed database schema version (per site). */
	const OPTION_DB_VERSION = 'linkastra_bls_db_version';

	/** Plugin settings array. */
	const OPTION_SETTINGS = 'linkastra_bls_settings';

	/** Summary of the last background batch (Phase 8). */
	const OPTION_LAST_TICK = 'linkastra_bls_last_tick';

	/** Worker lease row (Phase 7). */
	const OPTION_LEASE = 'linkastra_bls_worker_lease';

	/** Recurring "start a scheduled scan" event (Phase 8). */
	const CRON_SCHEDULED_SCAN = 'linkastra_bls_scheduled_scan';

	/** Self-rescheduling "run the next batch" event (Phase 7/8). */
	const CRON_RUN_BATCH = 'linkastra_bls_run_batch';

	/** Daily retention clean-up event (Phase 2). */
	const CRON_RETENTION = 'linkastra_bls_retention_cleanup';

	/** One-off follow-up when a retention run hits its time budget. */
	const CRON_RETENTION_FOLLOW_UP = 'linkastra_bls_retention_follow_up';

	/**
	 * Table names without the WordPress prefix.
	 *
	 * @var string[]
	 */
	const TABLES = array( 'linkastra_bls_urls', 'linkastra_bls_links', 'linkastra_bls_jobs' );

	/**
	 * Every option the plugin may create.
	 *
	 * @return string[]
	 */
	public static function options() {
		return array( self::OPTION_DB_VERSION, self::OPTION_SETTINGS, self::OPTION_LAST_TICK, self::OPTION_LEASE );
	}

	/**
	 * Every cron hook the plugin may schedule.
	 *
	 * @return string[]
	 */
	public static function cron_hooks() {
		return array( self::CRON_SCHEDULED_SCAN, self::CRON_RUN_BATCH, self::CRON_RETENTION, self::CRON_RETENTION_FOLLOW_UP );
	}

	/**
	 * Fully prefixed table names for the current site.
	 *
	 * @param object $wpdb WordPress database object (uses its `prefix`).
	 * @return string[]
	 */
	public static function table_names( $wpdb ) {
		$names = array();

		foreach ( self::TABLES as $table ) {
			$names[] = $wpdb->prefix . $table;
		}

		return $names;
	}
}
