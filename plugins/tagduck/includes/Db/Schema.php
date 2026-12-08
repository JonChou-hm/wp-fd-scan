<?php
/**
 * Table schemas (jobs, imports, import items): versioned install / upgrade / drop.
 *
 * @package TagDuck
 */

namespace TagDuck\Db;

use TagDuck\Options;

defined( 'ABSPATH' ) || exit;

/**
 * `{$wpdb->prefix}tagduck_jobs` (metadata-only queue), `tagduck_imports` and `tagduck_import_items`
 * (the Import screen); one set of tables per site on multisite.
 */
class Schema {

	/**
	 * Bump when the CREATE TABLE statement changes (dbDelta migrates in place), or when an update must run once per
	 * site. 4 (plugin 1.0.1): forget a `site_mismatch` rejection recorded while the site address followed the
	 * language of a translation plugin.
	 */
	public const DB_VERSION = '4';

	public const TABLE_SUFFIX = 'tagduck_jobs';

	public const IMPORTS_SUFFIX = 'tagduck_imports';

	public const ITEMS_SUFFIX = 'tagduck_import_items';

	/**
	 * Full table name for the current site.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Imports table name for the current site.
	 *
	 * @return string
	 */
	public static function imports_table(): string {
		global $wpdb;

		return $wpdb->prefix . self::IMPORTS_SUFFIX;
	}

	/**
	 * Import items table name for the current site.
	 *
	 * @return string
	 */
	public static function items_table(): string {
		global $wpdb;

		return $wpdb->prefix . self::ITEMS_SUFFIX;
	}

	/**
	 * CREATE TABLE statements of the Import screen in dbDelta format.
	 *
	 * `imports`: one row per import (= one remote `full` job). `import_items`: one row per photo, its
	 * `id` is the `clientRef` sent to TagDuck. The columns after `keywords` are filled when the photo is
	 * added to the Media Library (M4b); they live here from the start so that step needs no schema change.
	 *
	 * @return list<string>
	 */
	public static function import_sql(): array {
		global $wpdb;

		$imports = self::imports_table();
		$items   = self::items_table();
		$charset = $wpdb->get_charset_collate();

		return array(
			"CREATE TABLE {$imports} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  remote_job_id varchar(64) DEFAULT NULL,
  status varchar(20) NOT NULL,
  settings longtext NOT NULL,
  item_count int(10) unsigned NOT NULL DEFAULT 0,
  uploaded_count int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  submitted_at datetime DEFAULT NULL,
  last_activity_at datetime NOT NULL,
  last_progress_at datetime DEFAULT NULL,
  next_poll_at datetime DEFAULT NULL,
  failures int(10) unsigned NOT NULL DEFAULT 0,
  last_error varchar(100) DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY user_status (user_id,status),
  KEY status_next_poll (status,next_poll_at)
) {$charset};",
			"CREATE TABLE {$items} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  import_id bigint(20) unsigned NOT NULL,
  original_name varchar(255) NOT NULL,
  size bigint(20) unsigned NOT NULL DEFAULT 0,
  mime varchar(100) NOT NULL DEFAULT '',
  per_image_context text DEFAULT NULL,
  remote_image_id varchar(64) DEFAULT NULL,
  status varchar(20) NOT NULL,
  error_code varchar(60) DEFAULT NULL,
  error_message varchar(255) DEFAULT NULL,
  final_filename varchar(190) DEFAULT NULL,
  description text DEFAULT NULL,
  keywords text DEFAULT NULL,
  latitude decimal(10,7) DEFAULT NULL,
  longitude decimal(10,7) DEFAULT NULL,
  edited tinyint(1) unsigned NOT NULL DEFAULT 0,
  attachment_id bigint(20) unsigned DEFAULT NULL,
  added_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY import_id (import_id,status)
) {$charset};",
		);
	}

	/**
	 * Every CREATE TABLE statement of the plugin.
	 *
	 * @return list<string>
	 */
	public static function all_sql(): array {
		return array_merge( array( self::create_sql() ), self::import_sql() );
	}

	/**
	 * CREATE TABLE statement of the jobs table in dbDelta format.
	 *
	 * @return string
	 */
	public static function create_sql(): string {
		global $wpdb;

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  remote_job_id varchar(64) DEFAULT NULL,
  mode varchar(20) NOT NULL,
  status varchar(20) NOT NULL,
  request_hash char(64) NOT NULL,
  context text NOT NULL,
  keywords text NOT NULL,
  language varchar(20) NOT NULL,
  image_count int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  submitted_at datetime DEFAULT NULL,
  last_progress_at datetime DEFAULT NULL,
  next_poll_at datetime DEFAULT NULL,
  failures int(10) unsigned NOT NULL DEFAULT 0,
  reuploads int(10) unsigned NOT NULL DEFAULT 0,
  last_error text DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY remote_job_id (remote_job_id),
  KEY status_next_poll (status,next_poll_at)
) {$charset};";
	}

	/**
	 * Creates or upgrades the table of the current site and records the version.
	 *
	 * @return void
	 */
	public static function install(): void {
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		dbDelta( self::all_sql() );
		update_option( Options::DB_VERSION, self::DB_VERSION, true );
	}

	/**
	 * Installs / upgrades only when the stored version differs.
	 *
	 * @return bool Whether an install ran.
	 */
	public static function upgrade_if_needed(): bool {
		$stored = (string) get_option( Options::DB_VERSION, '' );
		if ( self::DB_VERSION === $stored ) {
			return false;
		}
		self::install();

		// Update from before 1.0.1: the next request tells whether the key really belongs to another site.
		if ( '' !== $stored && version_compare( $stored, '4', '<' ) && 'site_mismatch' === get_option( Options::KEY_REJECTED, '' ) ) {
			delete_option( Options::KEY_REJECTED );
		}

		return true;
	}

	/**
	 * Drops the table of the current site and forgets the version.
	 *
	 * @return void
	 */
	public static function drop(): void {
		global $wpdb;

		foreach ( array( self::table(), self::imports_table(), self::items_table() ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are built from $wpdb->prefix and constants; DDL cannot be prepared.
		}
		delete_option( Options::DB_VERSION );
	}
}
