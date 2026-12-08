<?php

namespace Neuroon\Connector\Store;

defined( 'ABSPATH' ) || exit;

final class Schema {
	public const VERSION = '2';

	private const RETRY_GUARD   = 'nrn_connector_schema_retry';
	private const RETRY_SECONDS = 3600;

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'nrn_pending_facts';
	}

	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  shop_id VARCHAR(255) NOT NULL,
  type VARCHAR(40) NOT NULL,
  ref VARCHAR(100) NOT NULL,
  payload LONGTEXT NOT NULL,
  snapshot LONGTEXT NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  state VARCHAR(12) NOT NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  held_since DATETIME NULL,
  expires_at DATETIME NULL,
  reason VARCHAR(120) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY state_type_id (state, type, id),
  KEY type_ref_shop (type, ref, shop_id(191))
) {$charset};";
		dbDelta( $sql );
		return self::exists();
	}

	public static function exists(): bool {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- existence check of the connector's own table
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	public static function maybe_install(): void {
		if ( version_compare( (string) get_option( 'nrn_connector_db_version', '0' ), self::VERSION, '>=' ) ) {
			return;
		}
		if ( false !== get_transient( self::RETRY_GUARD ) ) {
			return;
		}
		if ( self::install() ) {
			update_option( 'nrn_connector_db_version', self::VERSION, false );
			return;
		}
		set_transient( self::RETRY_GUARD, 1, self::RETRY_SECONDS );
	}

	public static function drop(): void {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name from the WordPress prefix
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
}
