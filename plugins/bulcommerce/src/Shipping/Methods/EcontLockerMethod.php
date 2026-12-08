<?php
/**
 * Econt — to parcel locker.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class EcontLockerMethod extends LockerMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_econt_locker';
		$this->method_title       = __( 'Econt - to parcel locker', 'bulcommerce' );
		$this->method_description = __( 'Delivery to an Econt parcel locker chosen by the buyer.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'econt';
	}
}
