<?php
namespace Attic\Support;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public const VERSION_OPTION = 'attic_db_version';

	public static function init(): void {
		$installed = get_option( self::VERSION_OPTION, '0' );
		if ( \Attic\ATTIC_DB_VERSION !== (string) $installed ) {
			self::migrate();
			// Autoloaded deliberately: it is a short version string, and
			// every request needs to know cheaply whether our tables exist
			// before the usage tracker writes to them. Reading it from the
			// alloptions blob costs nothing; a dedicated query per request
			// would not.
			update_option( self::VERSION_OPTION, \Attic\ATTIC_DB_VERSION, true );
		}
	}

	/** Are Attic's tables present and current for this site? */
	public static function is_ready(): bool {
		return \Attic\ATTIC_DB_VERSION === (string) get_option( self::VERSION_OPTION, '0' );
	}

	private static function tables(): array {
		global $wpdb;
		$cs = $wpdb->get_charset_collate();

		return [
			"CREATE TABLE {$wpdb->prefix}attic_scans (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				started_at datetime NOT NULL,
				finished_at datetime NULL,
				status varchar(20) NOT NULL DEFAULT 'running',
				ruleset_version varchar(20) NOT NULL,
				wp_version varchar(20) NOT NULL,
				stats longtext NULL,
				PRIMARY KEY  (id),
				KEY status (status)
			) $cs",
			"CREATE TABLE {$wpdb->prefix}attic_findings (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				scan_id bigint unsigned NOT NULL,
				rule varchar(64) NOT NULL,
				target_type varchar(20) NOT NULL,
				target_key varchar(191) NOT NULL,
				size_bytes bigint unsigned NOT NULL DEFAULT 0,
				confidence varchar(10) NOT NULL DEFAULT 'review',
				attributed_slug varchar(191) NULL,
				attributed_state varchar(20) NOT NULL DEFAULT 'unknown',
				code_refs smallint unsigned NOT NULL DEFAULT 0,
				prefix_refs smallint unsigned NOT NULL DEFAULT 0,
				evidence longtext NULL,
				state varchar(20) NOT NULL DEFAULT 'open',
				fingerprint char(40) NOT NULL,
				first_seen_scan bigint unsigned NOT NULL DEFAULT 0,
				last_seen_scan bigint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY scan_fingerprint (scan_id, fingerprint),
				KEY rule (rule),
				KEY state_confidence (state, confidence)
			) $cs",
			"CREATE TABLE {$wpdb->prefix}attic_quarantine_batches (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				created_by bigint unsigned NOT NULL,
				note varchar(255) NULL,
				item_count int unsigned NOT NULL DEFAULT 0,
				restored_at datetime NULL,
				purge_after datetime NULL,
				PRIMARY KEY  (id)
			) $cs",
			"CREATE TABLE {$wpdb->prefix}attic_quarantine (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				batch_id bigint unsigned NOT NULL,
				target_type varchar(20) NOT NULL,
				target_key varchar(191) NOT NULL,
				payload longtext NULL,
				restore_hint longtext NULL,
				restored_at datetime NULL,
				PRIMARY KEY  (id),
				KEY batch_id (batch_id)
			) $cs",
			"CREATE TABLE {$wpdb->prefix}attic_usage (
				option_name varchar(191) NOT NULL,
				last_seen_at datetime NULL,
				seen_count bigint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (option_name)
			) $cs",
		];
	}

	private static function migrate(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		global $wpdb;
		foreach ( self::tables() as $sql ) {
			dbDelta( $sql );
		}
	}
}
