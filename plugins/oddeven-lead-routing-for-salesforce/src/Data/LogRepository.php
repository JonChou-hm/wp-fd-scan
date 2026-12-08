<?php
/**
 * Log storage.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables have no core API; log writes are append only and must not be cached.

/**
 * Reads and writes the logs table.
 *
 * Written through {@see \OddevenLeadRouting\Support\Logger}, which applies the minimum level
 * and redacts credential shaped context keys. Nothing here is a submission payload:
 * payloads live in the encrypted `payload_enc` column of the submissions table and
 * are off by default.
 */
final class LogRepository {

	/**
	 * WordPress database handle.
	 *
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb WordPress database handle.
	 */
	public function __construct( wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * Append one log line.
	 *
	 * Never throws and never returns an error: a failure to log must not break the
	 * operation being logged.
	 *
	 * @param string               $level         Log level.
	 * @param string               $message       Log message.
	 * @param array<string, mixed> $context       Structured metadata, already redacted.
	 * @param int|null             $submission_id Related submission, when there is one.
	 * @return int Inserted row id, or 0 when the write failed.
	 */
	public function insert( string $level, string $message, array $context = array(), ?int $submission_id = null ): int {
		$wpdb = $this->wpdb;

		$encoded = array() === $context ? null : wp_json_encode( $context );

		$data = array(
			'submission_id' => $submission_id,
			'level'         => $level,
			'message'       => $message,
			'context'       => is_string( $encoded ) ? $encoded : null,
			'created_at'    => gmdate( 'Y-m-d H:i:s' ),
		);

		$inserted = $wpdb->insert(
			Schema::table( Schema::TABLE_LOGS ),
			$data,
			ColumnFormats::for_columns( Schema::TABLE_LOGS, $data )
		);

		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Log lines for one submission, newest first.
	 *
	 * @param int $submission_id Submission id.
	 * @param int $limit         Maximum rows to return.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_for_submission( int $submission_id, int $limit = 100 ): array {
		return QueryBuilder::from( Schema::TABLE_LOGS )
			->where( 'submission_id', $submission_id )
			->order_by( 'id', QueryBuilder::DESC )
			->limit( $limit )
			->get_rows( $this->wpdb );
	}

	/**
	 * Recent log lines, newest first.
	 *
	 * @param array<string, mixed> $args Optional `level`, `limit` and `offset`.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_recent( array $args = array() ): array {
		$query = QueryBuilder::from( Schema::TABLE_LOGS );

		if ( isset( $args['level'] ) && is_string( $args['level'] ) && '' !== $args['level'] ) {
			$query->where( 'level', $args['level'] );
		}

		if ( isset( $args['submission_id'] ) && is_numeric( $args['submission_id'] ) ) {
			$query->where( 'submission_id', (int) $args['submission_id'] );
		}

		if ( isset( $args['since'] ) && is_string( $args['since'] ) && '' !== $args['since'] ) {
			$query->where( 'created_at', $args['since'], '>=' );
		}

		$query->order_by(
			isset( $args['orderby'] ) && is_string( $args['orderby'] ) ? $args['orderby'] : 'id',
			isset( $args['order'] ) && is_string( $args['order'] ) ? $args['order'] : QueryBuilder::DESC,
			'id'
		);

		$query->limit( isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? (int) $args['limit'] : 100 );
		$query->offset( isset( $args['offset'] ) && is_numeric( $args['offset'] ) ? (int) $args['offset'] : 0 );

		return $query->get_rows( $this->wpdb );
	}

	/**
	 * Number of stored log lines.
	 *
	 * @return int
	 */
	public function count(): int {
		return QueryBuilder::from( Schema::TABLE_LOGS )->count( $this->wpdb );
	}

	/**
	 * Delete log lines older than the retention window.
	 *
	 * @param string $before_utc Cut off as a UTC datetime string.
	 * @param int    $limit      Maximum rows per sweep, to keep the query bounded.
	 * @return int Number of rows deleted.
	 */
	public function purge_before( string $before_utc, int $limit = 1000 ): int {
		return QueryBuilder::from( Schema::TABLE_LOGS )
			->where( 'created_at', $before_utc, '<' )
			->limit( $limit )
			->delete( $this->wpdb );
	}

	/**
	 * Delete every log line for one submission.
	 *
	 * @param int $submission_id Submission id.
	 * @return int Number of rows deleted.
	 */
	public function delete_for_submission( int $submission_id ): int {
		$wpdb = $this->wpdb;

		$deleted = $wpdb->delete(
			Schema::table( Schema::TABLE_LOGS ),
			array( 'submission_id' => $submission_id ),
			array( '%d' )
		);

		return false === $deleted ? 0 : (int) $deleted;
	}
}
