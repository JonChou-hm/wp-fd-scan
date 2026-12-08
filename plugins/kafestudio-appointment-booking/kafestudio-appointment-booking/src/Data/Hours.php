<?php
/**
 * Weekly opening hours of each practitioner, and closures (holidays, blocked time).
 */

namespace KafeStudio\BookingDeposit\Data;

use KafeStudio\BookingDeposit\Domain\SlotFinder;
use KafeStudio\BookingDeposit\Install\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables ($wpdb->prefix . 'ksbd_…', never user input); every value goes through $wpdb->prepare(), insert() or update(). No object cache on purpose: bookings are always read fresh, so two clients never get the same time.

final class Hours {

	/** @var array<int,array<int,array<int,array{0:int,1:int}>>> staff → weekday → ranges */
	private static array $cache = [];

	/** @return array<int,array<int,array{0:int,1:int}>> weekday (1-7) → ranges */
	public static function week( int $staffId ): array {
		if ( ! isset( self::$cache[ $staffId ] ) ) {
			global $wpdb;
			$t    = Schema::table( 'hours' );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT weekday, start_min, end_min FROM $t WHERE staff_id = %d ORDER BY weekday, start_min", $staffId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$week = array_fill( 1, 7, [] );
			foreach ( $rows ?: [] as $r ) {
				$week[ (int) $r->weekday ][] = [ (int) $r->start_min, (int) $r->end_min ];
			}
			self::$cache[ $staffId ] = $week;
		}
		return self::$cache[ $staffId ];
	}

	/** @param array<int,array<int,array{0:int,1:int}>> $week */
	public static function replaceWeek( int $staffId, array $week ): void {
		global $wpdb;
		$t = Schema::table( 'hours' );
		$wpdb->delete( $t, [ 'staff_id' => $staffId ] );
		foreach ( $week as $day => $ranges ) {
			if ( $day < 1 || $day > 7 ) {
				continue;
			}
			foreach ( SlotFinder::normaliseRanges( $ranges ) as [ $a, $b ] ) {
				$wpdb->insert( $t, [ 'staff_id' => $staffId, 'weekday' => $day, 'start_min' => $a, 'end_min' => $b ] );
			}
		}
		unset( self::$cache[ $staffId ] );
	}

	// ------------------------------------------------------------------ closures

	/** @return array<int,object> Closures ending after now (staff 0 = everyone). */
	public static function closures( int $staffId = -1 ): array {
		global $wpdb;
		$t   = Schema::table( 'closures' );
		$now = Time::toDb( time() );
		if ( $staffId < 0 ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE end_utc > %s ORDER BY start_utc", $now ) ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE end_utc > %s AND staff_id IN (0, %d) ORDER BY start_utc", $now, $staffId ) ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** @return array<int,array{0:int,1:int}> */
	public static function closureIntervals( int $staffId, int $from, int $to ): array {
		global $wpdb;
		$t    = Schema::table( 'closures' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT start_utc, end_utc FROM $t WHERE staff_id IN (0, %d) AND start_utc < %s AND end_utc > %s", $staffId, Time::toDb( $to ), Time::toDb( $from ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( static fn( $r ) => [ Time::fromDb( $r->start_utc ), Time::fromDb( $r->end_utc ) ], $rows ?: [] );
	}

	public static function addClosure( int $staffId, int $start, int $end, string $reason ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'closures' ),
			[
				'staff_id'  => $staffId,
				'start_utc' => Time::toDb( $start ),
				'end_utc'   => Time::toDb( $end ),
				'reason'    => sanitize_text_field( $reason ),
			]
		);
	}

	public static function deleteClosure( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'closures' ), [ 'id' => $id ] );
	}
}
