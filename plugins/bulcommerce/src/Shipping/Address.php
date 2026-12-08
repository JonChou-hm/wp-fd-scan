<?php
/**
 * A delivery address in a courier's terms.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Address {

	public function __construct(
		public string $city_name,
		public string $post_code,
		public string $street = '',
		public string $number = '',
		public string $quarter = '',
		public string $other = '',
		public string $country_code3 = 'BGR',
		public ?int $courier_city_id = null,
		/** The address as typed in parts (AddressParts), when it was; street etc. above hold the line. */
		public array $parts = array()
	) {}

	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( array $data ): self {
		return new self(
			(string) ( $data['city_name'] ?? '' ),
			(string) ( $data['post_code'] ?? '' ),
			(string) ( $data['street'] ?? '' ),
			(string) ( $data['number'] ?? '' ),
			(string) ( $data['quarter'] ?? '' ),
			(string) ( $data['other'] ?? '' ),
			(string) ( $data['country_code3'] ?? 'BGR' ),
			isset( $data['courier_city_id'] ) ? (int) $data['courier_city_id'] : null,
			AddressParts::clean( $data['parts'] ?? array() )
		);
	}
}
