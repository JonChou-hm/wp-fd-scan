<?php
/**
 * Setting a FluentCart shop up, where the WooCommerce one gets zones and methods.
 *
 * The wizard asks the same questions whichever shop is under it - who you are, which couriers, their
 * accounts - and only this step is different, because "add the methods to the Bulgaria zone" is a
 * WooCommerce sentence. In FluentCart a courier is not a method in a zone: it is a carrier of its own,
 * switched on once, that prices any address it delivers to.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\CourierProfiles;

final class Setup {

	/** Couriers this shop has already been asked about, so an answer is never given twice. */
	private const DECIDED = 'bulcom_fc_offered';

	/**
	 * Switch the shop's couriers on in FluentCart, and make the home zone.
	 *
	 * @return int how many couriers were switched on now
	 */
	public static function switch_on(): int {
		$on = 0;
		foreach ( CourierProfiles::couriers_enabled() as $profile ) {
			if ( ! $profile->configured() ) {
				continue; // no account yet: switching it on would offer a courier that cannot answer
			}
			if ( ( new CarrierSettings( $profile->id() ) )->yes( 'is_active' ) ) {
				self::decide( $profile->id() );
				continue;
			}
			$on += self::offer( $profile, true ) ? 1 : 0;
		}
		Zones::ensure( self::country() );
		return $on;
	}

	/**
	 * The first time a courier can actually answer - its account is in and it is switched on here -
	 * it starts being offered at the FluentCart checkout, without the merchant going to look for the
	 * switch. Only the first time: once the shop has an answer for this courier it is the merchant's,
	 * and a courier they took out of the checkout stays out however often the settings are saved.
	 */
	public static function offer_once( CourierProfile $profile ): bool {
		if ( ! $profile->configured() || ! $profile->enabled() || in_array( $profile->id(), self::decided(), true ) ) {
			return false;
		}
		// A shop that already has settings for this carrier in FluentCart has been here before this
		// existed, and "off" there is their answer, not an empty field. Record it and leave it be:
		// switching their courier on at the checkout behind their back is the one thing this must
		// never do.
		if ( self::has_carrier_record( $profile->id() ) ) {
			self::decide( $profile->id() );
			return false;
		}
		return self::offer( $profile, true );
	}

	/** Whether FluentCart already holds settings of its own for this carrier. */
	private static function has_carrier_record( string $id ): bool {
		if ( ! function_exists( 'fluent_cart_get_option' ) ) {
			return true; // cannot tell: leave the merchant's shop as it is
		}
		return null !== fluent_cart_get_option( 'fluent_cart_carrier_settings_bulcom_' . $id, null );
	}

	/** @return string[] courier ids already decided */
	private static function decided(): array {
		$ids = get_option( self::DECIDED, array() );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'strval', $ids ) ) ) : array();
	}

	private static function decide( string $id ): void {
		$ids = self::decided();
		if ( ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
			update_option( self::DECIDED, $ids, false );
		}
	}

	/**
	 * Offer one courier at the FluentCart checkout, or stop offering it - the same switch the merchant
	 * would flip in FluentCart's own carrier screen, done from the courier's card here so they do not
	 * have to go looking for it. Switching it on turns on every way this courier can deliver; switching
	 * it off leaves those and the prices alone, so switching back on finds them as they were.
	 *
	 * @return bool whether FluentCart is there to be told
	 */
	public static function offer( CourierProfile $profile, bool $on ): bool {
		if ( ! \BulCommerce\Store::has_fluent() || ! class_exists( '\FluentCart\App\Modules\Shipping\Carriers\Core\BaseCarrierSettings' ) ) {
			return false;
		}
		$values = array( 'is_active' => $on ? 'yes' : 'no' );
		if ( $on ) {
			foreach ( Rate::types_for( $profile ) as $type ) {
				$values[ 'to_' . $type ] = 'yes';
			}
		}
		( new CarrierSettings( $profile->id() ) )->save( $values );
		self::decide( $profile->id() );
		return true;
	}

	/** Whether anything of ours is already offered in this FluentCart shop. */
	public static function done(): bool {
		return Module::any_carrier_on();
	}

	/**
	 * The country the shop sells from.
	 *
	 * FluentCart's own store settings are asked first, because that is where a FluentCart merchant set
	 * it. Bulgaria is the fallback and not a wild one: this plugin is for Bulgarian shops, and a shop
	 * that sells from somewhere else will have said so in FluentCart before it reaches this step.
	 */
	private static function country(): string {
		$store = get_option( 'fluent_cart_store_settings', array() );
		$store = is_array( $store ) ? $store : array();
		foreach ( array( 'country', 'store_country', 'base_country' ) as $key ) {
			$value = strtoupper( substr( trim( (string) ( $store[ $key ] ?? '' ) ), 0, 2 ) );
			if ( 2 === strlen( $value ) ) {
				return $value;
			}
		}
		return 'BG';
	}
}
