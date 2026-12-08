<?php
/**
 * Prices every courier at once, before the buyer has picked a destination for each of them.
 *
 * A courier prices by destination, and each courier has its own towns and offices, so the plugin keeps
 * one selection per courier: only the courier the buyer actually picked can be asked for a real price,
 * and the others show the price table (or "not calculated yet"). Shops that want the real prices side
 * by side switch "Price without waiting for its own destination" on for a courier; that courier is then
 * asked using a stand-in destination — the town the buyer already chose for another courier, or the town
 * on the checkout form — mapped into its own nomenclature.
 *
 * Only the town is decided here. Which point in it stands in for the one the buyer has not picked is the
 * method's own business: a "to office" method and a "to parcel locker" method of the same courier are
 * priced differently, and one office code for both would quote the locker at the office's price.
 *
 * The price is real but not final: another point in the same town can cost a little more or less, so
 * the option is marked as an estimate until the buyer picks the destination itself. Each courier switched
 * on here is one more request per town and cart — cached for fifteen minutes like every other live price.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfiles;

final class SharedDestination {

	/** Couriers whose settings ask for this. */
	public const SETTING = 'quote_without_destination';

	/**
	 * Name a stand-in town for every courier that asks for one and has no destination of its own. The
	 * buyer's own selection is never touched; the town is added beside it, and ignored once the buyer
	 * has chosen for themselves.
	 *
	 * @param array<string,array{city_id:int,office_code:string}> $per_courier the buyer's own selections
	 * @param array<int,array<string,mixed>>                      $packages    the cart's shipping packages
	 * @return array<string,array<string,mixed>>
	 */
	public static function fill( array $per_courier, array $packages ): array {
		$wanted = array();
		foreach ( CourierProfiles::enabled() as $id => $profile ) {
			if ( $profile->yes( self::SETTING ) && empty( $per_courier[ (string) $id ]['office_code'] ) ) {
				$wanted[ (string) $id ] = $profile;
			}
		}
		if ( array() === $wanted ) {
			return $per_courier;
		}
		$town = self::reference_town( $per_courier, $packages );
		if ( null === $town ) {
			return $per_courier;
		}
		// The towns do not change while a cart is priced, and each lookup is a query: once per request.
		static $memo = array();
		foreach ( $wanted as $id => $profile ) {
			$key     = $id . '|' . $town['post_code'] . '|' . $town['name'];
			$city_id = $memo[ $key ] ??= self::in_nomenclature( $profile->nomenclature(), $town );
			if ( 0 === $city_id ) {
				continue;
			}
			$own                  = $per_courier[ $id ] ?? array( 'city_id' => 0, 'office_code' => '' );
			$own['stand_in_city'] = $city_id;
			$per_courier[ $id ]   = $own;
		}
		return $per_courier;
	}

	/**
	 * The town to price to: the one the buyer already chose for some courier, else the one typed on the
	 * checkout. Returned as a name and a post code, the two things every courier's list of towns carries.
	 *
	 * @param array<string,array<string,mixed>> $per_courier
	 * @param array<int,array<string,mixed>>    $packages
	 * @return array{name:string,post_code:string}|null
	 */
	private static function reference_town( array $per_courier, array $packages ): ?array {
		foreach ( $per_courier as $id => $selection ) {
			$city_id = (int) ( $selection['city_id'] ?? 0 );
			$profile = $city_id ? ( CourierProfiles::all()[ (string) $id ] ?? null ) : null;
			$city    = $profile ? $profile->nomenclature()->city( $city_id ) : null;
			if ( is_array( $city ) ) {
				return array( 'name' => (string) $city['name'], 'post_code' => (string) ( $city['post_code'] ?? '' ) );
			}
		}
		$to   = (array) ( ( $packages[ array_key_first( $packages ) ] ?? array() )['destination'] ?? array() );
		$name = trim( (string) ( $to['city'] ?? '' ) );
		$code = trim( (string) ( $to['postcode'] ?? '' ) );
		return '' === $name && '' === $code ? null : array( 'name' => $name, 'post_code' => $code );
	}

	/**
	 * The same town in this courier's own list. The post code is what the couriers agree on; the name is
	 * the fallback, and a name that matches several towns is no match at all (pricing to the wrong
	 * "Dolno Selo" is worse than showing the table price). 0 when the courier does not serve it.
	 *
	 * @param array{name:string,post_code:string} $town
	 */
	private static function in_nomenclature( \BulCommerce\Shipping\Nomenclature $places, array $town ): int {
		$city = null;
		if ( '' !== $town['post_code'] ) {
			foreach ( $places->search_cities( $town['post_code'], 5 ) as $found ) {
				if ( (string) ( $found['post_code'] ?? '' ) === $town['post_code'] ) {
					$city = $found;
					break;
				}
			}
		}
		if ( null === $city && '' !== $town['name'] ) {
			$matches = array();
			foreach ( $places->search_cities( $town['name'], 5 ) as $found ) {
				if ( self::same_name( (string) $found['name'], $town['name'] ) ) {
					$matches[] = $found;
				}
			}
			$city = 1 === count( $matches ) ? $matches[0] : null;
		}
		return null === $city ? 0 : (int) $city['id'];
	}

	private static function same_name( string $a, string $b ): bool {
		$key = static fn( string $v ): string => trim( (string) preg_replace( '/\s+/u', ' ', mb_strtolower( (string) preg_replace( '/^(гр|с|град|село)\s*\.?\s+/u', '', trim( $v ) ) ) ) );
		return '' !== $key( $a ) && $key( $a ) === $key( $b );
	}

	/** The stand-in town for a courier the buyer has chosen no destination for; 0 when there is none. */
	public static function stand_in_city( array $selection ): int {
		return (int) ( $selection['stand_in_city'] ?? 0 );
	}
}
