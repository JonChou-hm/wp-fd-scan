<?php
/**
 * The shop's own packagings (boxes, envelopes), written one per line in the courier settings:
 *
 *   Малка кутия = 20x15x10
 *   Голяма кутия = 40x30x30 + 0.3
 *
 * name, then length × width × height in cm, and optionally what the empty packaging weighs
 * in kg. On an order one is chosen and its size (and weight) go on the waybill.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Packaging {

	/**
	 * @return array{items:array<int,array{name:string,l:float,w:float,h:float,tare:float}>,errors:string[]}
	 */
	public static function parse( string $text ): array {
		$items  = array();
		$errors = array();
		$number = '(\d+(?:[.,]\d+)?)';
		$times  = '\s*[xX×хХ*]\s*';
		foreach ( preg_split( '/\R/u', $text ) ?: array() as $i => $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^(.+?)\s*=\s*' . $number . $times . $number . $times . $number . '\s*(?:cm|см)?\s*(?:\+\s*' . $number . '\s*(?:kg|кг)?)?$/iu', $line, $m ) ) {
				/* translators: %d: line number */
				$errors[] = sprintf( __( 'Line %d is not "name = length x width x height", e.g. "Small box = 20x15x10".', 'bulcommerce' ), $i + 1 );
				continue;
			}
			$size = array_map( static fn( $v ) => (float) str_replace( ',', '.', $v ), array( $m[2], $m[3], $m[4] ) );
			if ( min( $size ) <= 0 || max( $size ) > 500 ) {
				/* translators: %d: line number */
				$errors[] = sprintf( __( 'Line %d: the size must be between 0 and 500 cm.', 'bulcommerce' ), $i + 1 );
				continue;
			}
			$name = mb_substr( trim( $m[1] ), 0, 60 );
			if ( isset( $items[ mb_strtolower( $name ) ] ) ) {
				/* translators: %s: packaging name */
				$errors[] = sprintf( __( 'The packaging "%s" is there twice.', 'bulcommerce' ), $name );
				continue;
			}
			$items[ mb_strtolower( $name ) ] = array(
				'name' => $name,
				'l'    => round( $size[0], 1 ),
				'w'    => round( $size[1], 1 ),
				'h'    => round( $size[2], 1 ),
				'tare' => isset( $m[5] ) && '' !== $m[5] ? round( min( 50, (float) str_replace( ',', '.', $m[5] ) ), 3 ) : 0.0,
			);
		}
		return array(
			'items'  => array_values( $items ),
			'errors' => $errors,
		);
	}

	/** The list written back the one way it is read. */
	public static function format( array $items ): string {
		$lines = array();
		foreach ( $items as $item ) {
			$lines[] = $item['name'] . ' = ' . self::number( $item['l'] ) . 'x' . self::number( $item['w'] ) . 'x' . self::number( $item['h'] ) . ( $item['tare'] > 0 ? ' + ' . self::number( $item['tare'] ) : '' );
		}
		return implode( "\n", $lines );
	}

	/** @return array{name:string,l:float,w:float,h:float,tare:float}|null the packaging of that name */
	public static function find( array $items, string $name ): ?array {
		foreach ( $items as $item ) {
			if ( '' !== $name && mb_strtolower( $item['name'] ) === mb_strtolower( $name ) ) {
				return $item;
			}
		}
		return null;
	}

	private static function number( float $value ): string {
		return rtrim( rtrim( number_format( $value, 3, '.', '' ), '0' ), '.' );
	}
}
