<?php
/**
 * Courier delivery to the buyer's address.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

use BulCommerce\Shipping\ShipmentRequest;

abstract class AddressMethod extends ProfileMethod {

	public function destination_type(): string {
		return ShipmentRequest::TO_ADDRESS;
	}
}
