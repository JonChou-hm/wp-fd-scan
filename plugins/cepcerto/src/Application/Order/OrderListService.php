<?php
/** Paginated order-list use case. */

namespace CepCerto\Application\Order;

use CepCerto\Application\Contracts\OrderRepositoryInterface;

final class OrderListService {
	/** @var OrderRepositoryInterface */
	private $orders;

	public function __construct( OrderRepositoryInterface $orders ) {
		$this->orders = $orders;
	}

	/** @return array */
	public function page( $status = '', $page = 1, $limit = 20 ) {
		$status = 'all' === $status ? '' : (string) $status;
		$page   = max( 1, (int) $page );
		$limit  = max( 1, min( 100, (int) $limit ) );
		$result = $this->orders->search( $status, $page, $limit );
		$result['page']     = $page;
		$result['status']   = $status;
		$result['statuses'] = $this->orders->statuses();
		$result['pages']    = max( 1, (int) $result['pages'] );
		$result['total']    = max( 0, (int) $result['total'] );
		return $result;
	}
}
