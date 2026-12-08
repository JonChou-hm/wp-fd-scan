<?php
/**
 * BOX NOW — to parcel locker.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

class BoxNowLockerMethod extends OfficeMethod {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'bulcom_boxnow_locker';
		$this->method_title       = __( 'BOX NOW - to parcel locker', 'bulcommerce' );
		$this->method_description = __( 'Delivery to a BOX NOW parcel locker chosen by the buyer (up to 20 kg).', 'bulcommerce' );
		parent::__construct( $instance_id );
	}

	protected function courier_key(): string {
		return 'boxnow';
	}

	/**
	 * BOX NOW says with every locker when a parcel handed over now is in it. The moment was fetched with
	 * the locker list, so it is shown as the shop's own date and only for a day still ahead: never today,
	 * and never a day already past (a shop that syncs its lockers weekly would otherwise promise a date
	 * that has arrived).
	 *
	 * @param array<string,mixed> $selection
	 */
	protected function own_delivery_date( array $selection ): string {
		$code  = trim( (string) ( $selection['office_code'] ?? '' ) );
		$point = '' !== $code ? $this->profile()->nomenclature()->office( $code ) : null;
		return \BulCommerce\Couriers\BoxNow\BoxNowCourier::delivery_date( (int) ( $point['ready_at'] ?? 0 ), time(), wp_timezone() );
	}
}
