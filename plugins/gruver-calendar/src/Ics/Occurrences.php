<?php
/**
 * Expands events into the occurrences of a period.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Ics;

/**
 * Yearly events (birthdays) get one occurrence per year. A birthday on 29 February falls on 28 February in years
 * without a leap day.
 */
final class Occurrences {

	/**
	 * Occurrences that overlap [from, to), sorted by start.
	 *
	 * @param Event[]            $events Events from the feed.
	 * @param \DateTimeImmutable $from   Start of the period (wall-clock time in UTC).
	 * @param \DateTimeImmutable $to     Exclusive end of the period.
	 * @return list<Event>
	 */
	public static function between( array $events, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		$result = array();
		foreach ( $events as $event ) {
			foreach ( self::occurrences( $event, $from, $to ) as $occurrence ) {
				if ( $occurrence->end > $from && $occurrence->start < $to ) {
					$result[] = $occurrence;
				}
			}
		}
		usort( $result, array( self::class, 'compare' ) );

		return $result;
	}

	/**
	 * The next events that have not ended yet.
	 *
	 * @param Event[]            $events Events from the feed.
	 * @param \DateTimeImmutable $now    Current wall-clock time in UTC.
	 * @param int                $limit  Maximum number of occurrences.
	 * @return list<Event>
	 */
	public static function upcoming( array $events, \DateTimeImmutable $now, int $limit ): array {
		$horizon = $now->modify( '+1 year' );
		foreach ( $events as $event ) {
			if ( ! $event->yearly && $event->end > $horizon ) {
				$horizon = $event->end;
			}
		}

		return array_slice( self::between( $events, $now, $horizon->modify( '+1 day' ) ), 0, max( 0, $limit ) );
	}

	/**
	 * First and last day covered by the events, used to limit month navigation.
	 *
	 * @param Event[] $events Events from the feed.
	 * @return ?array{first: \DateTimeImmutable, last: \DateTimeImmutable}
	 */
	public static function range( array $events ): ?array {
		$first = null;
		$last  = null;
		foreach ( $events as $event ) {
			if ( $event->yearly ) {
				continue;
			}
			$first = null === $first || $event->start < $first ? $event->start : $first;
			$last  = null === $last || $event->end > $last ? $event->end : $last;
		}

		return null === $first || null === $last ? null : array(
			'first' => $first,
			'last'  => $last,
		);
	}

	/**
	 * Occurrences of one event that may touch the period.
	 *
	 * @param Event              $event Event.
	 * @param \DateTimeImmutable $from  Start of the period.
	 * @param \DateTimeImmutable $to    Exclusive end of the period.
	 * @return list<Event>
	 */
	private static function occurrences( Event $event, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		if ( ! $event->yearly ) {
			return array( $event );
		}
		$month       = (int) $event->start->format( 'n' );
		$day         = (int) $event->start->format( 'j' );
		$occurrences = array();
		$first_year  = max( (int) $event->start->format( 'Y' ), (int) $from->format( 'Y' ) - 1 );
		$last_year   = (int) $to->format( 'Y' );
		for ( $year = $first_year; $year <= $last_year; $year++ ) {
			$start = $event->start->setDate( $year, $month, checkdate( $month, $day, $year ) ? $day : 28 );
			if ( null !== $event->until && $start > $event->until ) {
				break;
			}
			$occurrences[] = $event->occurrence_at( $start );
		}

		return $occurrences;
	}

	/**
	 * Order by start, all-day events first, then by title.
	 *
	 * @param Event $a First event.
	 * @param Event $b Second event.
	 */
	private static function compare( Event $a, Event $b ): int {
		return array( $a->start->format( 'Y-m-d' ), ! $a->all_day, $a->start, $a->summary )
			<=> array( $b->start->format( 'Y-m-d' ), ! $b->all_day, $b->start, $b->summary );
	}
}
