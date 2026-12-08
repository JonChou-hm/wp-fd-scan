<?php
/**
 * Speedy — to office.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class SpeedyOfficeMethod extends OfficeMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_speedy_office';
		$this->method_title       = __( 'Speedy - to office', 'bulcommerce' );
		$this->method_description = __( 'Delivery to a Speedy office or parcel locker chosen by the buyer.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'speedy';
	}
}
