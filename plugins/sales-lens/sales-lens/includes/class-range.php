<?php
/**
 * Date ranges: report periods, comparison periods and chart buckets.
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves period types (day … year, custom) into timestamps in the site time zone.
 *
 * All ranges are half-open: [start, end).
 */
class Range {

	const TYPES         = array( 'day', 'week', 'month', 'quarter', 'year', 'custom' );
	const GRANULARITIES = array( 'hour', 'day', 'week', 'month', 'quarter', 'year' );
	const COMPARE_MODES = array( 'previous', 'year', 'custom', 'none' );

	/**
	 * Number of periods shown in the trend chart per type.
	 */
	const TREND = array(
		'day'     => 30,
		'week'    => 12,
		'month'   => 12,
		'quarter' => 8,
		'year'    => 5,
	);

	/**
	 * Site time zone.
	 *
	 * @return \DateTimeZone
	 */
	public static function tz() {
		return wp_timezone();
	}

	/**
	 * Current time in the site time zone. Filterable for tests.
	 *
	 * @return \DateTimeImmutable
	 */
	public static function now() {
		$ts = (int) apply_filters( 'sales_lens_now', time() );
		return ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( self::tz() );
	}

	/**
	 * Parse a Y-m-d date strictly (rejects 2026-13-45).
	 *
	 * @param string $date Date.
	 * @return \DateTimeImmutable|null Midnight of that date, site time zone.
	 */
	public static function parse_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, self::tz() );
		return ( $d && $d->format( 'Y-m-d' ) === $date ) ? $d : null;
	}

	/**
	 * Align a moment to the start of its unit.
	 *
	 * @param \DateTimeImmutable $d    Moment.
	 * @param string             $unit hour|day|week|month|quarter|year.
	 * @return \DateTimeImmutable
	 */
	public static function align( \DateTimeImmutable $d, $unit ) {
		switch ( $unit ) {
			case 'hour':
				return $d->setTime( (int) $d->format( 'G' ), 0, 0 );
			case 'week':
				$sow  = (int) get_option( 'start_of_week', 1 );
				$diff = ( (int) $d->format( 'w' ) - $sow + 7 ) % 7;
				return $d->setTime( 0, 0, 0 )->modify( "-{$diff} days" );
			case 'month':
				return $d->setDate( (int) $d->format( 'Y' ), (int) $d->format( 'n' ), 1 )->setTime( 0, 0, 0 );
			case 'quarter':
				$m = (int) ( floor( ( (int) $d->format( 'n' ) - 1 ) / 3 ) * 3 + 1 );
				return $d->setDate( (int) $d->format( 'Y' ), $m, 1 )->setTime( 0, 0, 0 );
			case 'year':
				return $d->setDate( (int) $d->format( 'Y' ), 1, 1 )->setTime( 0, 0, 0 );
			default:
				return $d->setTime( 0, 0, 0 );
		}
	}

	/**
	 * Step one unit forward (or back).
	 *
	 * @param \DateTimeImmutable $d    Moment (aligned).
	 * @param string             $unit Unit.
	 * @param int                $n    Steps (negative = back).
	 * @return \DateTimeImmutable
	 */
	public static function step( \DateTimeImmutable $d, $unit, $n = 1 ) {
		$map             = array(
			'hour'    => array( 1, 'hour' ),
			'day'     => array( 1, 'day' ),
			'week'    => array( 1, 'week' ),
			'month'   => array( 1, 'month' ),
			'quarter' => array( 3, 'month' ),
			'year'    => array( 1, 'year' ),
		);
		list( $mul, $u ) = $map[ $unit ];
		$k               = $n * $mul;
		return $d->modify( ( $k >= 0 ? '+' : '' ) . $k . ' ' . $u );
	}

	/**
	 * Resolve the main range.
	 *
	 * @param string      $type   Period type.
	 * @param string|null $date   Anchor date inside the period (Y-m-d). Defaults to today.
	 * @param string|null $start  Custom start (Y-m-d).
	 * @param string|null $end    Custom end, inclusive (Y-m-d).
	 * @return array|\WP_Error
	 */
	public static function resolve( $type, $date = null, $start = null, $end = null ) {
		$type = in_array( $type, self::TYPES, true ) ? $type : 'month';
		$now  = self::now();

		if ( 'custom' === $type ) {
			$s = self::parse_date( (string) $start );
			$e = self::parse_date( (string) $end );
			if ( ! $s || ! $e ) {
				return new \WP_Error( 'sales_lens_bad_range', __( 'Pick a valid start and end date.', 'sales-lens' ), array( 'status' => 400 ) );
			}
			if ( $e < $s ) {
				list( $s, $e ) = array( $e, $s );
			}
			if ( $s->diff( $e )->days > 1830 ) {
				return new \WP_Error( 'sales_lens_range_too_long', __( 'Custom ranges are limited to 5 years.', 'sales-lens' ), array( 'status' => 400 ) );
			}
			$from = $s;
			$to   = $e->modify( '+1 day' );
		} else {
			$anchor = null === $date || '' === $date ? $now : self::parse_date( $date );
			if ( ! $anchor ) {
				return new \WP_Error( 'sales_lens_bad_date', __( 'Date must be in YYYY-MM-DD format.', 'sales-lens' ), array( 'status' => 400 ) );
			}
			if ( $anchor > $now ) {
				$anchor = $now;
			}
			$from = self::align( $anchor, $type );
			$to   = self::step( $from, $type );
		}

		return self::finish( $type, $from, $to, $now );
	}

	/**
	 * Comparison range.
	 *
	 * @param array       $range       Main range.
	 * @param string      $mode        previous|year|custom|none.
	 * @param string|null $cmp_date    Anchor for custom compare (typed periods).
	 * @param string|null $cmp_start   Custom compare start.
	 * @param string|null $cmp_end     Custom compare end (inclusive).
	 * @return array|null|\WP_Error
	 */
	public static function compare( array $range, $mode, $cmp_date = null, $cmp_start = null, $cmp_end = null ) {
		$mode = in_array( $mode, self::COMPARE_MODES, true ) ? $mode : 'previous';
		if ( 'none' === $mode ) {
			return null;
		}
		$type = $range['type'];
		$tz   = self::tz();
		$s    = ( new \DateTimeImmutable( '@' . $range['start'] ) )->setTimezone( $tz );
		$e    = ( new \DateTimeImmutable( '@' . $range['end'] ) )->setTimezone( $tz );

		if ( 'custom' === $mode ) {
			if ( 'custom' === $type ) {
				$cs = self::parse_date( (string) $cmp_start );
				$ce = self::parse_date( (string) $cmp_end );
				if ( ! $cs || ! $ce ) {
					return new \WP_Error( 'sales_lens_bad_compare', __( 'Pick a valid comparison start and end date.', 'sales-lens' ), array( 'status' => 400 ) );
				}
				if ( $ce < $cs ) {
					list( $cs, $ce ) = array( $ce, $cs );
				}
				$from = $cs;
				$to   = $ce->modify( '+1 day' );
			} else {
				$a = self::parse_date( (string) $cmp_date );
				if ( ! $a ) {
					return new \WP_Error( 'sales_lens_bad_compare', __( 'Pick a valid comparison date.', 'sales-lens' ), array( 'status' => 400 ) );
				}
				$from = self::align( $a, $type );
				$to   = self::step( $from, $type );
			}
		} elseif ( 'year' === $mode ) {
			// Days and weeks shift 52 weeks so weekdays line up (retail standard); others shift one calendar year.
			if ( 'day' === $type || 'week' === $type ) {
				$from = $s->modify( '-364 days' );
				$to   = $e->modify( '-364 days' );
			} else {
				$from = $s->modify( '-1 year' );
				$to   = $e->modify( '-1 year' );
				if ( 'custom' !== $type ) {
					$from = self::align( $from, $type );
					$to   = self::step( $from, $type );
				}
			}
		} elseif ( 'custom' === $type ) {
			$len  = $s->diff( $e )->days;
			$to   = $s;
			$from = $s->modify( "-{$len} days" );
		} else {
			$from = self::step( $s, $type, -1 );
			$to   = $s;
		}

		$cmp         = self::finish( $type, $from, $to, self::now() );
		$cmp['mode'] = $mode;

		// "To date": compare the same elapsed time when the main period is still running.
		if ( $range['in_progress'] ) {
			$elapsed              = $range['effective_end'] - $range['start'];
			$cmp['effective_end'] = min( $cmp['end'], $cmp['start'] + $elapsed );
			$cmp['to_date']       = true;
		} else {
			$cmp['to_date'] = false;
		}
		return $cmp;
	}

	/**
	 * Build the range array.
	 *
	 * @param string             $type Type.
	 * @param \DateTimeImmutable $from Start.
	 * @param \DateTimeImmutable $to   End (exclusive).
	 * @param \DateTimeImmutable $now  Now.
	 * @return array
	 */
	private static function finish( $type, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeImmutable $now ) {
		$start       = $from->getTimestamp();
		$end         = $to->getTimestamp();
		$n           = $now->getTimestamp();
		$in_progress = $n >= $start && $n < $end;
		$effective   = $in_progress ? $n : min( $end, max( $start, $n ) );

		$range = array(
			'type'          => $type,
			'start'         => $start,
			'end'           => $end,
			'effective_end' => $effective,
			'in_progress'   => $in_progress,
			'is_future'     => $start > $n,
			'start_date'    => $from->format( 'Y-m-d' ),
			'end_date'      => $to->modify( '-1 day' )->format( 'Y-m-d' ),
			'label'         => self::label( $type, $from, $to ),
		);

		if ( 'custom' !== $type ) {
			$prev               = self::step( $from, $type, -1 );
			$next               = self::step( $from, $type, 1 );
			$range['prev_date'] = $prev->format( 'Y-m-d' );
			$range['next_date'] = $next->getTimestamp() <= $n ? $next->format( 'Y-m-d' ) : null;
		}
		return $range;
	}

	/**
	 * Human label for a range.
	 *
	 * @param string             $type Type.
	 * @param \DateTimeImmutable $from Start.
	 * @param \DateTimeImmutable $to   End (exclusive).
	 * @return string
	 */
	public static function label( $type, \DateTimeImmutable $from, \DateTimeImmutable $to ) {
		$tz   = self::tz();
		$s    = $from->getTimestamp();
		$last = $to->modify( '-1 day' )->getTimestamp();
		switch ( $type ) {
			case 'day':
				return wp_date( 'D, j M Y', $s, $tz );
			case 'month':
				return wp_date( 'F Y', $s, $tz );
			case 'quarter':
				/* translators: 1: quarter number, 2: year */
				return sprintf( __( 'Q%1$d %2$s', 'sales-lens' ), (int) ceil( (int) $from->format( 'n' ) / 3 ), $from->format( 'Y' ) );
			case 'year':
				return $from->format( 'Y' );
			default:
				$end_day = $to->modify( '-1 day' );
				if ( $from->format( 'Y-m-d' ) === $end_day->format( 'Y-m-d' ) ) {
					return wp_date( 'D, j M Y', $s, $tz );
				}
				$start_fmt = $from->format( 'Y-m' ) === $end_day->format( 'Y-m' ) ? 'j' : ( $from->format( 'Y' ) === $end_day->format( 'Y' ) ? 'j M' : 'j M Y' );
				/* translators: 1: start date, 2: end date */
				return sprintf( __( '%1$s – %2$s', 'sales-lens' ), wp_date( $start_fmt, $s, $tz ), wp_date( 'j M Y', $last, $tz ) );
		}
	}

	/**
	 * Sensible chart granularity for a range.
	 *
	 * @param array $range Range.
	 * @return string
	 */
	public static function default_granularity( array $range ) {
		switch ( $range['type'] ) {
			case 'day':
				return 'hour';
			case 'week':
			case 'month':
				return 'day';
			case 'quarter':
				return 'week';
			case 'year':
				return 'month';
		}
		$days = ( $range['end'] - $range['start'] ) / DAY_IN_SECONDS;
		if ( $days <= 2 ) {
			return 'hour';
		}
		if ( $days <= 92 ) {
			return 'day';
		}
		if ( $days <= 400 ) {
			return 'week';
		}
		return 'month';
	}

	/**
	 * Allowed granularities for a range (keeps bucket counts sane).
	 *
	 * @param array $range Range.
	 * @return string[]
	 */
	public static function allowed_granularities( array $range ) {
		$days = ( $range['end'] - $range['start'] ) / DAY_IN_SECONDS;
		$out  = array();
		$max  = array(
			'hour'    => 3,
			'day'     => 400,
			'week'    => 1900,
			'month'   => 1900,
			'quarter' => 1900,
			'year'    => 1900,
		);
		$min  = array(
			'hour'    => 0,
			'day'     => 1.5,
			'week'    => 8,
			'month'   => 32,
			'quarter' => 93,
			'year'    => 367,
		);
		foreach ( self::GRANULARITIES as $g ) {
			if ( $days <= $max[ $g ] && $days >= $min[ $g ] ) {
				$out[] = $g;
			}
		}
		$def = self::default_granularity( $range );
		if ( ! in_array( $def, $out, true ) ) {
			$out[] = $def;
		}
		return array_values( array_intersect( self::GRANULARITIES, $out ) );
	}

	/**
	 * Contiguous buckets covering [start, end), aligned to the unit and clipped to the range.
	 *
	 * @param int    $start Start ts.
	 * @param int    $end   End ts.
	 * @param string $unit  Granularity.
	 * @return array
	 */
	public static function buckets( $start, $end, $unit ) {
		$tz     = self::tz();
		$cursor = self::align( ( new \DateTimeImmutable( '@' . $start ) )->setTimezone( $tz ), $unit );
		$out    = array();
		$guard  = 0;
		$multi  = ( $end - $start ) > DAY_IN_SECONDS + HOUR_IN_SECONDS;
		while ( $cursor->getTimestamp() < $end && $guard++ < 2000 ) {
			$next   = self::step( $cursor, $unit );
			$s      = max( $start, $cursor->getTimestamp() );
			$e      = min( $end, $next->getTimestamp() );
			$out[]  = array(
				'start' => $s,
				'end'   => $e,
				'date'  => wp_date( 'Y-m-d', $s, $tz ),
				'label' => self::bucket_label( $unit, $cursor, $multi, false ),
				'short' => self::bucket_label( $unit, $cursor, $multi, true ),
			);
			$cursor = $next;
		}
		return $out;
	}

	/**
	 * Bucket label.
	 *
	 * @param string             $unit  Unit.
	 * @param \DateTimeImmutable $d     Bucket start.
	 * @param bool               $multi Range spans more than a day (hour buckets).
	 * @param bool               $short Short axis label.
	 * @return string
	 */
	private static function bucket_label( $unit, \DateTimeImmutable $d, $multi, $short ) {
		$ts = $d->getTimestamp();
		$tz = self::tz();
		switch ( $unit ) {
			case 'hour':
				return $multi && ! $short ? wp_date( 'D H:00', $ts, $tz ) : wp_date( 'H:00', $ts, $tz );
			case 'day':
				return $short ? wp_date( 'j', $ts, $tz ) : wp_date( 'D, j M', $ts, $tz );
			case 'week':
				return $short ? wp_date( 'j/n', $ts, $tz ) : wp_date( 'j M Y', $ts, $tz );
			case 'month':
				return $short ? wp_date( 'M', $ts, $tz ) : wp_date( 'M Y', $ts, $tz );
			case 'quarter':
				$q = (int) ceil( (int) $d->format( 'n' ) / 3 );
				return $short ? 'Q' . $q : 'Q' . $q . ' ' . $d->format( 'Y' );
			default:
				return $d->format( 'Y' );
		}
	}
}
