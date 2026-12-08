<?php
/**
 * Free time slots of one day. Pure PHP (no WordPress): tested by tests/run.php.
 *
 * A slot is offered when:
 * - the appointment itself fits inside an opening range of the day (the buffer may overflow
 *   the closing time: tidying up after the last client does not block the slot);
 * - the appointment AND its buffer touch no busy interval (other bookings, time off, external
 *   calendar);
 * - it starts no earlier than $earliest (minimum notice).
 *
 * Starts are aligned on $step minutes from the beginning of each opening range.
 * Times: local wall-clock minutes for opening ranges, UTC timestamps for everything else.
 * Daylight saving time is handled by DateTimeImmutable in the given time zone.
 */

namespace KafeStudio\BookingDeposit\Domain;

defined( 'ABSPATH' ) || exit;

final class SlotFinder {

	/**
	 * @param string                       $day      Local date, Y-m-d.
	 * @param array<int,array{0:int,1:int}> $ranges   Opening ranges of that day, in minutes after midnight.
	 * @param array<int,array{0:int,1:int}> $busy     Busy intervals [start, end), UTC timestamps.
	 * @return int[] Start timestamps (UTC), ascending.
	 */
	public static function forDay(
		string $day,
		array $ranges,
		int $duration,
		int $buffer,
		int $step,
		array $busy,
		int $earliest,
		\DateTimeZone $tz
	): array {
		if ( $duration <= 0 || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return [];
		}
		$step   = max( 5, $step );
		$buffer = max( 0, $buffer );
		$slots  = [];
		foreach ( self::normaliseRanges( $ranges ) as [ $open, $close ] ) {
			$rangeEnd = self::at( $day, $close, $tz );
			for ( $m = $open; $m + $duration <= $close; $m += $step ) {
				$start = self::at( $day, $m, $tz );
				$end   = $start + $duration * 60;
				if ( $start < $earliest || $end > $rangeEnd ) {
					continue;
				}
				if ( Overlap::any( $start, $end + $buffer * 60, $busy ) ) {
					continue;
				}
				$slots[ $start ] = $start;
			}
		}
		ksort( $slots );
		return array_values( $slots );
	}

	/** Timestamp of a local wall-clock time (minutes after midnight) on a given day. */
	public static function at( string $day, int $minutes, \DateTimeZone $tz ): int {
		$d = new \DateTimeImmutable( $day . ' 00:00:00', $tz );
		return $d->setTime( intdiv( $minutes, 60 ), $minutes % 60 )->getTimestamp();
	}

	/**
	 * Sorted, valid ranges (start < end, inside the day), overlapping ranges merged.
	 *
	 * @param array<int,array{0:int,1:int}> $ranges
	 * @return array<int,array{0:int,1:int}>
	 */
	public static function normaliseRanges( array $ranges ): array {
		$clean = [];
		foreach ( $ranges as $r ) {
			$a = (int) ( $r[0] ?? 0 );
			$b = (int) ( $r[1] ?? 0 );
			if ( $a >= 0 && $b <= 1440 && $a < $b ) {
				$clean[] = [ $a, $b ];
			}
		}
		usort( $clean, static fn( $x, $y ) => $x[0] <=> $y[0] );
		$merged = [];
		foreach ( $clean as $r ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $r[0] <= $merged[ $last ][1] ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $r[1] );
			} else {
				$merged[] = $r;
			}
		}
		return $merged;
	}
}
