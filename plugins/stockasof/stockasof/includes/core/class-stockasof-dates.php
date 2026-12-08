<?php
/**
 * Dates: store days, their ends in UTC, the next daily check and month ends.
 *
 * Pure logic, no WordPress: tested in tests/unit/dates-test.php.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every row is stored in UTC; a day in the report is a day in the store's time zone.
 */
class StockAsOf_Dates {

	/**
	 * The time now (Unix). The filter "stockasof_now" lets tests set the clock.
	 *
	 * @return int
	 */
	public static function now() {
		$now = function_exists( 'apply_filters' ) ? apply_filters( 'stockasof_now', time() ) : time();
		return (int) $now;
	}

	/**
	 * Whether a value is a real date written as YYYY-MM-DD.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_ymd( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * The last second of a store day, in UTC.
	 *
	 * @param string       $ymd Store day, YYYY-MM-DD.
	 * @param DateTimeZone $tz  Store time zone.
	 * @return string UTC "Y-m-d H:i:s".
	 */
	public static function day_end_utc( $ymd, DateTimeZone $tz ) {
		$end = new DateTime( $ymd . ' 23:59:59', $tz );
		$end->setTimezone( new DateTimeZone( 'UTC' ) );
		return $end->format( 'Y-m-d H:i:s' );
	}

	/**
	 * The store day a moment falls on.
	 *
	 * @param int          $ts Unix time.
	 * @param DateTimeZone $tz Store time zone.
	 * @return string YYYY-MM-DD.
	 */
	public static function local_day( $ts, DateTimeZone $tz ) {
		$d = new DateTime( '@' . (int) $ts );
		$d->setTimezone( $tz );
		return $d->format( 'Y-m-d' );
	}

	/**
	 * The store day of a UTC "Y-m-d H:i:s" time.
	 *
	 * @param string       $utc UTC time.
	 * @param DateTimeZone $tz  Store time zone.
	 * @return string YYYY-MM-DD.
	 */
	public static function local_day_of_utc( $utc, DateTimeZone $tz ) {
		return self::local_day( self::utc_ts( $utc ), $tz );
	}

	/**
	 * Unix time of a UTC "Y-m-d H:i:s".
	 *
	 * @param string $utc UTC time.
	 * @return int
	 */
	public static function utc_ts( $utc ) {
		$d = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
		return (int) $d->format( 'U' );
	}

	/**
	 * UTC "Y-m-d H:i:s" of a Unix time.
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	public static function utc( $ts ) {
		return gmdate( 'Y-m-d H:i:s', (int) $ts );
	}

	/**
	 * The next time the daily check runs: today at that store time if still ahead, else tomorrow.
	 *
	 * @param int          $now     Unix time now.
	 * @param DateTimeZone $tz      Store time zone.
	 * @param string       $hhmm    Store time, "HH:MM".
	 * @return int Unix time.
	 */
	public static function next_daily( $now, DateTimeZone $tz, $hhmm ) {
		$hhmm = self::valid_time( $hhmm ) ? $hhmm : '23:30';
		$day  = self::local_day( $now, $tz );
		$at   = new DateTime( $day . ' ' . $hhmm . ':00', $tz );
		if ( (int) $at->format( 'U' ) <= (int) $now ) {
			$next = new DateTime( $day . ' 12:00:00', $tz );
			$next->modify( '+1 day' );
			$at = new DateTime( $next->format( 'Y-m-d' ) . ' ' . $hhmm . ':00', $tz );
		}
		return (int) $at->format( 'U' );
	}

	/**
	 * Whether a value is a time of day "HH:MM" on a quarter hour.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function valid_time( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^([01]\d|2[0-3]):(00|15|30|45)$/', $value );
	}

	/**
	 * Month ends (YYYY-MM-DD) strictly before a store day, newest first, at most $count of them.
	 *
	 * @param string $before_ymd Store day; month ends on or after it are left out.
	 * @param int    $count      How many.
	 * @return string[]
	 */
	public static function month_ends_before( $before_ymd, $count ) {
		$out    = array();
		$cursor = new DateTime( substr( $before_ymd, 0, 7 ) . '-01', new DateTimeZone( 'UTC' ) );
		$cursor->modify( '-1 day' ); // The last day of the month before.
		while ( count( $out ) < (int) $count ) {
			$out[] = $cursor->format( 'Y-m-d' );
			$cursor = new DateTime( $cursor->format( 'Y-m' ) . '-01', new DateTimeZone( 'UTC' ) );
			$cursor->modify( '-1 day' );
		}
		return $out;
	}

	/**
	 * Whether a store day is the last day of its month.
	 *
	 * @param string $ymd YYYY-MM-DD.
	 * @return bool
	 */
	public static function is_month_end( $ymd ) {
		if ( ! self::is_ymd( $ymd ) ) {
			return false;
		}
		$d = new DateTime( $ymd, new DateTimeZone( 'UTC' ) );
		return $d->format( 't' ) === $d->format( 'd' );
	}
}
