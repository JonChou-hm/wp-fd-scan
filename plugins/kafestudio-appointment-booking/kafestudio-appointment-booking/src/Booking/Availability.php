<?php
/**
 * Free slots, as offered on the booking page: opening hours of the practitioner, minus
 * bookings, closures and the busy times added by extensions (ksbd_busy_intervals), within the minimum notice and the
 * booking horizon.
 */

namespace KafeStudio\BookingDeposit\Booking;

use KafeStudio\BookingDeposit\Data\Bookings;
use KafeStudio\BookingDeposit\Data\Hours;
use KafeStudio\BookingDeposit\Data\Services;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Domain\SlotFinder;
use KafeStudio\BookingDeposit\Domain\WeeklyHours;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

final class Availability {

	/** First bookable instant (minimum notice). */
	public static function earliest(): int {
		return time() + (int) Settings::get( 'min_notice_hours' ) * 3600;
	}

	/** Last bookable day (horizon). */
	public static function lastDay(): string {
		return ( new \DateTimeImmutable( 'now', Time::tz() ) )->modify( '+' . (int) Settings::get( 'horizon_days' ) . ' days' )->format( 'Y-m-d' );
	}

	/** Practitioners to consider: one, or all those who perform the service (0 = no preference). */
	public static function staffFor( object $service, int $staffId ): array {
		$eligible = Services::staffIds( $service );
		if ( $staffId ) {
			return in_array( $staffId, $eligible, true ) ? [ $staffId ] : [];
		}
		return $eligible;
	}

	/**
	 * Number of free slots per day between two local dates (at most 62 days).
	 *
	 * @return array<string,int>
	 */
	public static function days( object $service, int $staffId, string $from, string $to ): array {
		$tz    = Time::tz();
		$first = max( $from, Time::today() );
		$last  = min( $to, self::lastDay() );
		if ( $first > $last ) {
			return [];
		}
		$start = ( new \DateTimeImmutable( $first . ' 00:00:00', $tz ) )->getTimestamp();
		$end   = ( new \DateTimeImmutable( $last . ' 00:00:00', $tz ) )->modify( '+1 day' )->getTimestamp();
		$out   = [];
		foreach ( self::staffFor( $service, $staffId ) as $sid ) {
			$busy = Bookings::unavailable( $sid, $start, $end + 86400 );
			$day  = $first;
			for ( $i = 0; $i < 62 && $day <= $last; $i++ ) {
				$n = count( self::compute( $service, $sid, $day, $busy ) );
				if ( $n ) {
					$out[ $day ] = ( $out[ $day ] ?? 0 ) + $n;
				}
				$day = ( new \DateTimeImmutable( $day . ' 12:00:00', $tz ) )->modify( '+1 day' )->format( 'Y-m-d' );
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Free slots of a day. With « no preference », each time is given to the first
	 * practitioner free at that time.
	 *
	 * @return array<int,array{start:int,staff:int}>
	 */
	public static function slots( object $service, int $staffId, string $day, int $excludeBookingId = 0 ): array {
		if ( $day < Time::today() || $day > self::lastDay() ) {
			return [];
		}
		$tz    = Time::tz();
		$start = ( new \DateTimeImmutable( $day . ' 00:00:00', $tz ) )->getTimestamp();
		$out   = [];
		foreach ( self::staffFor( $service, $staffId ) as $sid ) {
			$busy = Bookings::unavailable( $sid, $start - 86400, $start + 2 * 86400, $excludeBookingId );
			foreach ( self::compute( $service, $sid, $day, $busy ) as $ts ) {
				if ( ! isset( $out[ $ts ] ) ) {
					$out[ $ts ] = [ 'start' => $ts, 'staff' => $sid ];
				}
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * Is this start time offered? Returns the practitioner who would take it (0 = no).
	 */
	public static function check( object $service, int $staffId, int $start, int $excludeBookingId = 0 ): int {
		foreach ( self::slots( $service, $staffId, Time::day( $start ), $excludeBookingId ) as $slot ) {
			if ( $slot['start'] === $start ) {
				return $slot['staff'];
			}
		}
		return 0;
	}

	/** @return int[] */
	private static function compute( object $service, int $staffId, string $day, array $busy ): array {
		$week = Hours::week( $staffId );
		return SlotFinder::forDay(
			$day,
			$week[ WeeklyHours::weekday( $day ) ] ?? [],
			(int) $service->duration,
			(int) $service->buffer,
			(int) Settings::get( 'step' ),
			$busy,
			self::earliest(),
			Time::tz()
		);
	}
}
