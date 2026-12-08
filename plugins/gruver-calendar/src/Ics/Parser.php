<?php
/**
 * Reads the iCalendar feed of a GruVer organisation calendar.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Ics;

/**
 * Supports what GruVer writes (RFC 5545): VEVENT with DTSTART/DTEND as date, as wall-clock time with TZID or as UTC,
 * DURATION, folded lines, escaped text and the yearly RRULE of birthdays. Other recurrence rules show the first
 * occurrence only, cancelled events are skipped.
 *
 * Times with TZID stay wall-clock times as written, UTC times are converted into the local zone of the site.
 */
final class Parser {

	/**
	 * Create a parser.
	 *
	 * @param \DateTimeZone $local Zone that UTC times (suffix Z) are converted into.
	 */
	public function __construct( private readonly \DateTimeZone $local ) {
	}

	/**
	 * Parse a feed.
	 *
	 * @param string $ics Feed content.
	 * @return array{name: string, events: list<Event>}
	 * @throws ParseException If the content is no calendar.
	 */
	public function parse( string $ics ): array {
		$ics = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $ics );
		$ics = str_replace( array( "\r\n", "\r" ), "\n", $ics );
		$ics = (string) preg_replace( "/\n[ \t]/", '', $ics );
		if ( ! preg_match( '/^BEGIN:VCALENDAR\s*$/mi', $ics ) ) {
			throw new ParseException( 'The feed contains no calendar.' );
		}

		$name       = '';
		$events     = array();
		$components = array();
		$properties = array();
		foreach ( explode( "\n", $ics ) as $line ) {
			$property = self::content_line( $line );
			if ( null === $property ) {
				continue;
			}
			if ( 'BEGIN' === $property['name'] ) {
				$components[] = strtoupper( $property['value'] );
				if ( 'VEVENT' === end( $components ) ) {
					$properties = array();
				}
				continue;
			}
			if ( 'END' === $property['name'] ) {
				if ( 'VEVENT' === array_pop( $components ) ) {
					$event = $this->event( $properties );
					if ( null !== $event ) {
						$events[] = $event;
					}
				}
				continue;
			}
			$current = end( $components );
			if ( 'VEVENT' === $current ) {
				$properties[ $property['name'] ] ??= $property;
			} elseif ( 'VCALENDAR' === $current && ( 'X-WR-CALNAME' === $property['name'] || ( 'NAME' === $property['name'] && '' === $name ) ) ) {
				$name = self::text( $property['value'] );
			}
		}

