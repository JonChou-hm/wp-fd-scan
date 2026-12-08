<?php
/** WooCommerce order repository with HPOS-compatible queries. */

namespace CepCerto\Infrastructure\WooCommerce;

use CepCerto\Application\Contracts\OrderRepositoryInterface;

final class WooCommerceOrderRepository implements OrderRepositoryInterface {
	public function search( $status, $page, $limit ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array( 'orders' => array(), 'total' => 0, 'pages' => 1 );
		}
		$args = array( 'limit' => (int) $limit, 'page' => (int) $page, 'paginate' => true );
		if ( '' !== $status ) {
			$args['status'] = $status;
		}
		$result = wc_get_orders( $args );
		if ( is_object( $result ) && isset( $result->orders, $result->total, $result->max_num_pages ) ) {
			return array(
				'orders' => is_array( $result->orders ) ? $result->orders : array(),
				'total' => (int) $result->total,
				'pages' => (int) $result->max_num_pages,
			);
		}
		return array( 'orders' => is_array( $result ) ? $result : array(), 'total' => is_array( $result ) ? count( $result ) : 0, 'pages' => 1 );
	}

	public function statuses() {
		return function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
	}
}
