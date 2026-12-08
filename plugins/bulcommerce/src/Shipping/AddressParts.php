<?php
/**
 * A delivery address typed in parts at checkout: the street or quarter (chosen from the courier's
 * list, with its id, or typed), the number, block, entrance, floor and apartment. Couriers that take
 * an address in parts get it so; the others, and everything shown to people, use the line built here.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class AddressParts {

	public const STREET  = 'street';
	public const QUARTER = 'quarter';

	/** The short fields, in the order they are written. */
	public const DETAILS = array( 'number', 'block', 'entrance', 'floor', 'apartment' );

	/**
	 * @param mixed $input
	 * @return array{street:string,street_id:int,kind:string,number:string,block:string,entrance:string,floor:string,apartment:string}|array{}
	 */
	public static function clean( $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}
		$text  = static fn( string $key, int $max ): string => mb_substr( self::plain( is_scalar( $input[ $key ] ?? null ) ? (string) $input[ $key ] : '' ), 0, $max );
		$parts = array(
			'street'    => $text( 'street', 100 ),
			'street_id' => is_numeric( $input['street_id'] ?? null ) ? max( 0, (int) $input['street_id'] ) : 0,
			'kind'      => self::QUARTER === ( $input['kind'] ?? '' ) ? self::QUARTER : self::STREET,
			'number'    => $text( 'number', 10 ),
			'block'     => $text( 'block', 10 ),
			'entrance'  => $text( 'entrance', 10 ),
			'floor'     => $text( 'floor', 10 ),
			'apartment' => $text( 'apartment', 10 ),
		);
		if ( '' === $parts['street'] ) {
			$parts['street_id'] = 0; // an id without its name is not a choice
		}
		return '' === $parts['street'] && '' === implode( '', array_intersect_key( $parts, array_flip( self::DETAILS ) ) ) ? array() : $parts;
	}

	/** Text as typed, without markup, line breaks or runs of spaces (WordPress's own cleaning when it is there). */
	private static function plain( string $value ): string {
		if ( function_exists( 'sanitize_text_field' ) ) {
			return trim( sanitize_text_field( $value ) );
		}
		return trim( (string) preg_replace( array( '/<[^>]*>/u', '/\s+/u' ), array( '', ' ' ), $value ) );
	}

	/**
	 * Enough for a courier to find the door: a street or quarter, and a number or a block (also a
	 * number typed in the street field itself, as addresses saved on one line are).
	 */
	public static function complete( array $parts ): bool {
		$street = (string) ( $parts['street'] ?? '' );
		return '' !== $street && ( '' !== ( $parts['number'] ?? '' ) || '' !== ( $parts['block'] ?? '' ) || 1 === preg_match( '/\d/u', $street ) );
	}

	/** Block, entrance, floor and apartment, as written in Bulgaria ("бл. 5, вх. А, ет. 3, ап. 12"). */
	public static function details( array $parts, bool $with_number = false ): string {
		$labels = array(
			'number'    => '№',
			'block'     => 'бл.',
			'entrance'  => 'вх.',
			'floor'     => 'ет.',
			'apartment' => 'ап.',
		);
		$out = array();
		foreach ( $with_number ? self::DETAILS : array_slice( self::DETAILS, 1 ) as $key ) {
			if ( '' !== ( $parts[ $key ] ?? '' ) ) {
				$out[] = $labels[ $key ] . ' ' . $parts[ $key ];
			}
		}
		return implode( ', ', $out );
	}

	/** The whole address on one line: "ул. Витоша 15, бл. 5, вх. А, ет. 3, ап. 12". */
	public static function line( array $parts ): string {
		if ( ! $parts ) {
			return '';
		}
		// A street is followed by its number; in a quarter the number is written as "№".
		if ( self::QUARTER === ( $parts['kind'] ?? '' ) ) {
			return trim( ( $parts['street'] ?? '' ) . ', ' . self::details( $parts, true ), ' ,' );
		}
		$first = trim( ( $parts['street'] ?? '' ) . ( '' !== ( $parts['number'] ?? '' ) ? ' ' . $parts['number'] : '' ) );
		return trim( $first . ( '' !== self::details( $parts ) ? ', ' . self::details( $parts ) : '' ), ' ,' );
	}
}
