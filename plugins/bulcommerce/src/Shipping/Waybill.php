<?php
/**
 * A waybill as created by a courier.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Waybill {

	public function __construct(
		public string $courier,
		public string $number,
		public string $label_url,
		public ?int $price_minor,
		public string $currency,
		public string $created_at,
		public ?TrackingStatus $status = null,
		/** @var string[] every parcel's own number when the courier gives each parcel one (the first is $number) */
		public array $parcels = array(),
		/** the courier's reference for the whole request (e.g. BOX NOW's order number) */
		public string $reference = '',
		/** delivery date the courier expects (Y-m-d), when it gives one */
		public string $expected_delivery = ''
	) {}

	public function with_status( TrackingStatus $status ): self {
		return new self( $this->courier, $this->number, $this->label_url, $this->price_minor, $this->currency, $this->created_at, $status, $this->parcels, $this->reference, $this->expected_delivery );
	}

	/** @return string[] the parcel numbers, at least the waybill number */
	public function parcel_numbers(): array {
		return $this->parcels ? array_values( array_unique( array_map( 'strval', $this->parcels ) ) ) : array( $this->number );
	}

	public function to_array(): array {
		return array(
			'courier'     => $this->courier,
			'number'      => $this->number,
			'label_url'   => $this->label_url,
			'price_minor' => $this->price_minor,
			'currency'    => $this->currency,
			'created_at'  => $this->created_at,
			'status'      => $this->status?->to_array(),
			'parcels'     => $this->parcels,
			'reference'   => $this->reference,
			'expected_delivery' => $this->expected_delivery,
		);
	}

	public static function from_array( array $data ): self {
		return new self(
			(string) ( $data['courier'] ?? '' ),
			(string) ( $data['number'] ?? '' ),
			(string) ( $data['label_url'] ?? '' ),
			isset( $data['price_minor'] ) ? (int) $data['price_minor'] : null,
			(string) ( $data['currency'] ?? '' ),
			(string) ( $data['created_at'] ?? '' ),
			is_array( $data['status'] ?? null ) ? TrackingStatus::from_array( $data['status'] ) : null,
			array_values( array_filter( array_map( 'strval', (array) ( $data['parcels'] ?? array() ) ) ) ),
			(string) ( $data['reference'] ?? '' ),
			(string) ( $data['expected_delivery'] ?? '' )
		);
	}
}
