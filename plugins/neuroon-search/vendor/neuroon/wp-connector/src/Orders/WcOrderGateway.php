<?php

namespace Neuroon\Connector\Orders;

defined( 'ABSPATH' ) || exit;

final class WcOrderGateway implements OrderGateway {
	private $type;

	public function __construct( string $type = 'shop_order' ) {
		$this->type = $type;
	}

	public function find( string $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) || 1 !== preg_match( '/^[0-9]{1,18}$/', $order_id ) ) {
			return null;
		}
		$order = wc_get_order( (int) $order_id );
		$class = 'shop_order_refund' === $this->type ? 'WC_Order_Refund' : 'WC_Order';
		return $order instanceof $class ? $order : null;
	}

	public function ids_where( array $meta, int $limit, int $offset = 0 ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$ids = wc_get_orders(
			$this->query(
				$meta,
				array(
					'limit'  => $limit,
					'offset' => $offset,
					'return' => 'ids',
				)
			)
		);
		return array_map( 'strval', is_array( $ids ) ? $ids : array() );
	}

	public function count_where( array $meta ): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$result = wc_get_orders(
			$this->query(
				$meta,
				array(
					'limit'    => 1,
					'return'   => 'ids',
					'paginate' => true,
				)
			)
		);
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	public function created_between( \DateTimeImmutable $from, \DateTimeImmutable $to, array $meta, int $limit ): array {
		global $wpdb;
		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			return array();
		}
		$tables = $this->window_tables();
		$args   = $this->window_args( $meta, array_keys( wc_get_order_statuses() ), $from, $to, $limit );
		$sql    = $this->window_sql( $tables, count( $meta ), count( $args['statuses'] ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the tables are WooCommerce's own names, every value is a placeholder and the result is capped by LIMIT
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, ...$args['values'] ) );
		return array_map( 'strval', is_array( $ids ) ? $ids : array() );
	}

	private function window_tables(): array {
		global $wpdb;
		if ( $this->orders_table_is_on() ) {
			return array(
				'orders' => $wpdb->prefix . 'wc_orders',
				'meta'   => $wpdb->prefix . 'wc_orders_meta',
				'owner'  => 'order_id',
				'id'     => 'id',
				'type'   => 'type',
				'status' => 'status',
				'date'   => 'date_created_gmt',
			);
		}
		return array(
			'orders' => $wpdb->posts,
			'meta'   => $wpdb->postmeta,
			'owner'  => 'post_id',
			'id'     => 'ID',
			'type'   => 'post_type',
			'status' => 'post_status',
			'date'   => 'post_date_gmt',
		);
	}

	private function orders_table_is_on(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	private function window_args( array $meta, array $statuses, \DateTimeImmutable $from, \DateTimeImmutable $to, int $limit ): array {
		$values = array();
		foreach ( $meta as $key => $value ) {
			$values[] = (string) $key;
			$values[] = (string) $value;
		}
		$values[] = $this->type;
		$values   = array_merge( $values, array_map( 'strval', $statuses ) );
		$values[] = $from->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$values[] = $to->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$values[] = $limit;
		return array(
			'values'   => $values,
			'statuses' => $statuses,
		);
	}

	private function window_sql( array $t, int $pairs, int $statuses ): string {
		$joins = '';
		for ( $i = 0; $i < $pairs; $i++ ) {
			$joins .= ' INNER JOIN ' . $t['meta'] . ' m' . $i . ' ON m' . $i . '.' . $t['owner'] . ' = o.' . $t['id'] . ' AND m' . $i . '.meta_key = %s AND m' . $i . '.meta_value = %s';
		}
		$marks = implode( ', ', array_fill( 0, $statuses, '%s' ) );
		return 'SELECT o.' . $t['id'] . ' FROM ' . $t['orders'] . ' o' . $joins
			. ' WHERE o.' . $t['type'] . ' = %s AND o.' . $t['status'] . ' IN (' . $marks . ')'
			. ' AND o.' . $t['date'] . ' >= %s AND o.' . $t['date'] . ' < %s'
			. ' ORDER BY o.' . $t['date'] . ' ASC, o.' . $t['id'] . ' ASC LIMIT %d';
	}

	private function query( array $meta, array $extra ): array {
		$meta_query = array( 'relation' => 'AND' );
		foreach ( $meta as $key => $value ) {
			$meta_query[] = array(
				'key'     => $key,
				'value'   => (string) $value,
				'compare' => '=',
			);
		}
		return array_merge(
			array(
				'type'       => $this->type,
				'status'     => array_keys( wc_get_order_statuses() ),
				'orderby'    => 'ID',
				'order'      => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the lookup is by the connector's own state keys and every call is bounded by 'limit'
				'meta_query' => $meta_query,
			),
			$extra
		);
	}
}
