<?php
/**
 * Registry of the supported couriers.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Couriers\BoxNow\BoxNowProfile;
use BulCommerce\Couriers\Econt\EcontProfile;
use BulCommerce\Couriers\Pigeon\PigeonProfile;
use BulCommerce\Couriers\Speedy\SpeedyProfile;

final class CourierProfiles {

	/** @var array<string,CourierProfile>|null the whole registry, once it has been asked for */
	private static ?array $cache = null;

	/** @var array<string,CourierProfile> the ones built one at a time, so each id has one instance */
	private static array $one = array();

	/**
	 * Which courier is which class, without building a single one of them.
	 *
	 * ::class is a name, not an object: this map costs nothing to read, which is what lets the shop
	 * ask "which couriers are there" and "is this one switched on" without reading 90 KB of courier
	 * code. It is the one source of both the ids and the profiles - ids() is its keys and all() is its
	 * values built - so the two cannot drift apart.
	 *
	 * @return array<string,class-string<CourierProfile>>
	 */
	public static function classes(): array {
		$classes = array(
			'econt'  => EcontProfile::class,
			'speedy' => SpeedyProfile::class,
			'pigeon' => PigeonProfile::class,
			'boxnow' => BoxNowProfile::class,
		);
		if ( ! function_exists( 'apply_filters' ) ) {
			return $classes; // the plugin also runs outside WordPress (CLI tooling, tests)
		}
		/**
		 * The couriers, as class names. An add-on or the paid edition adds its own courier here, and
		 * should prefer this to bulcommerce_courier_profiles: a name costs nothing to add, while an
		 * instance has to be built on every request whether anybody asks about that courier or not.
		 *
		 * @param array<string,class-string<CourierProfile>> $classes
		 */
		$filtered = apply_filters( 'bulcommerce_courier_classes', $classes );
		if ( ! is_array( $filtered ) ) {
			return $classes;
		}
		// Only the shape is checked here, never the class itself: is_subclass_of() on a name loads it,
		// which would read every courier's code to read the map and undo the whole point. What a name
		// really is gets checked where it is built, below.
		$kept = array();
		foreach ( $filtered as $id => $class ) {
			if ( is_string( $id ) && '' !== $id && is_string( $class ) && '' !== $class ) {
				$kept[ $id ] = $class;
			}
		}
		return $kept ?: $classes;
	}

	/**
	 * The ids of the couriers there are, built from nothing.
	 *
	 * @return array<int,string>
	 */
	public static function ids(): array {
		return array_keys( null !== self::$cache ? self::$cache : self::classes() );
	}

	/**
	 * One courier's profile, built on its own when the rest are not wanted.
	 *
	 * Null for an id nobody knows. A courier that an add-on adds as an instance rather than a name is
	 * not in the map, so the whole registry is built for it - the old way, still working.
	 */
	public static function profile( string $id ): ?CourierProfile {
		if ( null !== self::$cache ) {
			return self::$cache[ $id ] ?? null;
		}
		$class = self::classes()[ $id ] ?? '';
		if ( '' === $class ) {
			return self::all()[ $id ] ?? null;
		}
		return self::$one[ $id ] ??= self::make( $class );
	}

	/**
	 * A profile from its class name, or null when the name was not one.
	 *
	 * This is where a name becomes a courier, and so where a name that is not one is found out: a
	 * mistaken filter costs this courier and nothing else.
	 */
	private static function make( string $name ): ?CourierProfile {
		if ( ! class_exists( $name ) ) {
			return null;
		}
		$made = new $name();
		return $made instanceof CourierProfile ? $made : null;
	}

	/** @return array<string,CourierProfile> */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$built = array();
		foreach ( self::classes() as $id => $class ) {
			// Whatever was already built one at a time is kept, so an id never has two instances: each
			// profile remembers its own settings and watches its own option for changes.
			$made = self::$one[ $id ] ??= self::make( $class );
			if ( $made instanceof CourierProfile ) {
				$built[ $id ] = $made;
			}
		}
		/**
		 * The registry of courier profiles, keyed by courier id. An add-on or the paid edition can add
		 * its own courier here. Entries that are not CourierProfile instances are dropped, and an empty
		 * or non-array result falls back to the built-in set, so a bad filter can never break shipping.
		 *
		 * Prefer bulcommerce_courier_classes: a courier added here has to be built on every request,
		 * and its id cannot be known without building it.
		 *
		 * @param array<string,CourierProfile> $built
		 */
		if ( ! function_exists( 'apply_filters' ) ) {
			self::$cache = $built; // the plugin also runs outside WordPress (CLI tooling, tests)
			return self::$cache;
		}
		$filtered = apply_filters( 'bulcommerce_courier_profiles', $built );
		$filtered = is_array( $filtered ) ? array_filter( $filtered, static fn( $p ) => $p instanceof CourierProfile ) : array();
		self::$cache = $filtered ?: $built;
		return self::$cache;
	}

	/** @throws CourierError */
	public static function get( string $id ): CourierProfile {
		$profile = self::all()[ $id ] ?? null;
		if ( ! $profile ) {
			throw CourierError::config( sprintf( 'Unknown courier "%s".', $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $profile;
	}

	/**
	 * Whether a courier is switched on, answered from its own settings without building it.
	 *
	 * Every courier is off until the shop says otherwise - that is the base profile's default and no
	 * courier overrides it - so the stored settings alone are a true answer. A test holds that, and
	 * enabled() below still lets the profile itself have the last word.
	 */
	public static function switched_on( string $id ): bool {
		$stored = function_exists( 'get_option' ) ? get_option( 'bulcom_courier_' . $id, array() ) : array();
		return is_array( $stored ) && 'yes' === ( $stored['enabled'] ?? '' );
	}

	/**
	 * The couriers the shop has switched on.
	 *
	 * Asked a great many times a request, and on requests where nobody is shopping - FluentCart asks
	 * for its carriers while it boots, and the checkout scripts ask whether there is a courier at all.
	 * So a courier that is off is not built to be asked: its settings say so by themselves.
	 *
	 * @return array<string,CourierProfile>
	 */
	public static function enabled(): array {
		if ( null !== self::$cache ) {
			return array_filter( self::$cache, static fn( CourierProfile $p ) => $p->enabled() );
		}
		$on = array();
		foreach ( array_keys( self::classes() ) as $id ) {
			if ( ! self::switched_on( (string) $id ) ) {
				continue;
			}
			$profile = self::profile( (string) $id );
			if ( $profile && $profile->enabled() ) {
				$on[ $id ] = $profile;
			}
		}
		return $on;
	}

	/** Real couriers only, pickup providers (shop pickup) excluded — for the courier management screens. @return array<string,CourierProfile> */
	public static function couriers(): array {
		return array_filter( self::all(), static fn( CourierProfile $p ) => ! $p->pickup_provider() );
	}

	/** Enabled real couriers only, pickup providers excluded. @return array<string,CourierProfile> */
	public static function couriers_enabled(): array {
		return array_filter( self::enabled(), static fn( CourierProfile $p ) => ! $p->pickup_provider() );
	}

	public static function courier( string $id ): CourierInterface {
		return self::get( $id )->courier();
	}
}
