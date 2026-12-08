<?php
/**
 * Interval overlap, half-open [start, end): an appointment ending at 10:00 does not
 * overlap one starting at 10:00.
 */

namespace KafeStudio\BookingDeposit\Domain;

defined( 'ABSPATH' ) || exit;

final class Overlap {

	public static function between( int $aStart, int $aEnd, int $bStart, int $bEnd ): bool {
		return $aStart < $bEnd && $aEnd > $bStart;
	}

	/** @param array<int,array{0:int,1:int}> $intervals */
	public static function any( int $start, int $end, array $intervals ): bool {
		foreach ( $intervals as $i ) {
			if ( self::between( $start, $end, (int) $i[0], (int) $i[1] ) ) {
				return true;
			}
		}
		return false;
	}
}
