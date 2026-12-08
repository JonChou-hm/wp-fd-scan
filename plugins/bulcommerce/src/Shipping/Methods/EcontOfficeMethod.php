<?php
/**
 * Econt — to office.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class EcontOfficeMethod extends OfficeMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_econt_office';
		$this->method_title       = __( 'Econt - to office', 'bulcommerce' );
		$this->method_description = __( 'Delivery to an Econt office or parcel locker chosen by the buyer.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'econt';
	}
}