		return array(
			'name'   => $name,
			'events' => $events,
		);
	}

	/**
	 * Unescape a TEXT value (RFC 5545, 3.3.11).
	 *
	 * @param string $value Escaped value.
	 */
	public static function text( string $value ): string {
		return trim(
			strtr(
				$value,
				array(
					'\\\\' => '\\',
					'\\n'  => "\n",
					'\\N'  => "\n",
					'\\,'  => ',',
					'\\;'  => ';',
				)
			)
		);
	}

	/**
	 * Split a content line into name, parameters and value. Colons and semicolons inside quoted parameter values do
	 * not count.
	 *
	 * @param string $line Unfolded line.
	 * @return ?array{name: string, params: array<string, string>, value: string}
	 */
	private static function content_line( string $line ): ?array {
		$length    = strlen( $line );
		$quoted    = false;
		$parts     = array();
		$part      = '';
		$value_pos = null;
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $line[ $i ];
			if ( '"' === $char ) {
				$quoted = ! $quoted;
			} elseif ( ! $quoted && ':' === $char ) {
				$value_pos = $i + 1;
				break;
			} elseif ( ! $quoted && ';' === $char ) {
				$parts[] = $part;
				$part    = '';
				continue;
			}
			$part .= $char;
		}
		if ( null === $value_pos ) {
			return null;
		}
		$parts[] = $part;
		$name    = strtoupper( trim( (string) array_shift( $parts ) ) );
		if ( '' === $name ) {
			return null;
		}
		$params = array();
		foreach ( $parts as $param ) {
			$pair = explode( '=', $param, 2 );
			if ( 2 === count( $pair ) ) {
				$params[ strtoupper( trim( $pair[0] ) ) ] = trim( $pair[1], '"' );
			}
		}

		return array(
			'name'   => $name,
			'params' => $params,
			'value'  => substr( $line, $value_pos ),
		);
	}

	/**
	 * Build an event from the properties of a VEVENT.
	 *
	 * @param array<string, array{name: string, params: array<string, string>, value: string}> $properties Properties by name.
	 */
	private function event( array $properties ): ?Event {
		if ( ! isset( $properties['DTSTART'] ) || 'CANCELLED' === strtoupper( trim( $properties['STATUS']['value'] ?? '' ) ) ) {
			return null;
		}
		$start = $this->date( $properties['DTSTART'] );
		if ( null === $start ) {
			return null;
		}
		$all_day = $start['all_day'];
		$end     = isset( $properties['DTEND'] ) ? $this->date( $properties['DTEND'] ) : null;
		if ( null !== $end ) {
			$end = $end['time'];
		} elseif ( isset( $properties['DURATION'] ) ) {
			$end = self::add_duration( $start['time'], $properties['DURATION']['value'] );
		}
		if ( null === $end ) {
			$end = $all_day ? $start['time']->modify( '+1 day' ) : $start['time'];
		}
		if ( $end < $start['time'] ) {
			$end = $start['time'];
		}
		$recurrence = isset( $properties['RRULE'] ) ? $this->yearly( $properties['RRULE']['value'], $start['time'] ) : null;
		$url        = trim( $properties['URL']['value'] ?? '' );

		return new Event(
			self::text( $properties['UID']['value'] ?? '' ),
			self::text( $properties['SUMMARY']['value'] ?? '' ),
			$start['time'],
			$end,
			$all_day,
			self::text( $properties['LOCATION']['value'] ?? '' ),
			self::text( $properties['DESCRIPTION']['value'] ?? '' ),
			preg_match( '#^https?://#i', $url ) ? $url : '',
			null !== $recurrence,
			$recurrence['until'] ?? null
		);
	}

	/**
	 * Read DTSTART/DTEND as date or wall-clock time.
	 *
	 * @param array{name: string, params: array<string, string>, value: string} $property Property.
	 * @return ?array{time: \DateTimeImmutable, all_day: bool}
	 */
	private function date( array $property ): ?array {
		if ( ! preg_match( '/^(\d{8})(?:T(\d{6})(Z?))?$/', trim( $property['value'] ), $match ) ) {
			return null;
		}
		$utc     = new \DateTimeZone( 'UTC' );
		$all_day = ! isset( $match[2] ) || 'DATE' === strtoupper( $property['params']['VALUE'] ?? '' );
		if ( $all_day ) {
			$time = \DateTimeImmutable::createFromFormat( '!Ymd', $match[1], $utc );
		} elseif ( 'Z' === ( $match[3] ?? '' ) ) {
			$time = \DateTimeImmutable::createFromFormat( '!YmdHis', $match[1] . $match[2], $utc );
			$time = false === $time ? false : new \DateTimeImmutable( $time->setTimezone( $this->local )->format( 'Y-m-d H:i:s' ), $utc );
		} else {
			$time = \DateTimeImmutable::createFromFormat( '!YmdHis', $match[1] . $match[2], $utc );
		}
		if ( false === $time ) {
			return null;
		}

		return array(
			'time'    => $time,
			'all_day' => $all_day,
		);
	}

	/**
	 * Add a DURATION value such as PT2H or P1D.
	 *
	 * @param \DateTimeImmutable $start    Start.
	 * @param string             $duration Duration value.
	 */
	private static function add_duration( \DateTimeImmutable $start, string $duration ): ?\DateTimeImmutable {
		$duration = ltrim( strtoupper( trim( $duration ) ), '+' );
		if ( ! preg_match( '/^P(?:\d+W|(?:\d+D)?(?:T(?:\d+H)?(?:\d+M)?(?:\d+S)?)?)$/', $duration ) || 'P' === $duration || str_ends_with( $duration, 'T' ) ) {
			return null;
		}
		try {
			return $start->add( new \DateInterval( $duration ) );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Recognise a plain yearly rule (FREQ=YEARLY, every year, on the day of DTSTART).
	 *
	 * @param string             $rule  RRULE value.
	 * @param \DateTimeImmutable $start Start of the event.
	 * @return ?array{until: ?\DateTimeImmutable}
	 */
	private function yearly( string $rule, \DateTimeImmutable $start ): ?array {
		$parts = array();
		foreach ( explode( ';', strtoupper( trim( $rule ) ) ) as $part ) {
			$pair = explode( '=', $part, 2 );
			if ( 2 === count( $pair ) ) {
				$parts[ $pair[0] ] = $pair[1];
			}
		}
		if ( 'YEARLY' !== ( $parts['FREQ'] ?? '' ) || '1' !== ( $parts['INTERVAL'] ?? '1' ) ) {
			return null;
		}
		if ( ( $parts['BYMONTH'] ?? $start->format( 'n' ) ) !== $start->format( 'n' )
			|| ( $parts['BYMONTHDAY'] ?? $start->format( 'j' ) ) !== $start->format( 'j' )
			|| array_diff( array_keys( $parts ), array( 'FREQ', 'INTERVAL', 'BYMONTH', 'BYMONTHDAY', 'UNTIL', 'COUNT', 'WKST' ) ) ) {
			return null;
		}
		$until = null;
		if ( isset( $parts['UNTIL'] ) ) {
			$until = $this->date(
				array(
					'name'   => 'UNTIL',
					'params' => array(),
					'value'  => $parts['UNTIL'],
				)
			);
			$until = null === $until ? null : $until['time'];
		} elseif ( isset( $parts['COUNT'] ) && ctype_digit( $parts['COUNT'] ) ) {
			$until = $start->modify( '+' . max( 0, (int) $parts['COUNT'] - 1 ) . ' years' );
		}
		if ( null !== $until && '000000' === $until->format( 'His' ) ) {
			$until = $until->setTime( 23, 59, 59 );
		}

		return array( 'until' => $until );
	}
}
