<?php
/**
 * Database repository for COD verifications.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\COD;

use Revenuza\RevenueAutomation\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Class CODRepository
 */
class CODRepository {

	/**
	 * Get table name.
	 *
	 * @return string
	 */
	private static function table(): string {
		return Schema::get_table_name( 'cod_verifications' );
	}

	/**
	 * Create or update a COD verification record.
	 *
	 * @param array<string, mixed> $data COD record data.
	 * @return int Record ID.
	 */
	public function upsert( array $data ): int {
		global $wpdb;

		$now      = current_time( 'mysql' );
		$id       = absint( $data['id'] ?? 0 );
		$order_id = absint( $data['order_id'] ?? 0 );

		$existing = null;

		if ( $id > 0 ) {
			$existing = $this->find( $id );
		} elseif ( $order_id > 0 ) {
			$existing = $this->find_by_order_id( $order_id );
		}

		$record = array(
			'order_id'       => $order_id,
			'customer_id'    => ! empty( $data['customer_id'] ) ? absint( $data['customer_id'] ) : null,
			'phone'          => sanitize_text_field( (string) ( $data['phone'] ?? '' ) ),
			'status'         => sanitize_key( (string) ( $data['status'] ?? 'pending' ) ),
			'reminder_count' => absint( $data['reminder_count'] ?? 0 ),
			'updated_at'     => $now,
		);

		if ( isset( $data['token'] ) ) {
			$record['token'] = sanitize_text_field( (string) $data['token'] );
		}

		if ( isset( $data['verification_action'] ) ) {
			$record['verification_action'] = sanitize_key( (string) $data['verification_action'] );
		}

		if ( ! empty( $data['sent_at'] ) ) {
			$record['sent_at'] = sanitize_text_field( (string) $data['sent_at'] );
		}

		if ( ! empty( $data['responded_at'] ) ) {
			$record['responded_at'] = sanitize_text_field( (string) $data['responded_at'] );
		}

		if ( ! empty( $data['expires_at'] ) ) {
			$record['expires_at'] = sanitize_text_field( (string) $data['expires_at'] );
		}

		if ( $existing ) {
			$wpdb->update( self::table(), $record, array( 'id' => (int) $existing['id'] ) );
			return (int) $existing['id'];
		}

		$record['created_at'] = $now;
		$wpdb->insert( self::table(), $record );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Find record by ID.
	 *
	 * @param int $id Record ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_cod_verifications WHERE id = %d",
				$id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Find record by WooCommerce order ID.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string, mixed>|null
	 */
	public function find_by_order_id( int $order_id ): ?array {
		global $wpdb;

		if ( $order_id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_cod_verifications WHERE order_id = %d LIMIT 1",
				$order_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Find record by secure token.
	 *
	 * @param string $token Verification token.
	 * @return array<string, mixed>|null
	 */
	public function find_by_token( string $token ): ?array {
		global $wpdb;

		$token = sanitize_text_field( trim( $token ) );

		if ( '' === $token ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_cod_verifications WHERE token = %s LIMIT 1",
				$token
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Update status and metadata.
	 *
	 * @param int                  $id     Record ID.
	 * @param string               $status New status.
	 * @param array<string, mixed> $extra  Extra columns to update.
	 * @return bool
	 */
	public function update_status( int $id, string $status, array $extra = array() ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		$data = array_merge(
			$extra,
			array(
				'status'     => sanitize_key( $status ),
				'updated_at' => current_time( 'mysql' ),
			)
		);

		return false !== $wpdb->update( self::table(), $data, array( 'id' => $id ) );
	}

	/**
	 * Query records with pagination and filters.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;

		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$search   = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(order_id LIKE %s OR phone LIKE %s)';
			$params[] = $search;
			$params[] = $search;
		}

		$where_clause = implode( ' AND ', $where );
		$params[]     = $per_page;
		$params[]     = $offset;

		$sql = "SELECT * FROM {$wpdb->prefix}revenuza_cod_verifications WHERE {$where_clause} ORDER BY updated_at DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query string is constructed with table prefix and placeholders, with parameters bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count records for pagination.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return int
	 */
	public function count( array $args = array() ): int {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$search   = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(order_id LIKE %s OR phone LIKE %s)';
			$params[] = $search;
			$params[] = $search;
		}

		$where_clause = implode( ' AND ', $where );
		$sql          = "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_cod_verifications WHERE {$where_clause}";

		if ( empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query without parameters.
			return (int) $wpdb->get_var( $sql );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Parameterized query bound via prepare().
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) );
	}

	/**
	 * Mark unconfirmed verifications older than expires_at as expired.
	 *
	 * @return int Number of expired records.
	 */
	public function cleanup_expired(): int {
		global $wpdb;

		$now = current_time( 'mysql' );

		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}revenuza_cod_verifications SET status = 'expired', updated_at = %s WHERE status IN ('pending', 'verification_sent') AND expires_at IS NOT NULL AND expires_at <= %s",
				$now,
				$now
			)
		);

		return is_numeric( $result ) ? (int) $result : 0;
	}
}
