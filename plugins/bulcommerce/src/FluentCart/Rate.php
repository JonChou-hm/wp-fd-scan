<?php
/**
 * The name a courier's delivery goes by in FluentCart, and how to read it back.
 *
 * It lives apart from the carrier because the carrier extends a FluentCart class, and a class is
 * loaded with its parent: asking the carrier what a rate id means on a shop without FluentCart would
 * bring the whole thing down over a question that is ours alone to answer. The checkout endpoints ask
 * this, and they answer both shops.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\CourierProfile;

final class Rate {

	/** What every rate of ours starts with, and what tells it from FluentCart's own. */
	public const PREFIX = 'bulcom_';

	public const OFFICE  = 'office';
	public const ADDRESS = 'address';
	public const LOCKER  = 'locker';

	public static function slug_for( CourierProfile $profile ): string {
		return self::PREFIX . $profile->id();
	}

	public static function id( string $courier, string $type ): string {
		return self::PREFIX . $courier . ':' . $type;
	}

	/**
	 * The courier and the way it delivers, or an empty array when the rate is not one of ours.
	 *
	 * @return array{courier:string,type:string}|array{}
	 */
	public static function parse( string $id ): array {
		if ( ! preg_match( '/^' . self::PREFIX . '([a-z0-9_]+):(office|address|locker)$/', $id, $m ) ) {
			return array();
		}
		return array( 'courier' => $m[1], 'type' => $m[2] );
	}

	/**
	 * The ways this courier can deliver, of the three the plugin knows.
	 *
	 * @return list<string>
	 */
	public static function types_for( CourierProfile $profile ): array {
		if ( $profile->lockers_only() ) {
			return array( self::LOCKER, self::ADDRESS );
		}
		$types = array( self::OFFICE, self::ADDRESS );
		if ( $profile->has_lockers() ) {
			$types[] = self::LOCKER;
		}
		return $types;
	}

	public static function type_label( string $type ): string {
		if ( self::LOCKER === $type ) {
			return __( 'To a parcel locker', 'bulcommerce' );
		}
		return self::ADDRESS === $type ? __( 'To an address', 'bulcommerce' ) : __( 'To an office', 'bulcommerce' );
	}
}
