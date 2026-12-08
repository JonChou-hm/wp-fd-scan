<?php
/**
 * The office-map script, and whether any courier wants it.
 *
 * Two small answers that the block checkout's integration asks for while WooCommerce is registering
 * its block types - which happens on every page of the shop, not only at the checkout. Asking them
 * of DeliveryDisplay meant reading all 30 KB of how a delivery row is drawn, to learn whether one
 * script belongs in a dependency list.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfiles;

final class MapScript {

	/**
	 * Where the answer is remembered. Not under the bulcom_courier_ prefix: writing it would look
	 * like a courier's settings being saved and forget itself at once.
	 */
	private const OPTION = 'bulcom_map_wanted';

	/**
	 * Whether any courier the shop offers shows its offices on a map.
	 *
	 * Remembered, because WooCommerce registers its block types on every page of the shop and asks
	 * this while doing it - and answering it from scratch built every courier profile and read every
	 * courier's settings, to decide whether one script belongs in a dependency list. Forgotten the
	 * moment any courier's settings are saved, which is the only thing that changes it.
	 */
	public static function wanted(): bool {
		$remembered = get_option( self::OPTION, '' );
		if ( 'yes' === $remembered || 'no' === $remembered ) {
			return 'yes' === $remembered;
		}
		$answer = false;
		foreach ( CourierProfiles::enabled() as $profile ) {
			if ( $profile->yes( 'office_map' ) ) {
				$answer = true;
				break;
			}
		}
		update_option( self::OPTION, $answer ? 'yes' : 'no' );
		return $answer;
	}

	public static function forget(): void {
		delete_option( self::OPTION );
	}

	/**
	 * The map script as a checkout-script dependency: the office-map script when a courier actually
	 * shows a map, and nothing at all when none does.
	 *
	 * @return array<int,string>
	 */
	public static function deps(): array {
		if ( ! self::wanted() ) {
			return array();
		}
		if ( ! wp_script_is( 'bulcom-office-map', 'registered' ) ) {
			wp_register_script( 'bulcom-office-map', BULCOMMERCE_URL . 'assets/js/office-map.js', array(), BULCOMMERCE_VERSION, true );
		}
		return array( 'bulcom-office-map' );
	}
}
