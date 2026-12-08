<?php
/**
 * Econt — to address.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class EcontAddressMethod extends AddressMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_econt_address';
		$this->method_title       = __( 'Econt - to address', 'bulcommerce' );
		$this->method_description = __( 'Courier delivery to the buyer\'s address.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'econt';
	}
}
