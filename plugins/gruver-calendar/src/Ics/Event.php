<?php
/**
 * A single event from an iCalendar feed.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Ics;

/**
 * Times are wall-clock times as written in the feed ("floating"). They are carried in UTC so that formatting with
 * the UTC zone never shifts them. The end is exclusive: an all-day event on 7 March ends on 8 March, 00:00.
 */
final class Event {

	/**
	 * Wall-clock format used in the cache.
	 */
	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Create an event.
	 *
	 * @param string              $uid         Unique ID from the feed.
	 * @param string              $summary     Title.
	 * @param \DateTimeImmutable  $start       Start (wall-clock time in UTC).
	 * @param \DateTimeImmutable  $end         Exclusive end (wall-clock time in UTC).
	 * @param bool                $all_day     Whether the event has dates only.
	 * @param string              $location    Location, may be empty.
	 * @param string              $description Plain-text description, may be empty.
	 * @param string              $url         Link to the event, may be empty.
	 * @param bool                $yearly      Repeats every year (birthdays).
	 * @param ?\DateTimeImmutable $until      Last possible start of a yearly event.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly string $summary,
		public readonly \DateTimeImmutable $start,
		public readonly \DateTimeImmutable $end,
		public readonly bool $all_day = false,
		public readonly string $location = '',
		public readonly string $description = '',
		public readonly string $url = '',
		public readonly bool $yearly = false,
		public readonly ?\DateTimeImmutable $until = null,
	) {
	}

	/**
	 * A single occurrence of a recurring event: moved to another start, same duration, no longer recurring.
	 *
	 * @param \DateTimeImmutable $start New start.
	 */
	public function occurrence_at( \DateTimeImmutable $start ): self {
		return new self(
			$this->uid,
			$this->summary,
			$start,
			$start->add( $this->start->diff( $this->end ) ),
			$this->all_day,
			$this->location,
			$this->description,
			$this->url
		);
	}

	/**
	 * Whether the event covers more than one calendar day.
	 */
	public function is_multi_day(): bool {
		$last_day = $this->all_day || '00:00:00' === $this->end->format( 'H:i:s' )
			? $this->end->modify( '-1 second' )
			: $this->end;

		return $last_day->format( 'Y-m-d' ) > $this->start->format( 'Y-m-d' );
	}

	/**
	 * Array for the cache (no objects, so the option never needs unserialize with classes).
	 *
	 * @return array<string, string|bool|null>
	 */
	public function to_array(): array {
		return array(
			'uid'         => $this->uid,
			'summary'     => $this->summary,
			'start'       => $this->start->format( self::FORMAT ),
			'end'         => $this->end->format( self::FORMAT ),
			'all_day'     => $this->all_day,
			'location'    => $this->location,
			'description' => $this->description,
			'url'         => $this->url,
			'yearly'      => $this->yearly,
			'until'       => $this->until?->format( self::FORMAT ),
		);
	}

	/**
	 * Event from a cache entry, null if the entry is broken.
	 *
	 * @param mixed $data Entry written by to_array().
	 */
	public static function from_array( mixed $data ): ?self {
		if ( ! is_array( $data ) || ! isset( $data['start'], $data['end'] ) ) {
			return null;
		}
		$start = self::wall_time( $data['start'] );
		$end   = self::wall_time( $data['end'] );
		if ( null === $start || null === $end ) {
			return null;
		}

		return new self(
			(string) ( $data['uid'] ?? '' ),
			(string) ( $data['summary'] ?? '' ),
			$start,
			$end,
			(bool) ( $data['all_day'] ?? false ),
			(string) ( $data['location'] ?? '' ),
			(string) ( $data['description'] ?? '' ),
			(string) ( $data['url'] ?? '' ),
			(bool) ( $data['yearly'] ?? false ),
			isset( $data['until'] ) ? self::wall_time( $data['until'] ) : null
		);
	}

	/**
	 * Wall-clock time from the cache format.
	 *
	 * @param mixed $value Time as written by to_array().
	 */
	private static function wall_time( mixed $value ): ?\DateTimeImmutable {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$time = \DateTimeImmutable::createFromFormat( '!' . self::FORMAT, $value, new \DateTimeZone( 'UTC' ) );

		return false === $time ? null : $time;
	}
}
