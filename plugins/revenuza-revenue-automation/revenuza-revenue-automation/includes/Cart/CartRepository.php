<?php
/**
 * Database repository for abandoned carts.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Cart;

use Revenuza\RevenueAutomation\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Class CartRepository
 */
class CartRepository {

	/**
	 * Get the abandoned carts table name.
	 *
	 * @return string
	 */
	private static function table(): string {
		return Schema::get_table_name( 'abandoned_carts' );
	}

	/**
	 * Create or update an abandoned cart record.
	 *
	 * @param array<string, mixed> $data Cart data.
	 * @return int Cart ID.
	 */
	public function upsert( array $data ): int {
		global $wpdb;

		$now         = current_time( 'mysql' );
		$id          = absint( $data['id'] ?? 0 );
		$session_id  = sanitize_text_field( (string) ( $data['session_id'] ?? '' ) );
		$customer_id = ! empty( $data['customer_id'] ) ? absint( $data['customer_id'] ) : null;

		$existing = null;

		if ( $id > 0 ) {
			$existing = $this->find( $id );
		} elseif ( '' !== $session_id || null !== $customer_id ) {
			$existing = $this->find_by_session_or_customer( $session_id, $customer_id );
		}

		$record = array(
			'session_id'  => $session_id,
			'customer_id' => $customer_id,
			'email'       => sanitize_email( (string) ( $data['email'] ?? '' ) ),
			'phone'       => sanitize_text_field( (string) ( $data['phone'] ?? '' ) ),
			'cart_hash'   => sanitize_text_field( (string) ( $data['cart_hash'] ?? '' ) ),
			'cart_data'   => wp_json_encode( $data['cart_data'] ?? array() ),
			'cart_total'  => floatval( $data['cart_total'] ?? 0.0 ),
			'currency'    => sanitize_text_field( (string) ( $data['currency'] ?? '' ) ),
			'status'      => sanitize_key( (string) ( $data['status'] ?? 'active' ) ),
			'updated_at'  => $now,
		);

		if ( ! empty( $data['recovery_token'] ) ) {
			$record['recovery_token'] = sanitize_text_field( (string) $data['recovery_token'] );
		}

		if ( ! empty( $data['abandoned_at'] ) ) {
			$record['abandoned_at'] = sanitize_text_field( (string) $data['abandoned_at'] );
		}

		if ( ! empty( $data['expires_at'] ) ) {
			$record['expires_at'] = sanitize_text_field( (string) $data['expires_at'] );
		}

		if ( isset( $data['consent'] ) ) {
			$record['consent'] = sanitize_key( (string) $data['consent'] );
			if ( 'yes' === $record['consent'] ) {
				$record['consented_at'] = ! empty( $data['consented_at'] ) ? sanitize_text_field( (string) $data['consented_at'] ) : $now;
			} else {
				$record['consented_at'] = null;
			}
		}

		if ( $existing ) {
			foreach ( $existing as $k => $v ) {
				if ( ! array_key_exists( $k, $data ) && array_key_exists( $k, $record ) ) {
					$record[ $k ] = $v;
				}
			}
			$wpdb->update( self::table(), $record, array( 'id' => (int) $existing['id'] ) );
			return (int) $existing['id'];
		}

		$record['created_at'] = $now;
		if ( ! isset( $record['consent'] ) ) {
			$record['consent']      = 'no';
			$record['consented_at'] = null;
		}
		$wpdb->insert( self::table(), $record );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Find a cart record by ID.
	 *
	 * @param int $cart_id Cart ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $cart_id ): ?array {
		global $wpdb;

		if ( $cart_id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_abandoned_carts WHERE id = %d",
				$cart_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $this->normalize_row( $row ) : null;
	}

	/**
	 * Find an active cart by session ID or customer ID.
	 *
	 * @param string   $session_id  Session ID.
	 * @param int|null $customer_id Customer ID.
	 * @return array<string, mixed>|null
	 */
	public function find_by_session_or_customer( string $session_id, ?int $customer_id = null ): ?array {
		global $wpdb;

		if ( null !== $customer_id && $customer_id > 0 ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}revenuza_abandoned_carts WHERE (customer_id = %d OR (session_id = %s AND session_id != '')) AND status IN ('active', 'abandoned', 'recovering') ORDER BY updated_at DESC LIMIT 1",
					$customer_id,
					$session_id
				),
				ARRAY_A
			);
		} elseif ( '' !== $session_id ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}revenuza_abandoned_carts WHERE session_id = %s AND status IN ('active', 'abandoned', 'recovering') ORDER BY updated_at DESC LIMIT 1",
					$session_id
				),
				ARRAY_A
			);
		} else {
			return null;
		}

		return is_array( $row ) ? $this->normalize_row( $row ) : null;
	}

	/**
	 * Find a cart record by secure recovery token.
	 *
	 * @param string $token Recovery token.
	 * @return array<string, mixed>|null
	 */
	public function find_by_recovery_token( string $token ): ?array {
		global $wpdb;

		$token = sanitize_text_field( trim( $token ) );

		if ( '' === $token ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_abandoned_carts WHERE recovery_token = %s LIMIT 1",
				$token
			),
			ARRAY_A
		);

		return is_array( $row ) ? $this->normalize_row( $row ) : null;
	}

	/**
	 * Update cart status and optional metadata.
	 *
	 * @param int                  $cart_id Cart ID.
	 * @param string               $status  New status.
	 * @param array<string, mixed> $extra   Extra columns to update.
	 * @return bool
	 */
	public function update_status( int $cart_id, string $status, array $extra = array() ): bool {
		global $wpdb;

		if ( $cart_id <= 0 ) {
			return false;
		}

		$data = array_merge(
			$extra,
			array(
				'status'     => sanitize_key( $status ),
				'updated_at' => current_time( 'mysql' ),
			)
		);

		return false !== $wpdb->update( self::table(), $data, array( 'id' => $cart_id ) );
	}

	/**
	 * Mark a cart as recovered with order ID.
	 *
	 * @param int $cart_id  Cart ID.
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public function mark_recovered( int $cart_id, int $order_id ): bool {
		return $this->update_status(
			$cart_id,
			'recovered',
			array(
				'recovered_order_id' => absint( $order_id ),
				'recovered_at'       => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Query cart records with pagination.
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
			$where[]  = '(email LIKE %s OR phone LIKE %s OR session_id LIKE %s)';
			$params[] = $search;
			$params[] = $search;
			$params[] = $search;
		}

		$where_clause = implode( ' AND ', $where );
		$params[]     = $per_page;
		$params[]     = $offset;

		$sql = "SELECT * FROM {$wpdb->prefix}revenuza_abandoned_carts WHERE {$where_clause} ORDER BY updated_at DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query string is constructed with table prefix and placeholders, with parameters bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'normalize_row' ), $rows );
	}

	/**
	 * Find a cart record by recovered order ID.
	 *
	 * @param int $order_id Recovered order ID.
	 * @return array<string, mixed>|null
	 */
	public function find_by_recovered_order( int $order_id ): ?array {
		global $wpdb;

		if ( $order_id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_abandoned_carts WHERE recovered_order_id = %d LIMIT 1",
				$order_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $this->normalize_row( $row ) : null;
	}

	/**
	 * Count cart records for pagination.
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
			$where[]  = '(email LIKE %s OR phone LIKE %s OR session_id LIKE %s)';
			$params[] = $search;
			$params[] = $search;
			$params[] = $search;
		}

		$where_clause = implode( ' AND ', $where );
		$sql          = "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_abandoned_carts WHERE {$where_clause}";

		if ( empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query without parameters.
			return (int) $wpdb->get_var( $sql );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Parameterized query bound via prepare().
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) );
	}

	/**
	 * Alias for count method.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return int
	 */
	public function count_carts( array $args = array() ): int {
		return $this->count( $args );
	}

	/**
	 * Clean up expired carts older than configured expiration.
	 *
	 * @param int $expiration_hours Hours until cart expires.
	 * @return int Number of expired records.
	 */
	public function cleanup_expired( int $expiration_hours = 72 ): int {
		global $wpdb;

		$expiration_hours = max( 1, $expiration_hours );
		$cutoff           = gmdate( 'Y-m-d H:i:s', time() - ( $expiration_hours * HOUR_IN_SECONDS ) );
		$now              = current_time( 'mysql' );

		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}revenuza_abandoned_carts SET status = 'expired', updated_at = %s WHERE status IN ('active', 'abandoned', 'recovering') AND (updated_at <= %s OR (expires_at IS NOT NULL AND expires_at <= %s))",
				$now,
				$cutoff,
				$now
			)
		);

		return is_numeric( $result ) ? (int) $result : 0;
	}

	/**
	 * Normalize database row array.
	 *
	 * @param array<string, mixed> $row Raw database row.
	 * @return array<string, mixed>
	 */
	private function normalize_row( array $row ): array {
		$cart_data = array();

		if ( ! empty( $row['cart_data'] ) ) {
			$decoded   = json_decode( (string) $row['cart_data'], true );
			$cart_data = is_array( $decoded ) ? array_values( $decoded ) : array();
		}

		$row['cart_data'] = $cart_data;
		$row['consent']   = sanitize_key( (string) ( $row['consent'] ?? 'no' ) );

		return $row;
	}
}
