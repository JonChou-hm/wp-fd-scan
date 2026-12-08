<?php
/**
 * Delivery to a parcel locker only, for couriers that also have staffed offices
 * (its own price and title next to the "to office" method).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

abstract class LockerMethod extends OfficeMethod {

	public function points(): string {
		return self::POINTS_LOCKERS;
	}

	protected function extra_form_fields(): array {
		return array();
	}
}
