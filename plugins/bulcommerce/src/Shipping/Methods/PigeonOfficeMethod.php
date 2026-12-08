<?php
/**
 * Pigeon Express — to office.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class PigeonOfficeMethod extends OfficeMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_pigeon_office';
		$this->method_title       = __( 'Pigeon Express - to office', 'bulcommerce' );
		$this->method_description = __( 'Delivery to a Pigeon Express office or parcel locker chosen by the buyer.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'pigeon';
	}
}
