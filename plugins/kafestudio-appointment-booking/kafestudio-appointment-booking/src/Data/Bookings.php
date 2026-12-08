<?php
/**
 * Bookings table. Two bookings of the same practitioner never overlap (buffer time
 * included): insertion and moving take a MySQL lock per practitioner, check, then write.
 *
 * Statuses: confirmed, completed, no_show, cancelled. Extensions may add others: the
 * ksbd_occupying_statuses and ksbd_held_statuses filters say which of them hold their slot.
 */

namespace KafeStudio\BookingDeposit\Data;

use KafeStudio\BookingDeposit\Install\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables ($wpdb->prefix . 'ksbd_…', never user input); every value goes through $wpdb->prepare(), insert() or update(). No object cache on purpose: bookings are always read fresh, so two clients never get the same time.

final class Bookings {

	public static function find( int $id ): ?object {
		global $wpdb;
		$t = Schema::table( 'bookings' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function byToken( string $token ): ?object {
		global $wpdb;
		$t = Schema::table( 'bookings' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE token = %s", $token ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function update( int $id, array $fields ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'bookings' ), $fields, [ 'id' => $id ] );
	}

	/**
	 * Changes the status only if it is still one of $from (no double confirmation, no
	 * confirmation of a booking cancelled meanwhile). Returns true when it changed.
	 */
	public static function transition( int $id, array $from, string $to, array $fields = [] ): bool {
		global $wpdb;
		$t      = Schema::table( 'bookings' );
		$fields = array_merge( $fields, [ 'status' => $to ] );
		$set    = [];
		$args   = [];
		foreach ( $fields as $k => $v ) {
			$set[]  = null === $v ? "`$k` = NULL" : "`$k` = %s";
			if ( null !== $v ) {
				$args[] = $v;
			}
		}
		$in   = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$args = array_merge( $args, [ $id ], $from );
		$sql  = "UPDATE $t SET " . implode( ', ', $set ) . " WHERE id = %d AND status IN ($in)";
		return (bool) $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Condition « this booking occupies its slot », as SQL with placeholders and its values.
	 * Extensions add statuses (ksbd_occupying_statuses), or statuses that hold the slot only for a
	 * while after the booking was made (ksbd_held_statuses: status => minutes).
	 *
	 * @return array{0:string,1:array}
	 */
	private static function occupying(): array {
		$statuses = array_values( array_unique( array_map( 'strval', (array) apply_filters( 'ksbd_occupying_statuses', [ 'confirmed', 'completed', 'no_show' ] ) ) ) );
		$parts    = [ 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')' ];
		$args     = $statuses;
		foreach ( (array) apply_filters( 'ksbd_held_statuses', [] ) as $status => $minutes ) {
			$parts[] = '(status = %s AND created_at > %s)';
			$args[]  = (string) $status;
			$args[]  = Time::toDb( time() - max( 1, (int) $minutes ) * 60 );
		}
		return [ '(' . implode( ' OR ', $parts ) . ')', $args ];
	}

	/** @return array<int,array{0:int,1:int}> Occupied intervals of a practitioner (buffer included). */
	public static function busy( int $staffId, int $from, int $to, int $excludeId = 0 ): array {
		global $wpdb;
		$t    = Schema::table( 'bookings' );
		[ $occupying, $occupyingArgs ] = self::occupying();
		$sql  = "SELECT start_utc, block_end_utc FROM $t WHERE staff_id = %d AND id <> %d AND start_utc < %s AND block_end_utc > %s AND " . $occupying;
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( [ $staffId, $excludeId, Time::toDb( $to ), Time::toDb( $from ) ], $occupyingArgs ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array_map( static fn( $r ) => [ Time::fromDb( $r->start_utc ), Time::fromDb( $r->block_end_utc ) ], $rows ?: [] );
	}

	/** Everything that makes a practitioner unavailable: bookings, closures, and what extensions add. */
	public static function unavailable( int $staffId, int $from, int $to, int $excludeId = 0 ): array {
		$busy = array_merge( self::busy( $staffId, $from, $to, $excludeId ), Hours::closureIntervals( $staffId, $from, $to ) );
		return (array) apply_filters( 'ksbd_busy_intervals', $busy, $staffId, $from, $to );
	}

	/**
	 * Inserts the booking if its slot (buffer included) is free. $force skips the check
	 * (appointment added by the practitioner on purpose).
	 *
	 * @return int Booking id, 0 when the slot is taken.
	 */
	public static function insertIfFree( array $row, bool $force = false ): int {
		global $wpdb;
		$staff = (int) $row['staff_id'];
		$lock  = 'ksbd_staff_' . $staff . '_' . $wpdb->prefix;
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
			return 0;
		}
		try {
			$start = Time::fromDb( $row['start_utc'] );
			$end   = Time::fromDb( $row['block_end_utc'] );
			if ( ! $force && self::unavailableNow( $staff, $start, $end, 0 ) ) {
				return 0;
			}
			$ok = $wpdb->insert( Schema::table( 'bookings' ), $row );
			return $ok ? (int) $wpdb->insert_id : 0;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/** Moves a booking if the new slot is free. */
	public static function moveIfFree( object $booking, int $start, int $end, int $blockEnd, int $staffId, bool $force = false ): bool {
		global $wpdb;
		$lock = 'ksbd_staff_' . $staffId . '_' . $wpdb->prefix;
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
			return false;
		}
		try {
			if ( ! $force && self::unavailableNow( $staffId, $start, $blockEnd, (int) $booking->id ) ) {
				return false;
			}
			self::update(
				(int) $booking->id,
				[
					'staff_id'          => $staffId,
					'start_utc'         => Time::toDb( $start ),
					'end_utc'           => Time::toDb( $end ),
					'block_end_utc'     => Time::toDb( $blockEnd ),
					'reminder_email_at' => null,
				] + (array) apply_filters( 'ksbd_move_fields', [], $booking )
			);
			return true;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/** Bookings and closures only (no external calendar): checked under lock, must be fast. */
	private static function unavailableNow( int $staff, int $start, int $end, int $excludeId ): bool {
		$busy = array_merge( self::busy( $staff, $start, $end, $excludeId ), Hours::closureIntervals( $staff, $start, $end ) );
		foreach ( $busy as [ $a, $b ] ) {
			if ( $start < $b && $end > $a ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Bookings between two dates, for the agenda.
	 *
	 * @return array<int,object>
	 */
	public static function between( int $from, int $to, int $staffId = 0, bool $withCancelled = true ): array {
		global $wpdb;
		$t     = Schema::table( 'bookings' );
		$sql   = "SELECT * FROM $t WHERE start_utc >= %s AND start_utc < %s";
		$args  = [ Time::toDb( $from ), Time::toDb( $to ) ];
		if ( $staffId ) {
			$sql   .= ' AND staff_id = %d';
			$args[] = $staffId;
		}
		if ( ! $withCancelled ) {
			$sql .= " AND status <> 'cancelled'";
		}
		$sql .= ' ORDER BY start_utc, id';
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Confirmed bookings starting between now and $until, whose reminder ($column) was not sent. */
	public static function toRemind( string $column, int $until ): array {
		global $wpdb;
		// A « reminder_…_at » column of the table (the e-mail one here; extensions add others).
		if ( ! preg_match( '/^reminder_[a-z]+_at$/', $column ) ) {
			return [];
		}
		$t = Schema::table( 'bookings' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status = 'confirmed' AND $column IS NULL AND start_utc > %s AND start_utc <= %s ORDER BY start_utc LIMIT 50", Time::toDb( time() ), Time::toDb( $until ) ) ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Counts per status from today on (dashboard). */
	public static function upcomingCount(): int {
		global $wpdb;
		$t = Schema::table( 'bookings' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE status = 'confirmed' AND start_utc >= %s", Time::toDb( time() ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
