<?php
/**
 * What every courier integration provides.
 *
 * Methods throw CourierError for anything but success; cancel() instead
 * returns an explicit outcome because a refusal is a normal business answer.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

interface CourierInterface {

	public function id(): string;

	public function name(): string;

	/** @throws CourierError */
	public function quote( ShipmentRequest $request ): Quote;

	/**
	 * Ask the courier whether it would accept this shipment (addresses, office), without creating it.
	 *
	 * @throws CourierError
	 */
	public function validate( ShipmentRequest $request ): void;

	/** @throws CourierError */
	public function create( ShipmentRequest $request ): Waybill;

	public function cancel( string $waybill_number ): CancelOutcome;

	/**
	 * The waybill label as PDF bytes.
	 *
	 * @throws CourierError
	 */
	public function label_pdf( Waybill $waybill ): string;

	/**
	 * Localities and offices in the courier's own identifiers, normalised:
	 *  cities:  id, name, name_en, post_code, region
	 *  offices: code, name, is_locker, city_id, city, post_code, address
	 *
	 * @return array{cities:array<int,array>,offices:array<int,array>}
	 * @throws CourierError
	 */
	public function nomenclature(): array;

	/**
	 * @param string[] $waybill_numbers
	 * @return array<string,TrackingStatus|CourierError> keyed by waybill number
	 * @throws CourierError when the whole request fails
	 */
	public function track( array $waybill_numbers ): array;
}
