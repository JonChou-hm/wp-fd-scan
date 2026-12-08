<?php
/**
 * An amount written in Bulgarian words for documents: "сто двадесет и пет евро и 50 цента".
 *
 * The whole part is in words with the grammatical gender of the currency (евро is
 * neuter, лев masculine); the cents stay in figures, as usual on Bulgarian documents.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class AmountInWords {

	private const UNITS = array(
		'm' => array( 'нула', 'един', 'два', 'три', 'четири', 'пет', 'шест', 'седем', 'осем', 'девет' ),
		'f' => array( 'нула', 'една', 'две', 'три', 'четири', 'пет', 'шест', 'седем', 'осем', 'девет' ),
		'n' => array( 'нула', 'едно', 'две', 'три', 'четири', 'пет', 'шест', 'седем', 'осем', 'девет' ),
	);

	private const TEENS = array( 'десет', 'единадесет', 'дванадесет', 'тринадесет', 'четиринадесет', 'петнадесет', 'шестнадесет', 'седемнадесет', 'осемнадесет', 'деветнадесет' );

	private const TENS = array( 2 => 'двадесет', 'тридесет', 'четиридесет', 'петдесет', 'шестдесет', 'седемдесет', 'осемдесет', 'деветдесет' );

	private const HUNDREDS = array( 1 => 'сто', 'двеста', 'триста', 'четиристотин', 'петстотин', 'шестстотин', 'седемстотин', 'осемстотин', 'деветстотин' );

	/**
	 * "Словом" text for an amount in minor units, or '' for a currency without Bulgarian words.
	 */
	public static function text( int $minor, string $currency ): string {
		$minor = abs( $minor );
		$whole = intdiv( $minor, 100 );
		$cents = $minor % 100;
		switch ( strtoupper( $currency ) ) {
			case 'EUR':
				return self::number( $whole, 'n' ) . ' евро и ' . sprintf( '%02d', $cents ) . ' ' . ( 1 === $cents ? 'цент' : 'цента' );
			case 'BGN':
				return self::number( $whole, 'm' ) . ' ' . ( 1 === $whole ? 'лев' : 'лева' ) . ' и ' . sprintf( '%02d', $cents ) . ' ' . ( 1 === $cents ? 'стотинка' : 'стотинки' );
			default:
				return '';
		}
	}

	/** A whole number in words; $gender is m, f or n (it matters for 1 and 2). */
	public static function number( int $n, string $gender = 'm' ): string {
		if ( 0 === $n ) {
			return 'нула';
		}
		$groups = array(); // [words, is a single word]
		$scales = array(
			1000000000 => array( 'милиард', 'милиарда', 'm' ),
			1000000    => array( 'милион', 'милиона', 'm' ),
			1000       => array( 'хиляда', 'хиляди', 'f' ),
		);
		foreach ( $scales as $size => [ $one, $many, $scale_gender ] ) {
			$count = intdiv( $n, $size );
			$n    %= $size;
			if ( 0 === $count ) {
				continue;
			}
			if ( 1000 === $size && 1 === $count ) {
				$groups[] = array( 'хиляда', true );
				continue;
			}
			[ $words, $single ] = self::group( $count, $scale_gender );
			$groups[]           = array( $words . ' ' . ( 1 === $count ? $one : $many ), $single );
		}
		if ( $n > 0 ) {
			[ $words, $single ] = self::group( $n, $gender );
			// "и" joins the last group to the higher ones when that group is a single word: "хиляда и сто", "две хиляди и пет".
			if ( $groups && $single ) {
				$words = 'и ' . $words;
			}
			$groups[] = array( $words, $single );
		}
		return implode( ' ', array_column( $groups, 0 ) );
	}

	/**
	 * Words for 1–999 and whether they are a single word (so an "и" goes before them).
	 *
	 * @return array{0:string,1:bool}
	 */
	private static function group( int $n, string $gender ): array {
		$hundreds = intdiv( $n, 100 );
		$rest     = $n % 100;
		$parts    = array();
		if ( $hundreds ) {
			$parts[] = self::HUNDREDS[ $hundreds ];
		}
		if ( $rest ) {
			$tens  = intdiv( $rest, 10 );
			$units = $rest % 10;
			if ( $rest < 10 ) {
				$tail = array( self::UNITS[ $gender ][ $rest ] );
			} elseif ( $rest < 20 ) {
				$tail = array( self::TEENS[ $rest - 10 ] );
			} elseif ( 0 === $units ) {
				$tail = array( self::TENS[ $tens ] );
			} else {
				$tail = array( self::TENS[ $tens ], 'и', self::UNITS[ $gender ][ $units ] );
			}
			if ( $hundreds && 1 === count( $tail ) ) {
				array_unshift( $tail, 'и' ); // "сто и пет", "сто и двадесет"
			}
			$parts = array_merge( $parts, $tail );
		}
		$single = 1 === count( $parts );
		return array( implode( ' ', $parts ), $single );
	}
}
