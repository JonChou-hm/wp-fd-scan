<?php
/**
 * Message database repository.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Messages;

use Revenuza\RevenueAutomation\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Class MessageRepository
 */
class MessageRepository {

	/**
	 * Get the messages table name.
	 *
	 * @return string
	 */
	private static function table(): string {
		return Schema::get_table_name( 'messages' );
	}

	/**
	 * Create a message record.
	 *
	 * @param array<string, mixed> $data Message data.
	 * @return int
	 */
	public function create( array $data ): int {
		global $wpdb;

		$now    = current_time( 'mysql' );
		$record = array(
			'order_id'          => ! empty( $data['order_id'] ) ? absint( $data['order_id'] ) : null,
			'customer_id'       => ! empty( $data['customer_id'] ) ? absint( $data['customer_id'] ) : null,
			'automation_id'     => ! empty( $data['automation_id'] ) ? absint( $data['automation_id'] ) : null,
			'cart_id'           => ! empty( $data['cart_id'] ) ? absint( $data['cart_id'] ) : null,
			'phone'             => sanitize_text_field( (string) ( $data['phone'] ?? '' ) ),
			'template_name'     => sanitize_text_field( (string) ( $data['template_name'] ?? '' ) ),
			'template_language' => sanitize_text_field( (string) ( $data['template_language'] ?? '' ) ),
			'message_type'      => sanitize_key( (string) ( $data['message_type'] ?? '' ) ),
			'meta_message_id'   => ! empty( $data['meta_message_id'] ) ? sanitize_text_field( (string) $data['meta_message_id'] ) : null,
			'status'            => sanitize_key( (string) ( $data['status'] ?? 'queued' ) ),
			'error_code'        => ! empty( $data['error_code'] ) ? sanitize_text_field( (string) $data['error_code'] ) : null,
			'error_message'     => ! empty( $data['error_message'] ) ? sanitize_textarea_field( (string) $data['error_message'] ) : null,
			'sent_at'           => $data['sent_at'] ?? null,
			'delivered_at'      => $data['delivered_at'] ?? null,
			'read_at'           => $data['read_at'] ?? null,
			'created_at'        => $now,
			'updated_at'        => $now,
		);

		$wpdb->insert( self::table(), $record );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Find a message by ID.
	 *
	 * @param int $message_id Message ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $message_id ): ?array {
		global $wpdb;

		if ( $message_id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_messages WHERE id = %d",
				$message_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Update a message record.
	 *
	 * @param int                  $message_id Message ID.
	 * @param array<string, mixed> $data       Fields to update.
	 * @return bool
	 */
	public function update( int $message_id, array $data ): bool {
		global $wpdb;

		if ( $message_id <= 0 ) {
			return false;
		}

		$data['updated_at'] = current_time( 'mysql' );

		return false !== $wpdb->update( self::table(), $data, array( 'id' => $message_id ) );
	}

	/**
	 * Check whether a duplicate message already exists.
	 *
	 * @param int    $order_id      Order ID.
	 * @param string $message_type  Message type.
	 * @param string $template_name Template name.
	 * @param int    $customer_id   Customer ID.
	 * @param int    $automation_id Automation or Campaign ID.
	 * @param int    $cart_id       Cart ID.
	 * @return bool
	 */
	public function duplicate_exists( int $order_id, string $message_type, string $template_name, int $customer_id, int $automation_id = 0, int $cart_id = 0 ): bool {
		global $wpdb;

		if ( '' === $message_type || '' === $template_name ) {
			return false;
		}

		if ( $order_id > 0 ) {
			$found = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}revenuza_messages WHERE order_id = %d AND message_type = %s AND template_name = %s AND customer_id = %d LIMIT 1",
					$order_id,
					$message_type,
					$template_name,
					$customer_id
				)
			);
			return ! empty( $found );
		}

		if ( $cart_id > 0 ) {
			$found = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}revenuza_messages WHERE cart_id = %d AND message_type = %s AND status NOT IN ('failed', 'cancelled') LIMIT 1",
					$cart_id,
					$message_type
				)
			);
			return ! empty( $found );
		}

		if ( $automation_id > 0 && $customer_id > 0 ) {
			$found = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}revenuza_messages WHERE automation_id = %d AND customer_id = %d AND message_type = %s AND template_name = %s LIMIT 1",
					$automation_id,
					$customer_id,
					$message_type,
					$template_name
				)
			);
			return ! empty( $found );
		}

		return false;
	}

	/**
	 * Query messages with pagination.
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

		if ( ! empty( $args['message_type'] ) ) {
			$where[]  = 'message_type = %s';
			$params[] = sanitize_key( (string) $args['message_type'] );
		}

		if ( ! empty( $args['order_id'] ) ) {
			$where[]  = 'order_id = %d';
			$params[] = absint( $args['order_id'] );
		}

		if ( ! empty( $args['automation_id'] ) ) {
			$where[]  = 'automation_id = %d';
			$params[] = absint( $args['automation_id'] );
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = sanitize_text_field( (string) $args['date_from'] ) . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = sanitize_text_field( (string) $args['date_to'] ) . ' 23:59:59';
		}

		$where_clause = implode( ' AND ', $where );
		$params[]     = $per_page;
		$params[]     = $offset;

		$sql = "SELECT * FROM {$wpdb->prefix}revenuza_messages WHERE {$where_clause} ORDER BY created_at DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query string is constructed with table prefix and placeholders, with parameters bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count messages for pagination.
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

		if ( ! empty( $args['message_type'] ) ) {
			$where[]  = 'message_type = %s';
			$params[] = sanitize_key( (string) $args['message_type'] );
		}

		if ( ! empty( $args['order_id'] ) ) {
			$where[]  = 'order_id = %d';
			$params[] = absint( $args['order_id'] );
		}

		if ( ! empty( $args['automation_id'] ) ) {
			$where[]  = 'automation_id = %d';
			$params[] = absint( $args['automation_id'] );
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = sanitize_text_field( (string) $args['date_from'] ) . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = sanitize_text_field( (string) $args['date_to'] ) . ' 23:59:59';
		}

		$where_clause = implode( ' AND ', $where );
		$sql          = "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_messages WHERE {$where_clause}";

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
	public function count_messages( array $args = array() ): int {
		return $this->count( $args );
	}
}
