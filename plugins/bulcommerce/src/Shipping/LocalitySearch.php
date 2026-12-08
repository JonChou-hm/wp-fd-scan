<?php
/**
 * Fast in-memory search over a courier's localities (or offices) for the
 * checkout typeahead. Works for Cyrillic or Latin input.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class LocalitySearch {

	/**
	 * Ranking: exact name, then prefix, then word start, then substring; within
	 * each, bigger places first (more courier offices, district centres), then
	 * shorter names.
	 *
	 * @param array<int,array{id:int|string,name:string,name_en?:string,post_code?:string,region?:string,offices?:int}> $items
	 * @return array<int,array> best matches first
	 */
	public static function search( array $items, string $query, int $limit = 20 ): array {
		$q = self::normalize( $query );
		if ( mb_strlen( $q ) < 2 && ! ctype_digit( $q ) ) {
			return array();
		}

		$scored = array();
		foreach ( $items as $index => $item ) {
			$names = array( self::normalize( $item['name'] ) );
			if ( ! empty( $item['name_en'] ) ) {
				$names[] = self::normalize( $item['name_en'] );
			}
			$score = null;
			foreach ( $names as $name ) {
				if ( $name === $q ) {
					$score = 0;
				} elseif ( str_starts_with( $name, $q ) ) {
					$score = min( $score ?? 1, 1 );
				} elseif ( str_contains( $name, ' ' . $q ) || str_contains( $name, '-' . $q ) ) {
					$score = min( $score ?? 2, 2 );
				} elseif ( str_contains( $name, $q ) ) {
					$score = min( $score ?? 3, 3 );
				}
			}
			if ( null === $score && ! empty( $item['post_code'] ) && str_starts_with( (string) $item['post_code'], $q ) ) {
				$score = 1;
			}
			if ( null !== $score ) {
				$centre   = isset( $item['region'] ) && self::normalize( (string) $item['region'] ) === $names[0] ? 0 : 1;
				$scored[] = array( $score, - (int) ( $item['offices'] ?? 0 ), $centre, mb_strlen( $item['name'] ), $item['name'], $index );
			}
		}
		usort( $scored, static fn( $a, $b ) => $a <=> $b );

		return array_map( static fn( $s ) => $items[ $s[5] ], array_slice( $scored, 0, $limit ) );
	}

	public static function normalize( string $text ): string {
		$text = mb_strtolower( trim( $text ) );
		$text = preg_replace( '/^(гр|с|град|село|gr|s)\.?\s+/u', '', $text ) ?? $text;
		$text = str_replace( array( 'ѝ', 'ё' ), array( 'и', 'е' ), $text );
		return preg_replace( '/\s+/u', ' ', $text ) ?? $text;
	}
}
