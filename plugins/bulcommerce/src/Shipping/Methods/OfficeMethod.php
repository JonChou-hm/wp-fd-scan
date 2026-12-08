<?php
/**
 * Delivery to a courier office or parcel locker chosen by the buyer.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

use BulCommerce\Shipping\ShipmentRequest;

abstract class OfficeMethod extends ProfileMethod {

	public const POINTS_BOTH    = 'both';
	public const POINTS_OFFICES = 'offices';
	public const POINTS_LOCKERS = 'lockers';

	public function destination_type(): string {
		return ShipmentRequest::TO_OFFICE;
	}

	/** Which pickup points this method offers: staffed offices, parcel lockers or both. */
	public function points(): string {
		if ( $this->profile()->lockers_only() ) {
			return self::POINTS_LOCKERS;
		}
		// Offices only unless asked: parcel lockers have a method of their own (no payment is taken at a locker).
		return $this->profile()->has_lockers() && 'yes' === $this->get_option( 'lockers', 'no' ) ? self::POINTS_BOTH : self::POINTS_OFFICES;
	}

	/**
	 * A point of this method's own kind in the town: an office for "to office", a locker for
	 * "to parcel locker". Pricing a locker against an office (or the other way round) would show the
	 * buyer an amount their choice never costs.
	 *
	 * @return array{city_id:int,office_code?:string}
	 */
	protected function stand_in_selection( int $city_id ): array {
		$points = $this->profile()->nomenclature()->offices_in_city( $city_id, $this->includes_lockers(), $this->includes_offices() );
		$code   = (string) ( $points[0]['code'] ?? '' );
		return '' === $code ? array( 'city_id' => $city_id ) : array( 'city_id' => $city_id, 'office_code' => $code );
	}

	/** @param array{is_locker?:bool} $office */
	public function offers( array $office ): bool {
		return ! empty( $office['is_locker'] ) ? $this->includes_lockers() : $this->includes_offices();
	}

	public function includes_offices(): bool {
		return self::POINTS_LOCKERS !== $this->points();
	}

	protected function extra_form_fields(): array {
		if ( ! $this->profile()->has_lockers() || $this->profile()->lockers_only() ) {
			return array();
		}
		return array(
			'lockers' => array(
				'title'   => __( 'Parcel lockers', 'bulcommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Also offer the courier\'s parcel lockers', 'bulcommerce' ),
				'description' => __( 'Off by default: parcel lockers have their own "to parcel locker" method, and cash on delivery is not offered for them.', 'bulcommerce' ),
				'default' => 'no',
			),
		);
	}

	public function includes_lockers(): bool {
		return self::POINTS_OFFICES !== $this->points();
	}
}
