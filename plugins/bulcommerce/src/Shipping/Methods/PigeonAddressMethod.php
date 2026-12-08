<?php
/**
 * Pigeon Express — to address.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class PigeonAddressMethod extends AddressMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_pigeon_address';
		$this->method_title       = __( 'Pigeon Express - to address', 'bulcommerce' );
		$this->method_description = __( 'Courier delivery to the buyer\'s address.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'pigeon';
	}
}
