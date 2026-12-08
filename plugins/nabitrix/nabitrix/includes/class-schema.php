<?php
/**
 * Custom table schema, install and versioned upgrades.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the two aggregate tables. Counts only, no personal data.
 */
final class Schema {

	/**
	 * Current schema version. Bump when the table definitions change.
	 */
	const DB_VERSION = '1';

	/**
	 * Option that stores the installed schema version.
	 */
	const VERSION_OPTION = 'nabitrix_db_version';

	/**
	 * Bot hits table name.
	 *
	 * @return string
	 */
	public static function bot_hits_table() {
		global $wpdb;
		return $wpdb->prefix . 'nabitrix_bot_hits';
	}

	/**
	 * Referrals table name.
	 *
	 * @return string
	 */
	public static function referrals_table() {
		global $wpdb;
		return $wpdb->prefix . 'nabitrix_referrals';
	}

	/**
	 * Creates or updates both tables with dbDelta and records the version.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$bots    = self::bot_hits_table();
		$refs    = self::referrals_table();

		dbDelta(
			"CREATE TABLE {$bots} (
  hit_date date NOT NULL,
  bot_id varchar(40) NOT NULL,
  url_hash char(32) NOT NULL,
  path varchar(255) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (hit_date,bot_id,url_hash),
  KEY bot_date (bot_id,hit_date)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$refs} (
  hit_date date NOT NULL,
  source_id varchar(40) NOT NULL,
  match_type varchar(10) NOT NULL,
  url_hash char(32) NOT NULL,
  path varchar(255) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (hit_date,source_id,match_type,url_hash),
  KEY source_date (source_id,hit_date)
) {$charset};"
		);

		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Runs install() when the stored schema version is not the current one.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Drops both tables. Only for uninstall.
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;

		// Table names are built from $wpdb->prefix plus constants, never from input.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( 'DROP TABLE IF EXISTS `' . self::bot_hits_table() . '`' );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . self::referrals_table() . '`' );
		// phpcs:enable
	}
}
