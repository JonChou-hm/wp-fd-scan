<?php
/**
 * Installation and database schema.
 *
 * @package Agency_Maintenance_Activity_Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles activation tasks.
 */
class AMAR_Install {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::migrate_legacy_data();
		self::create_tables();
		AMAR_Settings::maybe_set_defaults();
	}

	/**
	 * Migrate data from the previous plugin slug/prefix if present.
	 */
	private static function migrate_legacy_data() {
		global $wpdb;

		$legacy_settings = get_option( 'ascr_settings', false );
		if ( false !== $legacy_settings && false === get_option( 'amar_settings', false ) ) {
			update_option( 'amar_settings', $legacy_settings );
			delete_option( 'ascr_settings' );
		}

		$amar_legacy_table = $wpdb->prefix . 'ascr_events';
		$amar_new_table    = self::get_events_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$legacy_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $amar_legacy_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $amar_new_table ) );

		if ( $legacy_exists === $amar_legacy_table && $new_exists !== $amar_new_table ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "RENAME TABLE {$amar_legacy_table} TO {$amar_new_table}" );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
	}

	/**
	 * Create custom tables.
	 */
	public static function create_tables() {
		global $wpdb;

		$table_name      = self::get_events_table();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_type varchar(50) NOT NULL,
			object_type varchar(50) NOT NULL DEFAULT '',
			object_name varchar(191) NOT NULL DEFAULT '',
			object_slug varchar(191) NOT NULL DEFAULT '',
			old_version varchar(50) NOT NULL DEFAULT '',
			new_version varchar(50) NOT NULL DEFAULT '',
			notes text NOT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY event_type (event_type),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Get the events table name.
	 *
	 * @return string
	 */
	public static function get_events_table() {
		global $wpdb;

		return $wpdb->prefix . 'amar_events';
	}
}
