<?php
/**
 * Automation repository for managing rules and execution logs.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Automation;

use Revenuza\RevenueAutomation\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Class AutomationRepository
 */
class AutomationRepository {

	/**
	 * Get automations table name.
	 *
	 * @return string
	 */
	public static function automations_table(): string {
		return Schema::get_table_name( 'automations' );
	}

	/**
	 * Get automation logs table name.
	 *
	 * @return string
	 */
	public static function logs_table(): string {
		return Schema::get_table_name( 'automation_logs' );
	}

	/**
	 * Create or update an automation rule record.
	 *
	 * @param array<string, mixed> $data Automation record data.
	 * @return int Created or updated automation ID.
	 */
	public function upsert( array $data ): int {
		global $wpdb;

		$table = self::automations_table();
		$id    = absint( $data['id'] ?? 0 );

		$conditions = is_array( $data['conditions'] ?? null ) ? wp_json_encode( $data['conditions'] ) : (string) ( $data['conditions'] ?? '[]' );
		$actions    = is_array( $data['actions'] ?? null ) ? wp_json_encode( $data['actions'] ) : (string) ( $data['actions'] ?? '[]' );

		$record = array(
			'name'         => sanitize_text_field( (string) ( $data['name'] ?? '' ) ),
			'trigger_type' => sanitize_key( (string) ( $data['trigger_type'] ?? '' ) ),
			'conditions'   => $conditions,
			'actions'      => $actions,
			'status'       => sanitize_key( (string) ( $data['status'] ?? 'draft' ) ),
			'updated_at'   => current_time( 'mysql' ),
		);

		if ( $id > 0 ) {
			$wpdb->update( $table, $record, array( 'id' => $id ) );
			return $id;
		}

		$record['created_at'] = current_time( 'mysql' );
		$wpdb->insert( $table, $record );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Find an automation rule by ID.
	 *
	 * @param int $id Automation ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}revenuza_automations WHERE id = %d", $id ),
			ARRAY_A
		);

		return $row ? $this->normalize_automation_row( $row ) : null;
	}

	/**
	 * Find all active automation rules for a specific trigger type.
	 *
	 * @param string $trigger_type Trigger type identifier.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_active_by_trigger( string $trigger_type ): array {
		global $wpdb;

		$trigger = sanitize_key( $trigger_type );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_automations WHERE trigger_type = %s AND status = 'active' ORDER BY id ASC",
				$trigger
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'normalize_automation_row' ), $rows );
	}

	/**
	 * Query automation records with pagination and filters.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;

		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, absint( $args['per_page'] ?? 20 ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		if ( ! empty( $args['trigger_type'] ) ) {
			$where[]  = 'trigger_type = %s';
			$params[] = sanitize_key( (string) $args['trigger_type'] );
		}

		$where_sql = implode( ' AND ', $where );
		$params[]  = $per_page;
		$params[]  = $offset;

		$sql = "SELECT * FROM {$wpdb->prefix}revenuza_automations WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query string is constructed with table prefix and placeholders, with parameters bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'normalize_automation_row' ), $rows );
	}

	/**
	 * Count total automations matching query args.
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

		if ( ! empty( $args['trigger_type'] ) ) {
			$where[]  = 'trigger_type = %s';
			$params[] = sanitize_key( (string) $args['trigger_type'] );
		}

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_automations WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Parameterized query bound via prepare().
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query without parameters.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_automations" );
	}

	/**
	 * Delete an automation rule by ID.
	 *
	 * @param int $id Automation ID.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		global $wpdb;

		$table = self::automations_table();
		return (bool) $wpdb->delete( $table, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Log an automation execution result.
	 *
	 * @param array<string, mixed> $data Execution log data.
	 * @return int Created log ID.
	 */
	public function log_execution( array $data ): int {
		global $wpdb;

		$table  = self::logs_table();
		$record = array(
			'automation_id' => absint( $data['automation_id'] ?? 0 ),
			'order_id'      => ! empty( $data['order_id'] ) ? absint( $data['order_id'] ) : null,
			'cart_id'       => ! empty( $data['cart_id'] ) ? absint( $data['cart_id'] ) : null,
			'customer_id'   => ! empty( $data['customer_id'] ) ? absint( $data['customer_id'] ) : null,
			'action_type'   => sanitize_key( (string) ( $data['action_type'] ?? 'send_whatsapp_message' ) ),
			'status'        => sanitize_key( (string) ( $data['status'] ?? 'executed' ) ),
			'message_id'    => ! empty( $data['message_id'] ) ? absint( $data['message_id'] ) : null,
			'error_message' => ! empty( $data['error_message'] ) ? sanitize_textarea_field( (string) $data['error_message'] ) : null,
			'executed_at'   => current_time( 'mysql' ),
			'created_at'    => current_time( 'mysql' ),
		);

		$wpdb->insert( $table, $record );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get execution logs with pagination.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_logs( array $args = array() ): array {
		global $wpdb;

		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, absint( $args['per_page'] ?? 20 ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		if ( ! empty( $args['automation_id'] ) ) {
			$where[]  = 'automation_id = %d';
			$params[] = absint( $args['automation_id'] );
		}

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		$where_sql = implode( ' AND ', $where );
		$params[]  = $per_page;
		$params[]  = $offset;

		$sql = "SELECT * FROM {$wpdb->prefix}revenuza_automation_logs WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query string is constructed safely with table prefix and placeholders, bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Normalize database row for automation.
	 *
	 * @param array<string, mixed> $row Raw database row.
	 * @return array<string, mixed>
	 */
	private function normalize_automation_row( array $row ): array {
		$conditions = json_decode( (string) ( $row['conditions'] ?? '[]' ), true );
		$actions    = json_decode( (string) ( $row['actions'] ?? '[]' ), true );

		$row['id']           = (int) ( $row['id'] ?? 0 );
		$row['conditions']   = is_array( $conditions ) ? $conditions : array();
		$row['actions']      = is_array( $actions ) ? $actions : array();
		$row['name']         = (string) ( $row['name'] ?? '' );
		$row['trigger_type'] = (string) ( $row['trigger_type'] ?? '' );
		$row['status']       = (string) ( $row['status'] ?? 'draft' );

		return $row;
	}
}
