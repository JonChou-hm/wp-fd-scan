<?php
/**
 * Opening hours of a week: for each weekday (1 = Monday … 7 = Sunday), an opening time,
 * a closing time and an optional break. Stored as ranges in minutes after midnight.
 */

namespace KafeStudio\BookingDeposit\Domain;

defined( 'ABSPATH' ) || exit;

final class WeeklyHours {

	/** « 09:30 » → 570 ; null when the text is not a valid time. */
	public static function toMinutes( string $hhmm ): ?int {
		if ( ! preg_match( '/^([01]?\d|2[0-3])[:hH]([0-5]\d)$/', trim( $hhmm ), $m ) ) {
			if ( preg_match( '/^([01]?\d|2[0-3])\s*[hH]?$/', trim( $hhmm ), $m ) ) {
				return (int) $m[1] * 60;
			}
			if ( '24:00' === trim( $hhmm ) ) {
				return 1440;
			}
			return null;
		}
		return (int) $m[1] * 60 + (int) $m[2];
	}

	/** 570 → « 09:30 ». */
	public static function toText( int $minutes ): string {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Ranges of one day from a simple form: open, close, optional break.
	 *
	 * @return array{0:array<int,array{0:int,1:int}>,1:?string} Ranges and an error code
	 *         ('invalid', 'order', 'break') or null.
	 */
	public static function rangesFromForm( string $open, string $close, string $breakStart = '', string $breakEnd = '' ): array {
		$o = self::toMinutes( $open );
		$c = self::toMinutes( $close );
		if ( null === $o || null === $c ) {
			return [ [], 'invalid' ];
		}
		if ( $o >= $c ) {
			return [ [], 'order' ];
		}
		if ( '' === trim( $breakStart ) && '' === trim( $breakEnd ) ) {
			return [ [ [ $o, $c ] ], null ];
		}
		$bs = self::toMinutes( $breakStart );
		$be = self::toMinutes( $breakEnd );
		if ( null === $bs || null === $be || $bs >= $be || $bs <= $o || $be >= $c ) {
			return [ [ [ $o, $c ] ], 'break' ];
		}
		return [ [ [ $o, $bs ], [ $be, $c ] ], null ];
	}

	/**
	 * Back to the form: [open, close, breakStart, breakEnd] (texts, '' when absent).
	 *
	 * @param array<int,array{0:int,1:int}> $ranges
	 * @return array{0:string,1:string,2:string,3:string}
	 */
	public static function formFromRanges( array $ranges ): array {
		$ranges = SlotFinder::normaliseRanges( $ranges );
		if ( ! $ranges ) {
			return [ '', '', '', '' ];
		}
		$first = $ranges[0];
		$last  = $ranges[ count( $ranges ) - 1 ];
		if ( 1 === count( $ranges ) ) {
			return [ self::toText( $first[0] ), self::toText( $first[1] ), '', '' ];
		}
		return [ self::toText( $first[0] ), self::toText( $last[1] ), self::toText( $first[1] ), self::toText( $ranges[1][0] ) ];
	}

	/** ISO weekday (1 = Monday … 7 = Sunday) of a local date Y-m-d. */
	public static function weekday( string $day ): int {
		return (int) ( new \DateTimeImmutable( $day . ' 12:00:00', new \DateTimeZone( 'UTC' ) ) )->format( 'N' );
	}
}
