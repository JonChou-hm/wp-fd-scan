<?php
/**
 * From a FluentCart address to the town a Bulgarian courier knows.
 *
 * A courier does not price "Sofia, 1000". It prices town 41 in its own list, because that is the only
 * name it answers to, and the same town is written five ways by five buyers. The checkout picker makes
 * the buyer choose a real town and then there is nothing to guess; this is for the moment before that,
 * when FluentCart asks what delivery costs and all that is typed in is a country, a postcode and a
 * name.
 *
 * Nothing here invents a town. When the typed address matches none, there is no price, and the courier
 * is simply not offered until the buyer picks a town from the list.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\CourierProfile;

final class Destination {

	/**
	 * The courier's own town id for this address, or 0 when it cannot be told.
	 *
	 * The postcode is tried first because it is a number both sides agree on; the name after it, and
	 * only when one town answers to it. Two towns of the same name without a postcode to tell them
	 * apart is exactly the case where a guess sends a parcel to the wrong end of the country.
	 *
	 * @param array<string,mixed> $args the carrier arguments: country, state, postcode, city
	 */
	public static function city_id( CourierProfile $profile, array $args ): int {
		$country = strtoupper( trim( (string) ( $args['country'] ?? '' ) ) );
		if ( '' === $country || ! $profile->delivers_to( $country ) ) {
			return 0;
		}

		$nomenclature = $profile->nomenclature();
		$postcode     = preg_replace( '/\D+/', '', (string) ( $args['postcode'] ?? '' ) );
		$name         = trim( (string) ( $args['city'] ?? '' ) );

		if ( '' !== (string) $postcode ) {
			$by_code = self::single( $nomenclature->search_cities( (string) $postcode, 20 ), (string) $postcode, $name );
			if ( $by_code > 0 ) {
				return $by_code;
			}
		}
		if ( mb_strlen( $name ) >= 2 ) {
			return self::single( $nomenclature->search_cities( $name, 20 ), '', $name );
		}
		return 0;
	}

	/**
	 * One town out of what the search found, or 0.
	 *
	 * A postcode narrows the list to the towns that really carry it; a name has to match a town's name
	 * exactly, and if more than one does, the address is ambiguous and there is no answer.
	 *
	 * @param array<int,array<string,mixed>> $found
	 */
	private static function single( array $found, string $postcode, string $name ): int {
		$match = array();
		foreach ( $found as $city ) {
			$id = (int) ( $city['id'] ?? 0 );
			if ( $id < 1 ) {
				continue;
			}
			if ( '' !== $postcode && (string) ( $city['post_code'] ?? '' ) !== $postcode ) {
				continue;
			}
			if ( '' !== $postcode ) {
				$match[ $id ] = true;
				continue;
			}
			foreach ( array( 'name', 'name_en' ) as $field ) {
				if ( '' !== $name && self::same( (string) ( $city[ $field ] ?? '' ), $name ) ) {
					$match[ $id ] = true;
				}
			}
		}
		// A postcode that several towns share, with a name among them, is settled by the name.
		if ( count( $match ) > 1 && '' !== $postcode && '' !== $name ) {
			$narrowed = array();
			foreach ( $found as $city ) {
				$id = (int) ( $city['id'] ?? 0 );
				if ( isset( $match[ $id ] ) && ( self::same( (string) ( $city['name'] ?? '' ), $name ) || self::same( (string) ( $city['name_en'] ?? '' ), $name ) ) ) {
					$narrowed[ $id ] = true;
				}
			}
			$match = $narrowed ?: $match;
		}
		return 1 === count( $match ) ? (int) array_key_first( $match ) : 0;
	}

	/** Two town names that are the same name: case, spacing and the "gr." in front of it aside. */
	private static function same( string $a, string $b ): bool {
		$tidy = static function ( string $text ): string {
			$text = mb_strtolower( trim( $text ) );
			$text = (string) preg_replace( '/^(гр\.|с\.|gr\.|s\.)\s*/u', '', $text );
			return (string) preg_replace( '/\s+/u', ' ', $text );
		};
		return '' !== $a && $tidy( $a ) === $tidy( $b );
	}
}
