<?php
/**
 * Install, upgrade and uninstall lifecycle support.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Install;

use IaraNativeAISocialMediaAutoPoster\Queue\Repository;
use IaraNativeAISocialMediaAutoPoster\Queue\Worker;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Installer {
	const DB_VERSION = '1.0.0';
	const DB_OPTION  = 'inaismap_db_version';

	/** Activate plugin. */
	public static function activate() {
		self::install_schema();
		self::migrate_legacy_data();
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}
	}

	/** Deactivate cron tasks. */
	public static function deactivate() {
		wp_clear_scheduled_hook( Worker::CRON_HOOK );
		delete_transient( 'inaismap_cron_checked' );
	}

	/**
	 * Run schema migrations after plugin updates too, not only activation.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install_schema();
		}
		self::migrate_legacy_data();
	}

	/** Install/update queue table. */
	private static function install_schema() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = Repository::table_name();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			network varchar(24) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			next_attempt_gmt datetime NOT NULL,
			remote_id varchar(255) DEFAULT NULL,
			last_error text DEFAULT NULL,
			payload_hash char(64) NOT NULL,
			created_gmt datetime NOT NULL,
			updated_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY job_identity (post_id,network,payload_hash),
			KEY runnable (status,next_attempt_gmt),
			KEY post_id (post_id)
		) {$charset};";

		dbDelta( $sql );
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * One-time, non-destructive import for sites replacing the pre-approval Yara build.
	 * Copy options and per-post preferences without overwriting Iara data. Keep the
	 * old records for rollback; do not trigger another publication in the process.
	 *
	 * @return void
	 */
	private static function migrate_legacy_data() {
		global $wpdb;
		if ( '1' === get_option( 'inaismap_legacy_migrated' ) ) {
			return;
		}

		$legacy_settings    = get_option( 'ynaismap_settings', false );
		$legacy_connections = get_option( 'ynaismap_connections', false );
		if ( false !== $legacy_settings && false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, $legacy_settings, '', false );
		}
		if ( false !== $legacy_connections && false === get_option( 'inaismap_connections', false ) ) {
			add_option( 'inaismap_connections', $legacy_connections, '', false );
		}

		$old_table = $wpdb->prefix . 'ynaismap_jobs';
		$new_table = Repository::table_name();
		$found     = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check for the legacy plugin table during migration.
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old_table ) )
		);
		if ( $old_table === $found ) {
			$copy = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time import of the predecessor queue.
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (post_id,network,status,attempts,next_attempt_gmt,remote_id,last_error,payload_hash,created_gmt,updated_gmt) SELECT post_id,network,status,attempts,next_attempt_gmt,remote_id,last_error,payload_hash,created_gmt,updated_gmt FROM %i',
					$new_table,
					$old_table
				)
			);
			if ( false === $copy ) {
				return; 
			}
		}

		$legacy_meta = array(
			'_ynaismap_disable'                 => '_inaismap_disable',
			'_ynaismap_networks_override'       => '_inaismap_networks_override',
			'_ynaismap_networks'                => '_inaismap_networks',
			'_ynaismap_ai_image_hash'           => '_inaismap_ai_image_hash',
			'_ynaismap_ai_image_attachment_id'  => '_inaismap_ai_image_attachment_id',
			'_ynaismap_ai_copy_hash'            => '_inaismap_ai_copy_hash',
			'_ynaismap_ai_copy_text'            => '_inaismap_ai_copy_text',
		);
		foreach ( $legacy_meta as $before => $after ) {
			$copied = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time post metadata migration, retaining originals for rollback.
				$wpdb->prepare(
					'INSERT INTO %i (post_id,meta_key,meta_value) SELECT old.post_id,%s,old.meta_value FROM %i AS old WHERE old.meta_key=%s AND NOT EXISTS (SELECT 1 FROM %i AS newer WHERE newer.post_id=old.post_id AND newer.meta_key=%s)',
					$wpdb->postmeta,
					$after,
					$wpdb->postmeta,
					$before,
					$wpdb->postmeta,
					$after
				)
			);
			if ( false === $copied ) {
				return;
			}
		}
		update_option( 'inaismap_legacy_migrated', '1', false );
	}

	/**
	 * Ensure periodic recovery event.
	 *
	 * @return void
	 */
	public static function schedule_recovery() {
		if ( ! wp_next_scheduled( Worker::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'inaismap_five_minutes', Worker::CRON_HOOK );
		}
	}
}
