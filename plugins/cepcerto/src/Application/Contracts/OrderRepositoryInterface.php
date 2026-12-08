<?php
/** WooCommerce order query abstraction. */

namespace CepCerto\Application\Contracts;

interface OrderRepositoryInterface {
	/** @return array{orders:array,total:int,pages:int} */
	public function search( $status, $page, $limit );
	/** @return array */
	public function statuses();
}
