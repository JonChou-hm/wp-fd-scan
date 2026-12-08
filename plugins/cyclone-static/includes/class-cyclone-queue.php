<?php
defined( 'ABSPATH' ) || exit;

/**
 * Generation queue backed by a custom DB table.
 * Uses a transient mutex to prevent duplicate processing by concurrent cron runs.
 */
class Cyclone_Queue {

	const TABLE_SUFFIX  = 'cyclone_queue';
	const MUTEX_KEY     = 'cyclone_cron_running';
	const MUTEX_TTL     = 120; // seconds

	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	public static function create_table(): void {
		global $wpdb;
		$table   = self::get_table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id        bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url       varchar(2083)       NOT NULL,
			post_id   bigint(20) unsigned DEFAULT NULL,
			priority  tinyint(3) unsigned NOT NULL DEFAULT '5',
			added_at  datetime            NOT NULL,
			attempts  tinyint(3) unsigned NOT NULL DEFAULT '0',
			last_error text,
			status    varchar(20)         NOT NULL DEFAULT 'pending',
			PRIMARY KEY (id),
			UNIQUE KEY url (url(191)),
			KEY status_priority (status, priority, added_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	// All methods below operate on our own custom queue table ($wpdb->prefix . 'cyclone_queue').
	// Table names cannot pass through $wpdb->prepare() — that function only handles value placeholders.
	// The table name is always derived from $wpdb->prefix (trusted), never from user input.
	// Direct queries are required because there is no WordPress API equivalent for a custom queue table.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
	// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter

	public static function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::get_table_name() );
	}

	/**
	 * Add a URL to the queue. Deduplicates by URL.
	 * If already queued with lower priority, keeps lower (higher urgency) priority.
	 * If previously failed, resets it to pending.
	 */
	public static function enqueue( string $url, ?int $post_id = null, int $priority = 5 ): void {
		if ( ! Cyclone_License::can_cache_more() ) {
			return; // free tier limit reached
		}

		global $wpdb;
		$table = self::get_table_name();

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (url, post_id, priority, added_at, status)
				 VALUES (%s, %s, %d, NOW(), 'pending')
				 ON DUPLICATE KEY UPDATE
				   priority  = LEAST(priority, VALUES(priority)),
				   status    = IF(status = 'failed', 'pending', status),
				   added_at  = IF(status = 'failed', NOW(), added_at)",
				$url,
				$post_id,
				$priority
			)
		);
	}

	/**
	 * Claim a batch of pending items for processing.
	 */
	public static function dequeue_batch( int $n ): array {
		global $wpdb;
		$table = self::get_table_name();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, url, post_id FROM {$table}
				 WHERE status = 'pending'
				 ORDER BY priority ASC, added_at ASC
				 LIMIT %d",
				$n
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return [];
		}

		$ids          = array_column( $rows, 'id' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'processing' WHERE id IN ({$placeholders})", ...$ids ) );

		return $rows;
	}

	public static function mark_done( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::get_table_name(), [ 'id' => $id ], [ '%d' ] );
	}

	public static function mark_failed( int $id, string $error ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::get_table_name() . " SET status='failed', last_error=%s, attempts=attempts+1 WHERE id=%d",
				$error,
				$id
			)
		);
	}

	/**
	 * Reset failed items (up to 3 attempts) back to pending for retry.
	 */
	public static function requeue_failed(): void {
		global $wpdb;
		$table = self::get_table_name();
		$wpdb->query( "UPDATE {$table} SET status='pending' WHERE status='failed' AND attempts < 3" );
	}

	public static function count_pending(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::get_table_name() . " WHERE status IN ('pending','processing')" );
	}

	public static function count_failed(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::get_table_name() . " WHERE status = 'failed'" );
	}

	public static function get_failed( int $limit = 20 ): array {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::get_table_name() . " WHERE status='failed' ORDER BY added_at DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	public static function purge(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::get_table_name() );
	}

	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
	// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter

	public static function acquire_mutex(): bool {
		if ( get_transient( self::MUTEX_KEY ) ) {
			return false;
		}
		set_transient( self::MUTEX_KEY, 1, self::MUTEX_TTL );
		return true;
	}

	public static function release_mutex(): void {
		delete_transient( self::MUTEX_KEY );
	}
}
