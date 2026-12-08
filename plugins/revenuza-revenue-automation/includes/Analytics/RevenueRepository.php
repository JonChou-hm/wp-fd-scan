<?php
/**
 * Revenue attribution repository for tracking recovered revenue.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Analytics;

use Revenuza\RevenueAutomation\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Class RevenueRepository
 */
class RevenueRepository {

	/**
	 * Get table name.
	 *
	 * @return string
	 */
	public static function table_name(): string {
		return Schema::get_table_name( 'revenue' );
	}

	/**
	 * Record a revenue attribution entry.
	 *
	 * Prevents duplicate attributions for the same order_id and attribution_type.
	 *
	 * @param array<string, mixed> $data Attribution record data.
	 * @return int Created attribution ID, or 0 if duplicate/failed.
	 */
	public function record_attribution( array $data ): int {
		global $wpdb;

		$table            = self::table_name();
		$order_id         = absint( $data['order_id'] ?? 0 );
		$attribution_type = sanitize_key( (string) ( $data['attribution_type'] ?? 'automation' ) );

		if ( $order_id <= 0 ) {
			return 0;
		}

		// Prevent duplicate attribution for the same order and attribution type.
		if ( $this->attribution_exists( $order_id, $attribution_type ) ) {
			return 0;
		}

		$record = array(
			'order_id'         => $order_id,
			'customer_id'      => ! empty( $data['customer_id'] ) ? absint( $data['customer_id'] ) : null,
			'automation_id'    => ! empty( $data['automation_id'] ) ? absint( $data['automation_id'] ) : null,
			'message_id'       => ! empty( $data['message_id'] ) ? absint( $data['message_id'] ) : null,
			'cart_id'          => ! empty( $data['cart_id'] ) ? absint( $data['cart_id'] ) : null,
			'order_total'      => floatval( $data['order_total'] ?? 0.00 ),
			'currency'         => sanitize_text_field( (string) ( $data['currency'] ?? 'USD' ) ),
			'attribution_type' => $attribution_type,
			'attributed_at'    => ! empty( $data['attributed_at'] ) ? sanitize_text_field( (string) $data['attributed_at'] ) : current_time( 'mysql' ),
			'created_at'       => current_time( 'mysql' ),
		);

		$wpdb->insert( $table, $record );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Check if an attribution already exists for an order and type.
	 *
	 * @param int    $order_id         Order ID.
	 * @param string $attribution_type Attribution type.
	 * @return bool
	 */
	public function attribution_exists( int $order_id, string $attribution_type ): bool {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_revenue WHERE order_id = %d AND attribution_type = %s",
				$order_id,
				$attribution_type
			)
		) > 0;
	}

	/**
	 * Get total recovered revenue amount.
	 *
	 * @param array<string, mixed> $args Filter arguments (days, attribution_type).
	 * @return float
	 */
	public function get_total_recovered_revenue( array $args = array() ): float {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['attribution_type'] ) ) {
			$where[]  = 'attribution_type = %s';
			$params[] = sanitize_key( (string) $args['attribution_type'] );
		}

		if ( ! empty( $args['days'] ) ) {
			$days     = absint( $args['days'] );
			$date     = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			$where[]  = 'attributed_at >= %s';
			$params[] = $date;
		}

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT SUM(order_total) FROM {$wpdb->prefix}revenuza_revenue WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Parameterized query bound via prepare().
			return floatval( $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query without parameters.
		return floatval( $wpdb->get_var( "SELECT SUM(order_total) FROM {$wpdb->prefix}revenuza_revenue" ) );
	}

	/**
	 * Get revenue metrics grouped by attribution type.
	 *
	 * @param array<string, mixed> $args Filter arguments.
	 * @return array<string, array<string, mixed>>
	 */
	public function get_revenue_by_type( array $args = array() ): array {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['days'] ) ) {
			$days     = absint( $args['days'] );
			$date     = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			$where[]  = 'attributed_at >= %s';
			$params[] = $date;
		}

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT attribution_type, COUNT(*) as order_count, SUM(order_total) as total_amount FROM {$wpdb->prefix}revenuza_revenue WHERE {$where_sql} GROUP BY attribution_type";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Parameterized query bound via prepare().
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query without parameters.
			$rows = $wpdb->get_results( "SELECT attribution_type, COUNT(*) as order_count, SUM(order_total) as total_amount FROM {$wpdb->prefix}revenuza_revenue GROUP BY attribution_type", ARRAY_A );
		}

		$by_type = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$type             = (string) $row['attribution_type'];
				$by_type[ $type ] = array(
					'count' => (int) ( $row['order_count'] ?? 0 ),
					'total' => floatval( $row['total_amount'] ?? 0.00 ),
				);
			}
		}

		return $by_type;
	}

	/**
	 * Query attribution records with pagination.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public function query_attributions( array $args = array() ): array {
		global $wpdb;

		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, absint( $args['per_page'] ?? 20 ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		if ( ! empty( $args['attribution_type'] ) ) {
			$where[]  = 'attribution_type = %s';
			$params[] = sanitize_key( (string) $args['attribution_type'] );
		}

		if ( ! empty( $args['days'] ) ) {
			$days     = absint( $args['days'] );
			$date     = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			$where[]  = 'attributed_at >= %s';
			$params[] = $date;
		}

		$where_sql = implode( ' AND ', $where );
		$params[]  = $per_page;
		$params[]  = $offset;

		$sql = "SELECT * FROM {$wpdb->prefix}revenuza_revenue WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Parameterized query bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count total attribution records matching query args.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return int
	 */
	public function count( array $args = array() ): int {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['attribution_type'] ) ) {
			$where[]  = 'attribution_type = %s';
			$params[] = sanitize_key( (string) $args['attribution_type'] );
		}

		if ( ! empty( $args['days'] ) ) {
			$days     = absint( $args['days'] );
			$date     = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			$where[]  = 'attributed_at >= %s';
			$params[] = $date;
		}

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_revenue WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Parameterized query bound via prepare().
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query without parameters.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_revenue" );
	}
}
