<?php
/**
 * Normalized Database Schema for Salla & Zid Migration Batches, Entity Mapping, Redirects & Logs.
 *
 * @package NaqlaSallaZid\Core
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Database {

	/**
	 * Return prefixed full table name.
	 */
	public static function table( string $slug ): string {
		global $wpdb;

		$allowed = array(
			'batches'    => 'naqla_sz_batches',
			'entity_map' => 'naqla_sz_entity_map',
			'redirects'  => 'naqla_sz_redirects',
			'logs'       => 'naqla_sz_logs',
		);

		$suffix = $allowed[ $slug ] ?? 'naqla_sz_' . sanitize_key( $slug );
		return $wpdb->prefix . $suffix;
	}

	/**
	 * Install or upgrade database tables using dbDelta.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		foreach ( self::get_table_schemas( $charset_collate ) as $sql ) {
			dbDelta( $sql );
		}

		update_option( 'naqla_sz_db_version', NAQLA_SZ_DB_VERSION, false );
	}

	/**
	 * Upgrade tables if version changed.
	 */
	public static function maybe_upgrade(): void {
		if ( NAQLA_SZ_DB_VERSION !== (string) get_option( 'naqla_sz_db_version', '' ) ) {
			self::install();
		}
	}

	/**
	 * Return CREATE TABLE statements (also testable standalone).
	 *
	 * @return array<string, string>
	 */
	public static function get_table_schemas( string $charset_collate = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' ): array {
		$t_batches   = self::table( 'batches' );
		$t_map       = self::table( 'entity_map' );
		$t_redirects = self::table( 'redirects' );
		$t_logs      = self::table( 'logs' );

		return array(
			'batches'    => "CREATE TABLE {$t_batches} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				batch_key VARCHAR(64) NOT NULL,
				platform VARCHAR(20) NOT NULL DEFAULT 'salla',
				entity_type VARCHAR(32) NOT NULL DEFAULT 'products',
				source_file VARCHAR(255) NOT NULL DEFAULT '',
				is_dry_run TINYINT(1) NOT NULL DEFAULT 0,
				status VARCHAR(20) NOT NULL DEFAULT 'running',
				total_items INT UNSIGNED NOT NULL DEFAULT 0,
				processed_items INT UNSIGNED NOT NULL DEFAULT 0,
				created_count INT UNSIGNED NOT NULL DEFAULT 0,
				updated_count INT UNSIGNED NOT NULL DEFAULT 0,
				skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
				failed_count INT UNSIGNED NOT NULL DEFAULT 0,
				started_at DATETIME NOT NULL,
				finished_at DATETIME NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY batch_key (batch_key),
				KEY platform_idx (platform),
				KEY status_idx (status)
			) {$charset_collate};",

			'entity_map' => "CREATE TABLE {$t_map} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				platform VARCHAR(20) NOT NULL DEFAULT 'salla',
				entity_type VARCHAR(32) NOT NULL,
				remote_key VARCHAR(191) NOT NULL,
				wc_id BIGINT UNSIGNED NOT NULL,
				batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				imported_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY platform_entity_key (platform, entity_type, remote_key(120)),
				KEY wc_id_idx (wc_id),
				KEY batch_id_idx (batch_id)
			) {$charset_collate};",

			'redirects'  => "CREATE TABLE {$t_redirects} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				platform VARCHAR(20) NOT NULL DEFAULT 'salla',
				source_path VARCHAR(512) NOT NULL,
				target_url VARCHAR(512) NOT NULL,
				status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
				entity_type VARCHAR(32) NOT NULL DEFAULT 'product',
				wc_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY source_path_idx (source_path(191)),
				KEY active_idx (is_active)
			) {$charset_collate};",

			'logs'       => "CREATE TABLE {$t_logs} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				platform VARCHAR(20) NOT NULL DEFAULT 'salla',
				level VARCHAR(16) NOT NULL DEFAULT 'info',
				entity_type VARCHAR(32) NOT NULL DEFAULT 'system',
				message TEXT NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY batch_idx (batch_id),
				KEY level_idx (level)
			) {$charset_collate};",
		);
	}

	/**
	 * Append a diagnostic log line.
	 */
	public static function log( string $message, string $level = 'info', int $batch_id = 0, string $platform = 'salla', string $entity_type = 'system' ): void {
		global $wpdb;

		if ( ! in_array( $level, array( 'info', 'success', 'warning', 'error' ), true ) ) {
			$level = 'info';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			self::table( 'logs' ),
			array(
				'batch_id'    => $batch_id,
				'platform'    => sanitize_key( $platform ),
				'level'       => $level,
				'entity_type' => sanitize_key( $entity_type ),
				'message'     => sanitize_text_field( $message ),
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Dashboard KPI summary counters.
	 *
	 * @return array<string, int>
	 */
	public static function get_stats(): array {
		global $wpdb;

		$t_map       = self::table( 'entity_map' );
		$t_redirects = self::table( 'redirects' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$products = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entity_type = %s', $t_map, 'product' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$variations = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entity_type = %s', $t_map, 'variation' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$salla_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE platform = %s AND entity_type = %s', $t_map, 'salla', 'product' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zid_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE platform = %s AND entity_type = %s', $t_map, 'zid', 'product' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orders = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entity_type = %s', $t_map, 'order' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$customers = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entity_type = %s', $t_map, 'customer' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$coupons = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entity_type = %s', $t_map, 'coupon' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$redirects = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE is_active = 1', $t_redirects ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$redirect_hits = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(hits), 0) FROM %i', $t_redirects ) );

		return array(
			'products'      => $products,
			'variations'    => $variations,
			'salla_count'   => $salla_count,
			'zid_count'     => $zid_count,
			'orders'        => $orders,
			'customers'     => $customers,
			'coupons'       => $coupons,
			'redirects'     => $redirects,
			'redirect_hits' => $redirect_hits,
		);
	}

	/**
	 * Lookup previously mapped WooCommerce ID.
	 */
	public static function find_mapped_wc_id( string $platform, string $entity_type, string $remote_key ): int {
		global $wpdb;

		if ( '' === $remote_key ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$val = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT wc_id FROM %i WHERE platform = %s AND entity_type = %s AND remote_key = %s LIMIT 1',
				self::table( 'entity_map' ),
				$platform,
				$entity_type,
				substr( $remote_key, 0, 191 )
			)
		);

		return $val ? (int) $val : 0;
	}

	/**
	 * Upsert mapping record.
	 */
	public static function upsert_mapping( string $platform, string $entity_type, string $remote_key, int $wc_id, int $batch_id = 0 ): void {
		global $wpdb;

		$platform   = sanitize_key( $platform );
		$entity     = sanitize_key( $entity_type );
		$clean_key  = sanitize_text_field( substr( $remote_key, 0, 191 ) );
		$existing   = self::find_mapped_wc_id( $platform, $entity, $clean_key );

		$data = array(
			'platform'    => $platform,
			'entity_type' => $entity,
			'remote_key'  => $clean_key,
			'wc_id'       => $wc_id,
			'batch_id'    => $batch_id,
			'imported_at' => current_time( 'mysql', true ),
		);

		if ( $existing > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				self::table( 'entity_map' ),
				$data,
				array(
					'platform'    => $platform,
					'entity_type' => $entity,
					'remote_key'  => $clean_key,
				),
				array( '%s', '%s', '%s', '%d', '%d', '%s' ),
				array( '%s', '%s', '%s' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				self::table( 'entity_map' ),
				$data,
				array( '%s', '%s', '%s', '%d', '%d', '%s' )
			);
		}
	}
}
