<?php
/**
 * The print queue. A job moves pending → printing (being sent) → sent or failed;
 * waiting jobs can be cancelled.
 * "sent" (shown as "Emailed to printer") means the email was handed to the mail server, not that it was printed.
 * Payloads are stored as UTF-8 text and converted to the printer encoding when fetched.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Storage;

defined( 'ABSPATH' ) || exit;

final class Jobs {

	public const STATUSES = array( 'pending', 'printing', 'sent', 'failed', 'cancelled' );

	public const SOURCES = array( 'auto', 'reprint', 'test' );

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'flowvia_auto_print_packing_slips_jobs';
	}

	public static function insert( int $printer_id, int $order_id, string $source, string $payload ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'printer_id' => $printer_id,
				'printer_name' => (string) ( Printers::get( $printer_id )['name'] ?? '' ),
				'order_id'   => $order_id,
				'source'     => in_array( $source, self::SOURCES, true ) ? $source : 'reprint',
				'status'     => 'pending',
				'payload'    => $payload,
				'user_id'    => get_current_user_id(),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? self::normalize( $row ) : null;
	}


	/** @return int[] IDs of the printer's waiting jobs, oldest first. */
	public static function pending_ids( int $printer_id ): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE printer_id = %d AND status = 'pending' ORDER BY id ASC LIMIT 100", self::table(), $printer_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Read fresh while the caller holds the per-order lock. Caching this existence check
	 * could allow stale reads to enqueue duplicate packing slips across workers.
	 */
	public static function has_auto_job( int $printer_id, int $order_id ): bool {
		global $wpdb;
		// Custom queue table, read fresh while the caller holds the per-order lock (see above).
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE printer_id = %d AND order_id = %d AND source = 'auto' AND status <> 'cancelled' LIMIT 1", self::table(), $printer_id, $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Atomically claim a waiting job. Only one background worker can succeed. */
	public static function claim( int $id ): bool {
		global $wpdb;
		return 1 === $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic claim on the plugin's own queue table; must not be cached.
			$wpdb->prepare(
				"UPDATE %i SET status = 'printing', sent_at = %s WHERE id = %d AND status = 'pending'",
				self::table(), current_time( 'mysql', true ), $id
			)
		);
	}

	/** @param array<string, mixed> $fields */
	public static function update( int $id, array $fields ): void {
		global $wpdb;
		$wpdb->update( self::table(), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}


	/**
	 * @param array{status?: string, printer_id?: int, order_id?: int} $filters
	 * @return array{jobs: array<int, array<string, mixed>>, total: int}
	 */
	public static function search( array $filters, int $per_page = 25, int $page = 1 ): array {
		global $wpdb;
		// Each filter is either applied, or matches every row ("" = any status, 0 = any printer / order).
		$status     = ! empty( $filters['status'] ) && in_array( $filters['status'], self::STATUSES, true ) ? $filters['status'] : '';
		$printer_id = (int) ( $filters['printer_id'] ?? 0 );
		$order_id   = (int) ( $filters['order_id'] ?? 0 );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i j WHERE (%s = '' OR j.status = %s) AND (%d = 0 OR j.printer_id = %d) AND (%d = 0 OR j.order_id = %d)",
				self::table(),
				$status,
				$status,
				$printer_id,
				$printer_id,
				$order_id,
				$order_id
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT j.id, j.printer_id, j.order_id, j.source, j.status, j.error, j.user_id, j.created_at, j.sent_at, j.printed_at, j.printer_name FROM %i j WHERE (%s = '' OR j.status = %s) AND (%d = 0 OR j.printer_id = %d) AND (%d = 0 OR j.order_id = %d) ORDER BY j.id DESC LIMIT %d OFFSET %d",
				self::table(),
				$status,
				$status,
				$printer_id,
				$printer_id,
				$order_id,
				$order_id,
				$per_page,
				max( 0, ( $page - 1 ) * $per_page )
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'jobs'  => array_map( array( self::class, 'normalize' ), $rows ?: array() ),
			'total' => $total,
		);
	}

	/** @return array<string, int> Number of jobs per status (+ "today": sent since midnight, site time). */
	public static function counts(): array {
		global $wpdb;
		$counts = array_fill_keys( self::STATUSES, 0 );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', self::table() ), ARRAY_A ) ?: array() as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$counts[ $row['status'] ] = (int) $row['n'];
		}
		$midnight        = get_gmt_from_date( wp_date( 'Y-m-d 00:00:00' ) );
		$counts['today'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'sent' AND printed_at >= %s", self::table(), $midnight ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $counts;
	}

	/** @return array<int, int> printer_id => pending jobs */
	public static function pending_per_printer(): array {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT printer_id, COUNT(*) AS n FROM %i WHERE status = 'pending' GROUP BY printer_id", self::table() ), ARRAY_A ) ?: array() as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$out[ (int) $row['printer_id'] ] = (int) $row['n'];
		}
		return $out;
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function delete_for_printer( int $printer_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'printer_id' => $printer_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Deletes finished jobs (sent, failed, cancelled) older than $days; 0 = all finished jobs. */
	public static function purge( int $days = 0 ): int {
		global $wpdb;
		$before = gmdate( 'Y-m-d H:i:s', time() - max( 0, $days ) * DAY_IN_SECONDS );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('sent','failed','cancelled') AND created_at < %s", self::table(), $before ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** @param array<string, mixed> $row */
	private static function normalize( array $row ): array {
		if ( empty( $row['printer_name'] ) ) {
			$row['printer_name'] = __( 'Historical printer name unavailable', 'flowvia-auto-print-packing-slips' );
		}
		foreach ( array( 'id', 'printer_id', 'order_id', 'user_id' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		foreach ( array( 'created_at', 'sent_at', 'printed_at' ) as $key ) {
			$row[ $key . '_ts' ] = ! empty( $row[ $key ] ) ? (int) strtotime( $row[ $key ] . ' UTC' ) : 0;
		}
		return $row;
	}
}
