<?php
/**
 * The buyer's delivery choice for a courier: a pickup office or an address.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Delivery {

	public const ORDER_META = '_bulcom_delivery';

	public function __construct(
		public string $courier,
		public string $type,
		public int $city_id,
		public string $city_name,
		public string $post_code,
		public string $office_code = '',
		public string $office_name = '',
		public string $address_line = '',
		public string $country = 'BG',
		public string $region = '',
		/** The address typed in parts (AddressParts); address_line is its one-line form. */
		public array $address_parts = array(),
		/** The chosen office is a parcel locker: recorded here so it survives even if the office later
		 * drops out of the courier's local list (nothing is paid at a locker, no services there). */
		public bool $is_locker = false
	) {}

	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( ?array $data ): ?self {
		if ( ! $data || empty( $data['courier'] ) || empty( $data['type'] ) ) {
			return null;
		}
		return new self(
			(string) $data['courier'],
			(string) $data['type'],
			(int) ( $data['city_id'] ?? 0 ),
			(string) ( $data['city_name'] ?? '' ),
			(string) ( $data['post_code'] ?? '' ),
			(string) ( $data['office_code'] ?? '' ),
			(string) ( $data['office_name'] ?? '' ),
			(string) ( $data['address_line'] ?? '' ),
			strtoupper( (string) ( $data['country'] ?? 'BG' ) ) ?: 'BG',
			(string) ( $data['region'] ?? '' ),
			AddressParts::clean( $data['address_parts'] ?? array() ),
			(bool) ( $data['is_locker'] ?? false )
		);
	}

	/**
	 * The delivery saved on an order, whichever shop's order it is: both keep it under the same key.
	 *
	 * @param \WC_Order|\BulCommerce\Orders\SaleOrder $order
	 */
	public static function from_order( $order ): ?self {
		$data = $order->get_meta( self::ORDER_META );
		return self::from_array( is_array( $data ) ? $data : null );
	}

	/** Whether the delivery carries what its type needs to be shipped: an office code, or a delivery address. */
	public function is_complete(): bool {
		return ShipmentRequest::TO_OFFICE === $this->type
			? '' !== trim( $this->office_code )
			: '' !== trim( $this->address_line );
	}

	public function summary(): string {
		return ShipmentRequest::TO_OFFICE === $this->type
			? ( '' !== $this->office_code ? trim( $this->office_name . ' (' . $this->office_code . '), ' . $this->city_name ) : $this->city_name )
			: trim( $this->address_line . ', ' . $this->post_code . ' ' . $this->city_name . ( 'BG' !== $this->country ? ', ' . $this->country : '' ), ' ,' );
	}
}
