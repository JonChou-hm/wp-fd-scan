<?php
/**
 * BOX NOW — to the buyer's address in Bulgaria. Only for BOX NOW accounts with
 * home delivery enabled (BOX NOW refuses it otherwise, error P415); cash on
 * delivery only when that is enabled too (P416).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\ShipmentRequest;

class BoxNowAddressMethod extends AddressMethod implements UsesOrderAddress {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_boxnow_address';
		$this->method_title       = __( 'BOX NOW - to address', 'bulcommerce' );
		$this->method_description = __( 'Delivery by BOX NOW to the buyer\'s address in Bulgaria, for accounts with home delivery enabled by BOX NOW. Uses the WooCommerce address fields.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'boxnow';
	}

	public function not_offered_because(): string {
		return 'yes' === $this->profile()->get( 'home_delivery' ) ? '' : __( 'Not shown at the checkout: delivery to address is not enabled in the BOX NOW settings', 'bulcommerce' );
	}

	public function is_available( $package ) {
		$profile = $this->profile();
		if ( 'yes' !== $profile->get( 'home_delivery' ) || 'BG' !== strtoupper( (string) ( $package['destination']['country'] ?? '' ) ) ) {
			return false;
		}
		if ( ! empty( $package['bulcom_cod'] ) && 'yes' !== $profile->get( 'home_delivery_cod' ) ) {
			return false;
		}
		return parent::is_available( $package );
	}

	protected function selection_complete( array $selection ): bool {
		return false; // no live price: BOX NOW prices come from the merchant's table
	}

	protected function quote_request( float $weight_kg, ?int $cod_minor, int $goods_minor, array $selection ): ShipmentRequest {
		throw CourierError::config( 'BOX NOW has no price API' );
	}
}
