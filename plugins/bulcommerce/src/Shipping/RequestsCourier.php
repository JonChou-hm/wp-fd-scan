<?php
/**
 * A courier that can be asked to collect prepared waybills from the sender's address.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

interface RequestsCourier {

	/**
	 * Ask for a courier visit in the time window, for the waybills given.
	 *
	 * @param string[] $waybill_numbers
	 * @return array{id:string,warning:string} the courier's request number and any warning it gave
	 * @throws CourierError
	 */
	public function request_courier( ShipmentRequest $request, array $waybill_numbers, \DateTimeImmutable $from, \DateTimeImmutable $to ): array;
}
