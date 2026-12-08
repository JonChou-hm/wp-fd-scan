<?php
/**
 * Local structured log.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Writes and prunes the import log (custom table, created with dbDelta).
 *
 * Only structured fields are stored. Never pass API keys, signatures, headers or request bodies.
 */
final class Logger {

	/**
	 * Table name without the WordPress prefix.
	 */
	public const TABLE = 'knsrcv_logs';

	/**
	 * Daily cron hook that prunes old rows.
	 */
	public const PURGE_HOOK = 'knsrcv_purge_logs';

	/**
	 * Full table name for the current site.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Creates or updates the table. Idempotent.
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				level varchar(10) NOT NULL DEFAULT 'info',
				source_site varchar(64) NOT NULL DEFAULT '',
				central_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				local_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				request_id varchar(64) NOT NULL DEFAULT '',
				operation varchar(20) NOT NULL DEFAULT '',
				http_status smallint(5) unsigned NOT NULL DEFAULT 0,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT '',
				message text NOT NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY central_post_id (central_post_id),
				KEY request_id (request_id)
			) {$charset};"
		);
	}

	/**
	 * Writes one log row. Never throws: logging must not break an import.
	 *
	 * @param string               $level   info|warning|error.
	 * @param string               $message Human readable message (no secrets).
	 * @param array<string, mixed> $context Optional: source_site, central_post_id, local_post_id, request_id, operation, http_status, duration_ms, status.
	 * @return void
	 */
	public static function log( string $level, string $message, array $context = array() ): void {
		global $wpdb;

		$level = in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info';

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
			self::table(),
			array(
				'created_at'      => Utils::now_gmt(),
				'level'           => $level,
				'source_site'     => substr( (string) ( $context['source_site'] ?? '' ), 0, 64 ),
				'central_post_id' => absint( $context['central_post_id'] ?? 0 ),
				'local_post_id'   => absint( $context['local_post_id'] ?? 0 ),
				'request_id'      => substr( (string) ( $context['request_id'] ?? '' ), 0, 64 ),
				'operation'       => substr( (string) ( $context['operation'] ?? '' ), 0, 20 ),
				'http_status'     => absint( $context['http_status'] ?? 0 ),
				'duration_ms'     => absint( $context['duration_ms'] ?? 0 ),
				'status'          => substr( (string) ( $context['status'] ?? '' ), 0, 20 ),
				'message'         => substr( $message, 0, 2000 ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
	}

	/**
	 * Most recent rows, newest first.
	 *
	 * @param int $limit Max rows (capped at 200).
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 50 ): array {
		global $wpdb;

		$table = self::table();
		$limit = max( 1, min( 200, $limit ) );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; name is prefix + constant, never request data.
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One page of log rows, newest first, with the filters of SPEC §112 (source_site, status, operation, level, central_post_id, request_id, date range; 50 rows per page, SPEC §111).
	 *
	 * @param array<string, mixed> $filters  source_site, status, operation, level, central_post_id, request_id, date_from and date_to (YYYY-MM-DD, GMT).
	 * @param int                  $page     1-based page.
	 * @param int                  $per_page Page size (capped at 200).
	 * @return array{items: array<int, array<string, mixed>>, total: int, pages: int}
	 */
	public static function query( array $filters = array(), int $page = 1, int $per_page = 50 ): array {
		global $wpdb;

		$table    = self::table();
		$per_page = max( 1, min( 200, $per_page ) );
		$where    = array( '1=1' );
		$values   = array();

		foreach ( array( 'source_site', 'status', 'operation', 'level', 'request_id' ) as $column ) {
			if ( isset( $filters[ $column ] ) && '' !== (string) $filters[ $column ] ) {
				$where[]  = "{$column} = %s";
				$values[] = (string) $filters[ $column ];
			}
		}

		if ( ! empty( $filters['central_post_id'] ) ) {
			$where[]  = 'central_post_id = %d';
			$values[] = (int) $filters['central_post_id'];
		}

		if ( ! empty( $filters['date_from'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$values[] = $filters['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $filters['date_to'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$values[] = $filters['date_to'] . ' 23:59:59';
		}

		$clause = implode( ' AND ', $where );

		// The column names come from the fixed list above and every value is a placeholder.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$clause}";
		$total     = (int) $wpdb->get_var( $values ? $wpdb->prepare( $count_sql, $values ) : $count_sql );

		$rows_sql = "SELECT * FROM {$table} WHERE {$clause} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $values, array( $per_page, ( max( 1, $page ) - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'pages' => (int) max( 1, ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Deletes rows older than the configured retention. Cron callback.
	 *
	 * @return int Deleted rows.
	 */
	public static function purge(): int {
		global $wpdb;

		$days = (int) Settings::get( 'log_retention_days' );

		if ( $days <= 0 ) {
			return 0;
		}

		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		$deleted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; name is prefix + constant, never request data.
			$wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		return is_int( $deleted ) ? $deleted : 0;
	}
}
