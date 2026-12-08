<?php
/**
 * How many parcels one shipment needs so that no parcel exceeds a box's weight or volume, and the
 * weight of each parcel. A practical estimate (the products are shared evenly across the parcels),
 * not an exact three-dimensional packing: enough for the checkout price and the waybill's parcel
 * count to agree, while the merchant keeps the final say on the order screen.
 *
 * Pure (no WooCommerce), so it is unit-tested on its own.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class ParcelSplit {

	/** Never split beyond this, whatever the numbers say (matches the order screen's parcel-count cap). */
	public const MAX_PARCELS = 20;

	/**
	 * The number of parcels and each parcel's weight (kg, 3 decimals), so no parcel is over the per-parcel
	 * weight or the box volume. A zero or negative limit is "no limit" for that dimension. At least one
	 * parcel; the weight is shared evenly, never below 0.1 kg each.
	 *
	 * @return array{packs:int,weights:array<int,float>}
	 */
	public static function plan( float $total_weight_kg, float $total_volume_cm3, float $max_weight_kg, float $box_volume_cm3, int $max_parcels = self::MAX_PARCELS ): array {
		$by_weight = $max_weight_kg > 0 && $total_weight_kg > 0 ? (int) ceil( $total_weight_kg / $max_weight_kg ) : 1;
		$by_volume = $box_volume_cm3 > 0 && $total_volume_cm3 > 0 ? (int) ceil( $total_volume_cm3 / $box_volume_cm3 ) : 1;
		$packs     = max( 1, min( max( 1, $max_parcels ), max( $by_weight, $by_volume ) ) );
		$each      = $packs > 0 ? round( max( 0.1, $total_weight_kg / $packs ), 3 ) : $total_weight_kg;
		return array(
			'packs'   => $packs,
			'weights' => array_fill( 0, $packs, $each ),
		);
	}
}
