<?php
/**
 * Custom database tables for deals (replaces slow post-meta storage).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades plugin tables via dbDelta.
 */
class WPEXT_Dealpulse_DB_Installer {

	const DB_VERSION_OPTION = 'wpext_dealpulse_db_version';
	const DB_VERSION        = '1.3.0';

	/**
	 * Summary.
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$prefix  = $wpdb->prefix;

		$deals    = $prefix . 'wpext_dealpulse_deals';
		$counters     = $prefix . 'wpext_dealpulse_deal_counters';
		$settings     = $prefix . 'wpext_dealpulse_plugin_settings';
		$translations = $prefix . 'wpext_dealpulse_deal_translations';

		$sql = "CREATE TABLE {$deals} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'inactive',
			priority int(11) NOT NULL DEFAULT 10,
			deal_type varchar(32) NOT NULL DEFAULT 'one_time',
			deal_event varchar(255) NOT NULL DEFAULT '',
			category varchar(100) NOT NULL DEFAULT '',
			start_at datetime DEFAULT NULL,
			end_at datetime DEFAULT NULL,
			settings longtext NOT NULL,
			rules longtext NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY priority (priority),
			KEY deal_type (deal_type),
			KEY start_at (start_at),
			KEY end_at (end_at)
		) {$charset};

		CREATE TABLE {$counters} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			deal_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			occurrence_key varchar(64) NOT NULL DEFAULT '',
			sold_units int(11) NOT NULL DEFAULT 0,
			stock_goal int(11) NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY deal_product_occurrence (deal_id, product_id, occurrence_key),
			KEY deal_id (deal_id),
			KEY product_id (product_id)
		) {$charset};

		CREATE TABLE {$settings} (
			option_key varchar(191) NOT NULL,
			option_value longtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (option_key)
		) {$charset};

		CREATE TABLE {$translations} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			deal_id bigint(20) unsigned NOT NULL,
			locale varchar(20) NOT NULL DEFAULT '',
			title varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'inactive',
			settings longtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY deal_locale (deal_id, locale),
			KEY locale (locale),
			KEY status (status),
			KEY deal_id (deal_id)
		) {$charset};";

		dbDelta( $sql );

		self::migrate_event_column();

		// Record the schema version only when every table exists, so a failed
		// install is retried on the next request instead of being skipped.
		if ( self::tables_exist() ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		}
	}

	/**
	 * Move data from the old `event` column (a reserved word in MySQL and
	 * MariaDB) to `deal_event`, then drop the old column.
	 *
	 * @return void
	 */
	private static function migrate_event_column() {
		global $wpdb;

		$table = self::deals_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check on the plugin table.
		$old = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'event' ) );
		if ( 'event' !== $old ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time migration of the plugin table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET deal_event = %i WHERE deal_event = %s', $table, 'event', '' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time migration of the plugin table.
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN %i', $table, 'event' ) );
	}

	/**
	 * Run incremental upgrades when version changes.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installed = get_option( self::DB_VERSION_OPTION, '0' );
		if ( version_compare( $installed, self::DB_VERSION, '>=' ) ) {
			return;
		}
		self::install();
	}

	/**
	 * Summary.
	 * @return string
	 */
	public static function deals_table() {
		global $wpdb;
		return $wpdb->prefix . 'wpext_dealpulse_deals';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public static function counters_table() {
		global $wpdb;
		return $wpdb->prefix . 'wpext_dealpulse_deal_counters';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public static function settings_table() {
		global $wpdb;
		return $wpdb->prefix . 'wpext_dealpulse_plugin_settings';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public static function translations_table() {
		global $wpdb;
		return $wpdb->prefix . 'wpext_dealpulse_deal_translations';
	}

	/**
	 * Required plugin tables.
	 *
	 * @return array<int, string>
	 */
	public static function required_tables() {
		return array(
			self::deals_table(),
			self::counters_table(),
			self::settings_table(),
			self::translations_table(),
		);
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function tables_exist() {
		return empty( self::get_missing_tables() );
	}

	/**
	 * Summary.
	 * @return array<int, string>
	 */
	public static function get_missing_tables() {
		global $wpdb;

		$missing = array();
		foreach ( self::required_tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $found !== $table ) {
				$missing[] = $table;
			}
		}

		return $missing;
	}
}
