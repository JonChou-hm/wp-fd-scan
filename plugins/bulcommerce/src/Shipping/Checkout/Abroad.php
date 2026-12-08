<?php
/**
 * Add-on "Selling to other countries": the checkout lets the buyer choose the country, from Bulgaria
 * and the countries the shop picks among those its couriers deliver to (added to the countries the
 * shop already sells and ships to). With a country other than
 * Bulgaria the couriers for Bulgaria are not offered (see ProfileMethod) and the address is typed.
 *
 * WooCommerce still prices a country only through a shipping zone that covers it: the shop adds a
 * zone for those countries with the courier that delivers there.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfiles;

final class Abroad {

	public const OPTION = 'bulcom_abroad';

	/** @return array{enabled:string,countries:string[]} */
	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'enabled'   => 'yes' === ( $stored['enabled'] ?? '' ) ? 'yes' : 'no',
			'countries' => array_values( array_filter( array_map( static fn( $c ) => strtoupper( sanitize_key( (string) $c ) ), (array) ( $stored['countries'] ?? array() ) ), static fn( $c ) => 2 === strlen( $c ) && 'BG' !== $c ) ),
		);
	}

	public static function save( bool $enabled, $countries ): void {
		$countries = array_values( array_unique( array_filter( array_map( static fn( $c ) => strtoupper( sanitize_key( (string) $c ) ), (array) $countries ), static fn( $c ) => 2 === strlen( $c ) && 'BG' !== $c ) ) );
		update_option(
			self::OPTION,
			array(
				'enabled'   => $enabled ? 'yes' : 'no',
				'countries' => $countries,
			),
			false
		);
	}

	/**
	 * Countries besides Bulgaria that a switched-on courier delivers to, with those couriers.
	 *
	 * @return array<string,string[]> ISO alpha-2 => courier names
	 */
	public static function available(): array {
		$out = array();
		foreach ( CourierProfiles::enabled() as $profile ) {
			foreach ( $profile->abroad_countries() as $country ) {
				$out[ strtoupper( $country ) ][] = $profile->name();
			}
		}
		ksort( $out );
		return $out;
	}

	/** @return string[] the chosen countries a courier still delivers to */
	public static function countries(): array {
		return array_values( array_intersect( self::settings()['countries'], array_keys( self::available() ) ) );
	}

	public static function enabled(): bool {
		return 'yes' === self::settings()['enabled'] && (bool) self::countries();
	}

	public function register(): void {
		add_filter( 'woocommerce_countries_shipping_countries', array( $this, 'shipping_countries' ), 20 );
		add_filter( 'woocommerce_countries_allowed_countries', array( $this, 'selling_countries' ), 20 );
	}

	/**
	 * Delivery goes to Bulgaria and the chosen countries too; the shop's own list is kept.
	 *
	 * @param array<string,string> $countries
	 * @return array<string,string>
	 */
	public function shipping_countries( $countries ) {
		if ( ! self::enabled() || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return $countries;
		}
		return array_merge( is_array( $countries ) ? $countries : array(), self::named( array_merge( array( 'BG' ), self::countries() ) ) );
	}

	/**
	 * Buyers of the chosen countries can be billed there too; the shop's own list is kept.
	 *
	 * @param array<string,string> $countries
	 * @return array<string,string>
	 */
	public function selling_countries( $countries ) {
		if ( ! self::enabled() || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return $countries;
		}
		return array_merge( is_array( $countries ) ? $countries : array(), self::named( array_merge( array( 'BG' ), self::countries() ) ) );
	}

	/**
	 * @param string[] $codes
	 * @return array<string,string>
	 */
	public static function named( array $codes ): array {
		$all = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		$out = array();
		foreach ( $codes as $code ) {
			$out[ $code ] = (string) ( $all[ $code ] ?? $code );
		}
		return $out;
	}
}
