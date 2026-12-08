<?php
/**
 * Pigeon Express — to parcel locker.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class PigeonLockerMethod extends LockerMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_pigeon_locker';
		$this->method_title       = __( 'Pigeon Express - to parcel locker', 'bulcommerce' );
		$this->method_description = __( 'Delivery to a Pigeon Express parcel locker chosen by the buyer.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'pigeon';
	}
}
