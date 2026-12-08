<?php
/**
 * Creates, upgrades and drops the plugin's custom tables.
 *
 * WordPress' dbDelta() adds new tables, columns and indexes; migrate() performs the
 * steps dbDelta() cannot (dropping obsolete indexes). Upgrades are keyed on
 * DB_VERSION, stored per site in the linkastra_bls_db_version option.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Database;

use Linkastra\BrokenLinkScanner\Keys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versioned schema installer for one site.
 */
final class Installer {

	/** Schema version. Bump whenever schema() changes. */
	const DB_VERSION = '5';

	/**
	 * WordPress database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb Database object; defaults to the global $wpdb.
	 */
	public function __construct( $wpdb = null ) {
		if ( null === $wpdb ) {
			$wpdb = $GLOBALS['wpdb'];
		}

		$this->wpdb = $wpdb;
	}

	/**
	 * CREATE TABLE statements in dbDelta() format for the current site.
	 *
	 * Follows dbDelta() formatting rules: one field per line, two spaces after
	 * PRIMARY KEY, KEY (not INDEX), no spaces inside index column lists.
	 *
	 * Design (ADR-006):
	 * - linkastra_bls_urls: one row per unique normalized URL, identified by a
	 *   SHA-256 hash (CHAR(64), unique). No index on the TEXT url itself.
	 * - linkastra_bls_links: one row per (job, post, URL); a new scan writes a new
	 *   set, so links removed from content disappear naturally and older jobs
	 *   can be purged by retention.
	 * - linkastra_bls_jobs: scan jobs with progress cursor and lease columns.
	 *
	 * @return string[]
	 */
	public function schema() {
		$wpdb    = $this->wpdb;
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		return array(
			"CREATE TABLE {$p}linkastra_bls_urls (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url_hash char(64) NOT NULL,
  url text NOT NULL,
  host varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'pending',
  http_code smallint(5) unsigned NOT NULL DEFAULT 0,
  final_url text NULL,
  error_code varchar(64) NOT NULL DEFAULT '',
  checked_method varchar(4) NOT NULL DEFAULT '',
  fail_count tinyint(3) unsigned NOT NULL DEFAULT 0,
  first_failed_at datetime NULL DEFAULT NULL,
  last_checked_at datetime NULL DEFAULT NULL,
  next_check_at datetime NULL DEFAULT NULL,
  ignored tinyint(1) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY status (status),
  KEY next_check_at (next_check_at),
  KEY host (host(191))
) {$charset};",
			"CREATE TABLE {$p}linkastra_bls_links (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  job_id bigint(20) unsigned NOT NULL DEFAULT 0,
  url_id bigint(20) unsigned NOT NULL,
  post_id bigint(20) unsigned NOT NULL,
  anchor_text varchar(255) NOT NULL DEFAULT '',
  context varchar(255) NOT NULL DEFAULT '',
  occurrences smallint(5) unsigned NOT NULL DEFAULT 1,
  source varchar(10) NOT NULL DEFAULT 'html',
  found_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY job_post_url (job_id,post_id,url_id),
  KEY url_job (url_id,job_id),
  KEY post_id (post_id)
) {$charset};",
			"CREATE TABLE {$p}linkastra_bls_jobs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  status varchar(20) NOT NULL DEFAULT 'queued',
  phase varchar(10) NOT NULL DEFAULT 'extract',
  source varchar(10) NOT NULL DEFAULT 'manual',
  created_at datetime NOT NULL,
  started_at datetime NULL DEFAULT NULL,
  finished_at datetime NULL DEFAULT NULL,
  updated_at datetime NULL DEFAULT NULL,
  cursor_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  posts_total int(10) unsigned NOT NULL DEFAULT 0,
  posts_scanned int(10) unsigned NOT NULL DEFAULT 0,
  urls_found int(10) unsigned NOT NULL DEFAULT 0,
  urls_checked int(10) unsigned NOT NULL DEFAULT 0,
  errors int(10) unsigned NOT NULL DEFAULT 0,
  error_code varchar(64) NOT NULL DEFAULT '',
  lease_owner varchar(64) NOT NULL DEFAULT '',
  lease_expires_at datetime NULL DEFAULT NULL,
  settings longtext NULL,
  summary longtext NULL,
  PRIMARY KEY  (id),
  KEY status (status)
) {$charset};",
		);
	}

	/**
	 * Create or upgrade tables, run version-specific migrations, and record
	 * the schema version.
	 *
	 * @return void
	 */
	public function install() {
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$from = (string) get_option( Keys::OPTION_DB_VERSION, '' );

		dbDelta( $this->schema() );

		$this->migrate( $from );

		// Autoloaded: maybe_upgrade() reads it on every request, so it must come from the alloptions cache.
		update_option( Keys::OPTION_DB_VERSION, self::DB_VERSION, true );
	}

	/**
	 * Steps dbDelta() cannot do on its own (it never drops columns or indexes).
	 *
	 * @param string $from Previously installed schema version ('' on fresh install).
	 * @return void
	 */
	private function migrate( $from ) {
		$wpdb = $this->wpdb;
		if ( '' === $from ) {
			return;
		}

		if ( version_compare( $from, '2', '<' ) ) {
			// v1 had KEY url_id (url_id); v2 replaces it with KEY url_job (url_id,job_id).
			$this->drop_index_if_exists( $wpdb->prefix . 'linkastra_bls_links', 'url_id' );
		}

		if ( version_compare( $from, '5', '<' ) ) {
			// v5 (plugin 1.0.0) checks links to the site's own address even on private networks.
			// Links skipped under the old rule would otherwise wait 30 days: make them due now.
			$urls = esc_sql( $wpdb->prefix . 'linkastra_bls_urls' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Internal table, one-time upgrade step.
			$wpdb->query( $wpdb->prepare( "UPDATE `{$urls}` SET next_check_at = %s WHERE status = 'skipped'", \Linkastra\BrokenLinkScanner\Jobs\JobManager::RECHECK_NOW ) );
		}
	}

	/**
	 * Drop an index if it exists. Identifiers are internal and validated.
	 *
	 * @param string $table Full table name.
	 * @param string $index Index name.
	 * @return void
	 */
	private function drop_index_if_exists( $table, $index ) {
		$wpdb = $this->wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $index ) ) {
			return;
		}

		$table = esc_sql( $table );
		$index = esc_sql( $index );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Validated internal identifier.
		$exists = $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM `{$table}` WHERE Key_name = %s", $index ) );

		if ( null !== $exists ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Validated internal identifiers; migration.
			$wpdb->query( "ALTER TABLE `{$table}` DROP INDEX `{$index}`" );
		}
	}

	/**
	 * Whether the stored schema version differs from the code's version.
	 *
	 * @return bool
	 */
	public function needs_upgrade() {
		return self::DB_VERSION !== (string) get_option( Keys::OPTION_DB_VERSION, '' );
	}

	/**
	 * Run install() only when the schema is out of date (e.g. after a plugin update,
	 * which does not fire the activation hook).
	 *
	 * @return bool True if an install/upgrade ran.
	 */
	public function maybe_upgrade() {
		if ( ! $this->needs_upgrade() ) {
			return false;
		}

		$this->install();

		return true;
	}

	/**
	 * Drop every plugin table for the current site.
	 *
	 * Table names come from Keys::TABLES plus $wpdb->prefix — never from user
	 * input — and identifiers cannot be bound with prepare(), so they are
	 * validated against a strict pattern before use.
	 *
	 * @return void
	 */
	public function drop_tables() {
		$wpdb = $this->wpdb;
		foreach ( Keys::table_names( $this->wpdb ) as $table ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
				continue;
			}

			$table = esc_sql( $table );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Validated internal identifier; schema change on uninstall.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
	}
}
