<?php
/**
 * A courier that can list the shipments of the account for a period. Used to find a waybill
 * made outside this plugin (the courier's own system, an earlier plugin) for an order.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

interface ListsShipments {

	/**
	 * @return array<int,array{number:string,phone:string,cod_minor:?int,created:int,status:string}>
	 * @throws CourierError
	 */
	public function shipments_between( \DateTimeImmutable $from, \DateTimeImmutable $to ): array;
}
