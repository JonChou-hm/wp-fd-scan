<?php
/**
 * Database schema.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema management for the plugin's own tables; there is no core API for DDL, and cached results would defeat the point.

/**
 * Owns the four custom tables, their definitions and their introspection.
 *
 * Tables are created and migrated with dbDelta(), which means the definitions below
 * must follow its formatting rules: one column per line, two spaces after
 * `PRIMARY KEY`, `KEY` rather than `INDEX`, and lowercase types.
 *
 * dbDelta is forgiving about adding columns and unforgiving about changing indexes:
 * it compares definitions textually and will not rebuild an index whose meaning
 * changed but whose SQL did not. Anything beyond adding a column therefore goes
 * through {@see Migrations}, using the introspection helpers at the bottom of this
 * class.
 *
 * All datetime columns hold UTC. Indexed varchar lengths stay at or below 191
 * characters so the index fits utf8mb4 on older MySQL.
 */
final class Schema {

	/**
	 * Schema version. Bump whenever a definition below changes, and add a matching
	 * step to {@see Migrations}.
	 */
	public const DB_VERSION = '1.6.1';

	/**
	 * Option holding the installed schema version.
	 */
	public const OPTION_DB_VERSION = 'lbsf_db_version';

	/**
	 * Unprefixed table names.
	 */
	public const TABLE_CONNECTIONS = 'lbsf_connections';
	public const TABLE_FEEDS       = 'lbsf_feeds';
	public const TABLE_SUBMISSIONS = 'lbsf_submissions';
	public const TABLE_LOGS        = 'lbsf_logs';

	/**
	 * Fully qualified name of one table.
	 *
	 * @param string $table One of the TABLE_* constants.
	 * @return string
	 */
	public static function table( string $table ): string {
		global $wpdb;

		return $wpdb->prefix . $table;
	}

	/**
	 * All unprefixed table names.
	 *
	 * @return array<int, string>
	 */
	public static function get_tables(): array {
		return array(
			self::TABLE_CONNECTIONS,
			self::TABLE_FEEDS,
			self::TABLE_SUBMISSIONS,
			self::TABLE_LOGS,
		);
	}

	/**
	 * Create or update every table, then record the schema version.
	 *
	 * Safe to call repeatedly: dbDelta only issues the statements it needs. It does
	 * not drop columns or rebuild changed indexes, which is what {@see Migrations}
	 * is for.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( self::definitions( $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}

		update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );
	}

	/**
	 * Installed schema version, or an empty string when nothing is installed.
	 *
	 * @return string
	 */
	public static function installed_version(): string {
		$installed = get_option( self::OPTION_DB_VERSION );

		return is_string( $installed ) ? $installed : '';
	}

	/**
	 * Whether the installed schema is behind the code.
	 *
	 * @return bool
	 */
	public static function needs_upgrade(): bool {
		return version_compare( self::installed_version(), self::DB_VERSION, '<' );
	}

	/**
	 * Drop every table.
	 *
	 * Called from uninstall.php only, and only when the site has opted in to data
	 * deletion.
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		foreach ( self::get_tables() as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $table ) ) );
		}

		delete_option( self::OPTION_DB_VERSION );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param wpdb   $wpdb  Database handle.
	 * @param string $table Unprefixed table name.
	 * @return bool
	 */
	public static function table_exists( wpdb $wpdb, string $table ): bool {
		$name  = self::table( $table );
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );

