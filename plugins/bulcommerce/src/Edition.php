<?php
/**
 * Free or paid edition.
 *
 * Almost every feature is in this core, and four of the six couriers with it. The
 * paid build adds the pro/ directory: the licence and updates, and two couriers -
 * euShipments (cross-border delivery) and Sameday - which register through the
 * core's seams. The free build is built without pro/, so it contains no licence
 * check and neither of those two couriers.
 *
 * @package BulCommerce
 */

namespace BulCommerce;

final class Edition {

	public static function is_pro(): bool {
		return class_exists( Pro\ProModule::class );
	}

	/**
	 * Whether the paid work may actually run. Always true for the free edition and for any site without the
	 * paid module, so nothing here is affected. The paid edition answers the filter and withholds the paid
	 * operations when it cannot prove this site is activated — the plugin stays installed and every screen
	 * stays visible; the paid work just does not happen. Checked at the point of each paid operation.
	 */
	public static function entitled(): bool {
		return (bool) apply_filters( 'bulcommerce_entitled', true );
	}
}
