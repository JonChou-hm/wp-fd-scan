<?php
/**
 * A courier that can change an existing waybill (instead of cancelling it and
 * creating a new one).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

interface UpdatesWaybills {

	/**
	 * Replace the details of the waybill with those of the request; the number stays.
	 *
	 * @throws CourierError
	 */
	public function update( Waybill $waybill, ShipmentRequest $request ): Waybill;
}