		return is_string( $found ) && $found === $name;
	}

	/**
	 * Whether a column exists on a table.
	 *
	 * @param wpdb   $wpdb   Database handle.
	 * @param string $table  Unprefixed table name.
	 * @param string $column Column name.
	 * @return bool
	 */
	public static function column_exists( wpdb $wpdb, string $table, string $column ): bool {
		if ( ! self::table_exists( $wpdb, $table ) ) {
			return false;
		}

		$found = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', self::table( $table ), $column ),
			ARRAY_A
		);

		return is_array( $found ) && array() !== $found;
	}

	/**
	 * Whether an index exists on a table.
	 *
	 * @param wpdb   $wpdb  Database handle.
	 * @param string $table Unprefixed table name.
	 * @param string $index Index name.
	 * @return bool
	 */
	public static function index_exists( wpdb $wpdb, string $table, string $index ): bool {
		if ( ! self::table_exists( $wpdb, $table ) ) {
			return false;
		}

		$found = $wpdb->get_results(
			$wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', self::table( $table ), $index ),
			ARRAY_A
		);

		return is_array( $found ) && array() !== $found;
	}

	/**
	 * Table definitions, formatted for dbDelta().
	 *
	 * @param string $charset_collate Result of wpdb::get_charset_collate().
	 * @return array<string, string> Map of unprefixed table name to CREATE TABLE statement.
	 */
	private static function definitions( string $charset_collate ): array {
		$connections = self::table( self::TABLE_CONNECTIONS );
		$feeds       = self::table( self::TABLE_FEEDS );
		$submissions = self::table( self::TABLE_SUBMISSIONS );
		$logs        = self::table( self::TABLE_LOGS );

		$definitions = array();

		$definitions[ self::TABLE_CONNECTIONS ] = "CREATE TABLE {$connections} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	external_id char(36) NOT NULL DEFAULT '',
	label varchar(191) NOT NULL DEFAULT '',
	environment varchar(20) NOT NULL DEFAULT 'production',
	instance_url varchar(255) NOT NULL DEFAULT '',
	api_version varchar(10) NOT NULL DEFAULT '',
	auth_flow varchar(32) NOT NULL DEFAULT 'client_credentials',
	client_id text NULL,
	client_secret_enc text NULL,
	access_token_enc text NULL,
	refresh_token_enc text NULL,
	token_expires_at datetime NULL DEFAULT NULL,
	org_id varchar(32) NULL DEFAULT NULL,
	notify_email varchar(191) NULL DEFAULT NULL,
	app_type varchar(32) NOT NULL DEFAULT 'unknown',
	status varchar(20) NOT NULL DEFAULT 'unverified',
	key_source varchar(20) NOT NULL DEFAULT 'constant',
	key_fingerprint char(16) NULL DEFAULT NULL,
	last_verified_at datetime NULL DEFAULT NULL,
	created_at datetime NOT NULL,
	updated_at datetime NOT NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY external_id (external_id),
	KEY status (status),
	KEY environment (environment)
) {$charset_collate};";

		$definitions[ self::TABLE_FEEDS ] = "CREATE TABLE {$feeds} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	external_id char(36) NOT NULL DEFAULT '',
	name varchar(191) NOT NULL DEFAULT '',
	source varchar(32) NOT NULL DEFAULT '',
	source_form_id varchar(191) NOT NULL DEFAULT '',
	connection_external_id char(36) NULL DEFAULT NULL,
	transport varchar(32) NOT NULL DEFAULT 'rest',
	sobject varchar(100) NULL DEFAULT NULL,
	org_id varchar(32) NULL DEFAULT NULL,
	mapping longtext NOT NULL,
	conditions longtext NULL,
	options longtext NULL,
	is_active tinyint(1) NOT NULL DEFAULT 1,
	created_at datetime NOT NULL,
	updated_at datetime NOT NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY feed_external_id (external_id),
	KEY source_form (source, source_form_id),
	KEY is_active (is_active),
	KEY connection_external_id (connection_external_id)
) {$charset_collate};";

		$definitions[ self::TABLE_SUBMISSIONS ] = "CREATE TABLE {$submissions} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	uuid char(36) NOT NULL,
	feed_id bigint(20) unsigned NOT NULL,
	status varchar(20) NOT NULL DEFAULT 'pending',
	attempts smallint(5) unsigned NOT NULL DEFAULT 0,
	next_attempt_at datetime NULL DEFAULT NULL,
	payload_enc longtext NULL,
	response longtext NULL,
	sf_record_id varchar(20) NULL DEFAULT NULL,
	error_code varchar(64) NULL DEFAULT NULL,
	error_message text NULL,
	idempotency_key char(64) NOT NULL,
	subject_hash char(64) NULL DEFAULT NULL,
	subject_label_enc text NULL DEFAULT NULL,
	identity_key_version smallint(5) unsigned NOT NULL DEFAULT 1,
	created_at datetime NOT NULL,
	updated_at datetime NOT NULL,
	completed_at datetime NULL DEFAULT NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY uuid (uuid),
	UNIQUE KEY idempotency_key (idempotency_key),
	KEY status_next (status, next_attempt_at),
	KEY feed_id (feed_id),
	KEY subject_hash (subject_hash)
) {$charset_collate};";

		$definitions[ self::TABLE_LOGS ] = "CREATE TABLE {$logs} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	submission_id bigint(20) unsigned NULL DEFAULT NULL,
	level varchar(20) NOT NULL DEFAULT 'info',
	message text NOT NULL,
	context longtext NULL,
	created_at datetime NOT NULL,
	PRIMARY KEY  (id),
	KEY submission_id (submission_id),
	KEY created_at (created_at)
) {$charset_collate};";

		return $definitions;
	}
}
