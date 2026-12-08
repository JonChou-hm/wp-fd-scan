<?php
/**
 * Speedy — to parcel locker.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class SpeedyLockerMethod extends LockerMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_speedy_locker';
		$this->method_title       = __( 'Speedy - to parcel locker', 'bulcommerce' );
		$this->method_description = __( 'Delivery to a Speedy parcel locker chosen by the buyer.', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'speedy';
	}

	/** A Speedy automat takes a parcel of up to 20 kg. */
	protected function max_weight_kg(): ?float {
		return 20.0;
	}

	/** A Speedy automat compartment is at most 60 x 35 x 37 cm. */
	protected function max_parcel_dimensions_cm(): ?array {
		return array( 60.0, 35.0, 37.0 );
	}

	/**
	 * A Speedy automat takes a single package only, so the order is never split to one: too large or too
	 * heavy for one compartment, it is hidden (the office and address methods still offer it, split).
	 *
	 * @param array<string,mixed> $package
	 * @return array{packs:int,weights:float[]}
	 */
	protected function split_plan( array $package, float $weight ): array {
		return array( 'packs' => 1, 'weights' => array() );
	}
}
