<?php
/**
 * Date and time texts for events.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Render;

use GruVer\Calendar\Ics\Event;

/**
 * Formats wall-clock times without shifting them: they are carried in UTC and formatted with the UTC zone, in the
 * language of the site.
 */
final class Format {

	/**
	 * GruVer writes events without end as ending at 23:59 the same day; such an end is not shown.
	 */
	private const OPEN_END = '23:59';

	/**
	 * Format a wall-clock time.
	 *
	 * @param string             $format PHP date format.
	 * @param \DateTimeImmutable $time   Wall-clock time in UTC.
	 */
	public static function date( string $format, \DateTimeImmutable $time ): string {
		return (string) wp_date( $format, $time->getTimestamp(), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Current wall-clock time of the site, carried in UTC like event times.
	 */
	public static function now(): \DateTimeImmutable {
		return new \DateTimeImmutable( current_datetime()->format( 'Y-m-d H:i:s' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Short day, e.g. "Fri, Oct 23".
	 *
	 * @param \DateTimeImmutable $time Wall-clock time.
	 */
	public static function day( \DateTimeImmutable $time ): string {
		/* translators: date format for a day in the event list, see https://www.php.net/manual/datetime.format.php */
		return self::date( __( 'D, M j', 'gruver-calendar' ), $time );
	}

	/**
	 * Time in the format of the site.
	 *
	 * @param \DateTimeImmutable $time Wall-clock time.
	 */
	public static function time( \DateTimeImmutable $time ): string {
		return self::date( (string) get_option( 'time_format', 'H:i' ), $time );
	}

	/**
	 * When an event takes place, without the start day for single-day events (the list shows it separately).
	 *
	 * @param Event $event Event.
	 */
	public static function when( Event $event ): string {
		if ( $event->all_day ) {
			if ( ! $event->is_multi_day() ) {
				return __( 'All day', 'gruver-calendar' );
			}

			/* translators: a range, 1: start (day or time), 2: end (day or time) */
			return sprintf( __( '%1$s – %2$s', 'gruver-calendar' ), self::day( $event->start ), self::day( $event->end->modify( '-1 day' ) ) );
		}
		if ( $event->is_multi_day() ) {
			return sprintf(
				/* translators: 1: start day, 2: start time, 3: end day, 4: end time */
				__( '%1$s, %2$s – %3$s, %4$s', 'gruver-calendar' ),
				self::day( $event->start ),
				self::time( $event->start ),
				self::day( $event->end ),
				self::time( $event->end )
			);
		}
		if ( $event->end <= $event->start || self::OPEN_END === $event->end->format( 'H:i' ) ) {
			return self::time( $event->start );
		}

		/* translators: a range, 1: start (day or time), 2: end (day or time) */
		return sprintf( __( '%1$s – %2$s', 'gruver-calendar' ), self::time( $event->start ), self::time( $event->end ) );
	}
}
