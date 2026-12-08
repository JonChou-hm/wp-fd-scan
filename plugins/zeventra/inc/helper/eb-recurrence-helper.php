<?php
/**
 * Event Builder — Recurring event occurrence engine.
 *
 * Single source of truth for next/last occurrence, status, queries, and display.
 * Existing meta (_zozo_start_date, _zozo_event_repeating, _zozo_event_repeat_count)
 * is preserved; derived meta is synced for query/sort performance only.
 *
 * @package Zeventra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Zeventra\Helper;

/**
 * Soft cap on occurrences returned for a single request window.
 * Not a lifetime series limit — never-ending series use range/horizon jumping.
 */
if ( ! defined( 'ZEVENTRA_EB_RECURRENCE_UNLIMITED_CAP' ) ) {
	define( 'ZEVENTRA_EB_RECURRENCE_UNLIMITED_CAP', 500 );
}

/** Default forward horizon (seconds) when never-ending series are queried without an explicit range. */
if ( ! defined( 'ZEVENTRA_EB_RECURRENCE_DEFAULT_HORIZON' ) ) {
	define( 'ZEVENTRA_EB_RECURRENCE_DEFAULT_HORIZON', defined( 'YEAR_IN_SECONDS' ) ? ( 2 * (int) YEAR_IN_SECONDS ) : 63072000 );
}

/**
 * Request-level cache for occurrence calculations.
 *
 * @var array<int, array>
 */
$GLOBALS['zozo_eb_occurrence_cache'] = array();

/**
 * Get raw recurrence settings for an event (backward compatible).
 *
 * @param int $post_id Event ID.
 * @return array{
 *   start_date:string,end_date:string,start_time:string,end_time:string,
 *   repeating:string,repeat_count:int,repeat_every:int,repeat_until:string,never_ends:bool
 * }
 */
function zozo_eb_get_recurrence_settings( $post_id ) {
	$post_id = absint( $post_id );

	$repeating    = (string) get_post_meta( $post_id, '_zozo_event_repeating', true );
	$repeat_count = (int) get_post_meta( $post_id, '_zozo_event_repeat_count', true );
	$repeat_every = (int) get_post_meta( $post_id, '_zozo_event_repeat_every', true );
	$repeat_until = (string) get_post_meta( $post_id, '_zozo_event_repeat_until', true );

	if ( $repeat_every < 1 ) {
		$repeat_every = 1;
	}

	$never_ends = ( $repeat_count <= 0 && '' === $repeat_until );

	return array(
		'start_date'   => (string) get_post_meta( $post_id, '_zozo_start_date', true ),
		'end_date'     => (string) get_post_meta( $post_id, '_zozo_end_date', true ),
		'start_time'   => (string) get_post_meta( $post_id, '_zozo_start_time', true ),
		'end_time'     => (string) get_post_meta( $post_id, '_zozo_end_time', true ),
		'repeating'    => sanitize_key( $repeating ),
		'repeat_count' => max( 0, $repeat_count ),
		'repeat_every' => $repeat_every,
		'repeat_until' => $repeat_until,
		'never_ends'   => $never_ends,
	);
}

/**
 * Parse a date + time into a Unix timestamp in site timezone.
 *
 * @param string $date Y-m-d.
 * @param string $time H:i or H:i:s.
 * @param bool   $end_of_day If time empty and end_of_day, use 23:59:59.
 * @return int|false
 */
function zozo_eb_parse_event_datetime( $date, $time = '', $end_of_day = false ) {
	$date = trim( (string) $date );
	if ( '' === $date ) {
		return false;
	}

	$time = trim( (string) $time );
	if ( '' === $time ) {
		$time = $end_of_day ? '23:59:59' : '00:00:00';
	} elseif ( 1 === substr_count( $time, ':' ) ) {
		$time .= ':00';
	}

	try {
		$dt = new DateTime( $date . ' ' . $time, wp_timezone() );
		return $dt->getTimestamp();
	} catch ( Exception $e ) {
		$ts = strtotime( $date . ' ' . $time );
		return $ts ? (int) $ts : false;
	}
}

/**
 * Advance a timestamp by the recurrence interval in the site timezone.
 *
 * Month/year advances clamp the day-of-month (e.g. Jan 31 → Feb 28/29)
 * instead of overflowing into the following month via raw strtotime().
 * Pass $anchor_day to preserve the series' original day (31 stays 31 after Feb).
 *
 * @param int      $timestamp  Base Unix timestamp.
 * @param string   $repeating  weekly|monthly|yearly, or "daily" as a calendar
 *                             day-step only (used by non-recurring multi-day
 *                             bookable-date walks — not a recurrence frequency).
 * @param int      $every      Interval multiplier (default 1).
 * @param int|null $anchor_day Original day-of-month for monthly/yearly series.
 *                             Month-end policy: clamp to the last day of the target
 *                             month (e.g. Jan 31 → Feb 28/29), then restore the
 *                             anchor day in longer months (no cumulative drift).
 * @return int
 */
function zozo_eb_advance_occurrence_timestamp( $timestamp, $repeating, $every = 1, $anchor_day = null ) {
	$timestamp = (int) $timestamp;
	$every     = max( 1, (int) $every );

	if ( $timestamp <= 0 ) {
		return 0;
	}

	try {
		$dt   = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() );
		$hour = (int) $dt->format( 'H' );
		$min  = (int) $dt->format( 'i' );
		$sec  = (int) $dt->format( 's' );
		$day  = ( null !== $anchor_day && (int) $anchor_day > 0 )
			? (int) $anchor_day
			: (int) $dt->format( 'j' );

		switch ( $repeating ) {
			case 'daily':
				return $dt->modify( '+' . $every . ' day' )->getTimestamp();

			case 'weekly':
				return $dt->modify( '+' . $every . ' week' )->getTimestamp();

			case 'monthly': {
				$base  = $dt->modify( 'first day of this month' )->setTime( $hour, $min, $sec );
				$moved = $base->modify( '+' . $every . ' month' );
				$last  = (int) $moved->format( 't' );
				$use   = min( $day, $last );
				return $moved->setDate( (int) $moved->format( 'Y' ), (int) $moved->format( 'n' ), $use )->getTimestamp();
			}

			case 'yearly': {
				$year  = (int) $dt->format( 'Y' ) + $every;
				$month = (int) $dt->format( 'n' );
				$probe = new DateTimeImmutable(
					sprintf( '%04d-%02d-01 %02d:%02d:%02d', $year, $month, $hour, $min, $sec ),
					wp_timezone()
				);
				$last = (int) $probe->format( 't' );
				$use  = min( $day, $last );
				return $probe->setDate( $year, $month, $use )->getTimestamp();
			}

			default:
				return $timestamp;
		}
	} catch ( Exception $e ) {
		return $timestamp;
	}
}

/**
 * Build the next occurrence from a start timestamp + fixed duration.
 *
 * Prefer this over advancing start and end separately (avoids month-end drift).
 *
 * @param int      $start_ts   Occurrence start.
 * @param int      $duration   Duration in seconds.
 * @param string   $repeating  Frequency.
 * @param int      $every      Interval.
 * @param int|null $anchor_day Original day-of-month for monthly/yearly.
 * @return array{start:int,end:int}
 */
function zozo_eb_build_next_occurrence_pair( $start_ts, $duration, $repeating, $every = 1, $anchor_day = null ) {
	$next_start = zozo_eb_advance_occurrence_timestamp( (int) $start_ts, $repeating, $every, $anchor_day );
	$duration   = max( 0, (int) $duration );

	return array(
		'start' => $next_start,
		'end'   => $next_start + $duration,
	);
}

/**
 * Whether consecutive occurrences would overlap (duration longer than start interval).
 *
 * Pure calculation: no post meta reads or writes. Uses the same advancement rules
 * as the recurrence engine (including monthly/yearly day clamping).
 *
 * Overlap rule: duration > (next_start - start_ts). Adjacent ends (duration ===
 * interval) are not treated as overlapping.
 *
 * @param int      $start_ts   First occurrence start (Unix, site timezone context).
 * @param int      $duration   Occurrence duration in seconds.
 * @param string   $repeating  weekly|monthly|yearly.
 * @param int      $every      Repeat interval multiplier.
 * @param int|null $anchor_day Day-of-month anchor for monthly/yearly (defaults from start).
 * @return array{
 *   evaluable:bool,
 *   overlaps:bool,
 *   duration:int,
 *   interval:int,
 *   next_start:int
 * }
 */
function zozo_eb_recurrence_occurrences_would_overlap( $start_ts, $duration, $repeating, $every = 1, $anchor_day = null ) {
	$result = array(
		'evaluable'  => false,
		'overlaps'   => false,
		'duration'   => 0,
		'interval'   => 0,
		'next_start' => 0,
	);

	$repeating = sanitize_key( (string) $repeating );
	if ( ! in_array( $repeating, array( 'weekly', 'monthly', 'yearly' ), true ) ) {
		return $result;
	}

	$start_ts = (int) $start_ts;
	$duration = (int) $duration;
	$every    = max( 1, (int) $every );

	if ( $start_ts <= 0 || $duration < 0 ) {
		return $result;
	}

	if ( null === $anchor_day || (int) $anchor_day < 1 ) {
		$anchor_day = (int) wp_date( 'j', $start_ts );
	} else {
		$anchor_day = (int) $anchor_day;
	}

	$next_start = zozo_eb_advance_occurrence_timestamp( $start_ts, $repeating, $every, $anchor_day );
	if ( $next_start <= $start_ts ) {
		return $result;
	}

	$interval               = $next_start - $start_ts;
	$result['evaluable']    = true;
	$result['duration']     = $duration;
	$result['interval']     = $interval;
	$result['next_start']   = $next_start;
	$result['overlaps']     = ( $duration > $interval );

	return $result;
}

/**
 * Evaluate occurrence overlap from raw field values (no post meta I/O).
 *
 * @param array $fields {
 *     @type string $start_date   Y-m-d.
 *     @type string $end_date     Y-m-d.
 *     @type string $start_time   H:i optional.
 *     @type string $end_time     H:i optional.
 *     @type string $repeating    Frequency or empty.
 *     @type int    $repeat_every Interval.
 * }
 * @return array{
 *   evaluable:bool,
 *   overlaps:bool,
 *   duration:int,
 *   interval:int,
 *   next_start:int
 * }
 */
function zozo_eb_evaluate_recurrence_overlap_from_fields( $fields ) {
	$empty = array(
		'evaluable'  => false,
		'overlaps'   => false,
		'duration'   => 0,
		'interval'   => 0,
		'next_start' => 0,
	);

	$fields = wp_parse_args(
		(array) $fields,
		array(
			'start_date'   => '',
			'end_date'     => '',
			'start_time'   => '',
			'end_time'     => '',
			'repeating'    => '',
			'repeat_every' => 1,
		)
	);

	$repeating = sanitize_key( (string) $fields['repeating'] );
	if ( ! in_array( $repeating, array( 'weekly', 'monthly', 'yearly' ), true ) ) {
		return $empty;
	}

	$start_date = trim( (string) $fields['start_date'] );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) ) {
		return $empty;
	}

	$end_date = trim( (string) $fields['end_date'] );
	if ( '' === $end_date ) {
		$end_date = $start_date;
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) {
		return $empty;
	}

	$start_ts = zozo_eb_parse_event_datetime( $start_date, (string) $fields['start_time'], false );
	if ( ! $start_ts ) {
		return $empty;
	}

	$end_ts = zozo_eb_parse_event_datetime( $end_date, (string) $fields['end_time'], true );
	if ( ! $end_ts || $end_ts < $start_ts ) {
		$end_ts = $start_ts;
	}

	$duration = max( 0, (int) $end_ts - (int) $start_ts );

	return zozo_eb_recurrence_occurrences_would_overlap(
		(int) $start_ts,
		$duration,
		$repeating,
		(int) $fields['repeat_every'],
		(int) wp_date( 'j', (int) $start_ts )
	);
}

/**
 * Build the occurrence at a 0-based series index without walking from the start
 * for weekly (O(1)); monthly/yearly walk for correctness with day clamping.
 *
 * @param int      $series_start Series first start timestamp.
 * @param int      $duration    Duration seconds.
 * @param string   $repeating   Frequency.
 * @param int      $every       Interval.
 * @param int|null $anchor_day  Day-of-month anchor.
 * @param int      $index       0-based index.
 * @return array{start:int,end:int}|null
 */
function zozo_eb_occurrence_at_index( $series_start, $duration, $repeating, $every, $anchor_day, $index ) {
	$series_start = (int) $series_start;
	$duration     = max( 0, (int) $duration );
	$every        = max( 1, (int) $every );
	$index        = (int) $index;

	if ( $series_start <= 0 || $index < 0 ) {
		return null;
	}

	if ( 0 === $index ) {
		return array(
			'start' => $series_start,
			'end'   => $series_start + $duration,
		);
	}

	try {
		$dt = ( new DateTimeImmutable( '@' . $series_start ) )->setTimezone( wp_timezone() );

		switch ( $repeating ) {
			case 'weekly':
				$moved = $dt->modify( '+' . ( $index * $every ) . ' week' );
				$start = $moved->getTimestamp();
				return array(
					'start' => $start,
					'end'   => $start + $duration,
				);

			case 'monthly':
			case 'yearly':
				$current = $series_start;
				for ( $i = 0; $i < $index; $i++ ) {
					$next = zozo_eb_advance_occurrence_timestamp( $current, $repeating, $every, $anchor_day );
					if ( $next <= $current ) {
						return null;
					}
					$current = $next;
				}
				return array(
					'start' => $current,
					'end'   => $current + $duration,
				);

			default:
				return null;
		}
	} catch ( Exception $e ) {
		return null;
	}
}

/**
 * Estimate an upper bound on the 0-based occurrence index at or before $target_ts.
 *
 * @param int    $series_start Series start.
 * @param string $repeating    Frequency.
 * @param int    $every        Interval.
 * @param int    $target_ts    Target timestamp.
 * @return int
 */
function zozo_eb_estimate_occurrence_index_at( $series_start, $repeating, $every, $target_ts ) {
	$series_start = (int) $series_start;
	$target_ts    = (int) $target_ts;
	$every        = max( 1, (int) $every );

	if ( $target_ts <= $series_start ) {
		return 0;
	}

	$delta = $target_ts - $series_start;

	switch ( $repeating ) {
		case 'weekly':
			return (int) floor( $delta / ( WEEK_IN_SECONDS * $every ) );

		case 'monthly':
			try {
				$a = ( new DateTimeImmutable( '@' . $series_start ) )->setTimezone( wp_timezone() );
				$b = ( new DateTimeImmutable( '@' . $target_ts ) )->setTimezone( wp_timezone() );
				$months = ( (int) $b->format( 'Y' ) - (int) $a->format( 'Y' ) ) * 12
					+ ( (int) $b->format( 'n' ) - (int) $a->format( 'n' ) );
				return max( 0, (int) floor( $months / $every ) );
			} catch ( Exception $e ) {
				return (int) floor( $delta / ( 30 * DAY_IN_SECONDS * $every ) );
			}

		case 'yearly':
			try {
				$a = ( new DateTimeImmutable( '@' . $series_start ) )->setTimezone( wp_timezone() );
				$b = ( new DateTimeImmutable( '@' . $target_ts ) )->setTimezone( wp_timezone() );
				$years = (int) $b->format( 'Y' ) - (int) $a->format( 'Y' );
				return max( 0, (int) floor( $years / $every ) );
			} catch ( Exception $e ) {
				return (int) floor( $delta / ( YEAR_IN_SECONDS * $every ) );
			}

		default:
			return 0;
	}
}

/**
 * Whether an occurrence overlaps [range_start, range_end).
 *
 * @param array{start:int,end:int} $occ         Occurrence.
 * @param int                      $range_start Window start (inclusive).
 * @param int                      $range_end   Window end (exclusive, FullCalendar-style).
 * @return bool
 */
function zozo_eb_occurrence_overlaps_range( $occ, $range_start, $range_end ) {
	$start = (int) $occ['start'];
	$end   = (int) $occ['end'];
	if ( $end < $start ) {
		$end = $start;
	}
	// Inclusive end for zero-duration / same-instant edges.
	return ( $start < (int) $range_end ) && ( $end >= (int) $range_start );
}

/**
 * Find the smallest valid occurrence index whose end is >= $needle_ts (or null).
 *
 * @param int      $series_start Series start.
 * @param int      $duration     Duration.
 * @param string   $repeating    Frequency.
 * @param int      $every        Interval.
 * @param int|null $anchor_day   Anchor day.
 * @param int      $needle_ts    Timestamp to reach.
 * @param int      $max_index    Inclusive max index (count-1), or PHP_INT_MAX.
 * @param int|false $until_ts   Inclusive until boundary or false.
 * @return int|null
 */
function zozo_eb_find_first_index_ending_on_or_after( $series_start, $duration, $repeating, $every, $anchor_day, $needle_ts, $max_index, $until_ts = false ) {
	$needle_ts = (int) $needle_ts;
	$max_index = (int) $max_index;

	if ( $max_index < 0 ) {
		return null;
	}

	$first = zozo_eb_occurrence_at_index( $series_start, $duration, $repeating, $every, $anchor_day, 0 );
	if ( ! $first ) {
		return null;
	}
	if ( $until_ts && $first['start'] > $until_ts ) {
		return null;
	}
	if ( $first['end'] >= $needle_ts ) {
		return 0;
	}

	$estimate = zozo_eb_estimate_occurrence_index_at( $series_start, $repeating, $every, $needle_ts );
	$hi       = min( $max_index, max( 0, $estimate + 2 ) );

	// Grow hi until past needle or max.
	$safety = 0;
	while ( $hi < $max_index && $safety < 64 ) {
		$probe = zozo_eb_occurrence_at_index( $series_start, $duration, $repeating, $every, $anchor_day, $hi );
		if ( ! $probe || ( $until_ts && $probe['start'] > $until_ts ) ) {
			break;
		}
		if ( $probe['end'] >= $needle_ts ) {
			break;
		}
		$next_hi = min( $max_index, ( $hi + 1 ) * 2 );
		if ( $next_hi <= $hi ) {
			$hi = $max_index;
			break;
		}
		$hi = $next_hi;
		$safety++;
	}

	$lo = 0;
	$found = null;
	while ( $lo <= $hi ) {
		$mid = (int) floor( ( $lo + $hi ) / 2 );
		$occ = zozo_eb_occurrence_at_index( $series_start, $duration, $repeating, $every, $anchor_day, $mid );
		if ( ! $occ || ( $until_ts && $occ['start'] > $until_ts ) ) {
			$hi = $mid - 1;
			continue;
		}
		if ( $occ['end'] >= $needle_ts ) {
			$found = $mid;
			$hi    = $mid - 1;
		} else {
			$lo = $mid + 1;
		}
	}

	return $found;
}

/**
 * Compute the final occurrence index for a bounded series, or null if none/never-ends.
 *
 * @param int      $series_start Series start.
 * @param int      $duration     Duration.
 * @param string   $repeating    Frequency.
 * @param int      $every        Interval.
 * @param int|null $anchor_day   Anchor.
 * @param int      $count_limit  Repeat count (0 = unlimited).
 * @param int|false $until_ts   Until boundary.
 * @return int|null
 */
function zozo_eb_get_final_occurrence_index( $series_start, $duration, $repeating, $every, $anchor_day, $count_limit, $until_ts ) {
	$count_limit = (int) $count_limit;

	if ( $count_limit > 0 && ! $until_ts ) {
		return $count_limit - 1;
	}

	if ( ! $until_ts && $count_limit <= 0 ) {
		return null; // Never ends.
	}

	$max_index = ( $count_limit > 0 ) ? ( $count_limit - 1 ) : PHP_INT_MAX;
	$estimate  = zozo_eb_estimate_occurrence_index_at( $series_start, $repeating, $every, (int) $until_ts );
	$hi        = ( PHP_INT_MAX === $max_index ) ? max( 0, $estimate + 5 ) : min( $max_index, max( 0, $estimate + 5 ) );

	$safety = 0;
	while ( $safety < 64 ) {
		$probe = zozo_eb_occurrence_at_index( $series_start, $duration, $repeating, $every, $anchor_day, $hi );
		if ( ! $probe ) {
			break;
		}
		if ( $probe['start'] > $until_ts ) {
			break;
		}
		if ( $hi >= $max_index ) {
			break;
		}
		$next_hi = ( PHP_INT_MAX === $max_index ) ? ( ( $hi + 1 ) * 2 ) : min( $max_index, ( $hi + 1 ) * 2 );
		if ( $next_hi <= $hi ) {
			$hi = $max_index;
			break;
		}
		$hi = $next_hi;
		$safety++;
	}

	$lo    = 0;
	$found = null;
	$search_hi = min( $hi, $max_index );
	while ( $lo <= $search_hi ) {
		$mid = (int) floor( ( $lo + $search_hi ) / 2 );
		$occ = zozo_eb_occurrence_at_index( $series_start, $duration, $repeating, $every, $anchor_day, $mid );
		if ( ! $occ ) {
			$search_hi = $mid - 1;
			continue;
		}
		if ( $occ['start'] <= $until_ts ) {
			$found = $mid;
			$lo    = $mid + 1;
		} else {
			$search_hi = $mid - 1;
		}
	}

	return $found;
}

/**
 * Resolve series timing inputs shared by occurrence builders.
 *
 * @param int $post_id Event ID.
 * @return array{
 *   ok:bool,settings:array,start_ts:int,end_ts:int,duration:int,repeating:string,
 *   every:int,anchor_day:int,until_ts:int|false,count_limit:int,never_ends:bool,is_recurring:bool
 * }|array{ok:false}
 */
function zozo_eb_get_series_context( $post_id ) {
	$settings = zozo_eb_get_recurrence_settings( $post_id );

	if ( '' === $settings['start_date'] ) {
		return array( 'ok' => false );
	}

	$start_ts = zozo_eb_parse_event_datetime( $settings['start_date'], $settings['start_time'], false );
	if ( ! $start_ts ) {
		return array( 'ok' => false );
	}

	$end_date = $settings['end_date'] ? $settings['end_date'] : $settings['start_date'];
	$end_ts   = zozo_eb_parse_event_datetime( $end_date, $settings['end_time'], true );

	if ( ! $end_ts || $end_ts < $start_ts ) {
		$end_ts = $start_ts;
	}

	$repeating    = $settings['repeating'];
	// Daily is no longer a supported recurrence frequency (fail closed → single occurrence).
	$is_recurring = in_array( $repeating, array( 'weekly', 'monthly', 'yearly' ), true );
	$until_ts     = false;
	if ( '' !== $settings['repeat_until'] ) {
		$until_ts = zozo_eb_parse_event_datetime( $settings['repeat_until'], '23:59:59', true );
	}

	return array(
		'ok'           => true,
		'settings'     => $settings,
		'start_ts'     => $start_ts,
		'end_ts'       => $end_ts,
		'duration'     => max( 0, $end_ts - $start_ts ),
		'repeating'    => $repeating,
		'every'        => $settings['repeat_every'],
		'anchor_day'   => (int) wp_date( 'j', $start_ts ),
		'until_ts'     => $until_ts,
		'count_limit'  => (int) $settings['repeat_count'],
		'never_ends'   => (bool) $settings['never_ends'],
		'is_recurring' => $is_recurring,
	);
}

/**
 * Build occurrences for an event, optionally limited to a time window.
 *
 * Each item: [ 'start' => int, 'end' => int ].
 *
 * Rules:
 * - Start date is occurrence #1.
 * - Repeat Count N = exactly N occurrences (when set).
 * - Repeat Until = inclusive end-of-day boundary (no occurrence may start after it).
 * - When both count and until are set, whichever constraint is hit first wins.
 * - Empty count + empty until = never ends; use range_start/range_end (or a default
 *   horizon) instead of generating from series origin forever.
 *
 * @param int   $post_id Event ID.
 * @param int   $max     Optional hard cap on returned rows.
 * @param array $args {
 *     Optional. range_start and range_end are Unix timestamps (site context).
 *     range_end is exclusive (FullCalendar fetch end).
 * }
 * @return array<int, array{start:int,end:int}>
 */
function zozo_eb_get_event_occurrences( $post_id, $max = 0, $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'range_start' => null,
			'range_end'   => null,
		)
	);

	$ctx = zozo_eb_get_series_context( $post_id );
	if ( empty( $ctx['ok'] ) ) {
		return array();
	}

	$start_ts  = $ctx['start_ts'];
	$duration  = $ctx['duration'];
	$repeating = $ctx['repeating'];

	// Non-recurring: single occurrence (still honor optional range filter).
	if ( ! $ctx['is_recurring'] ) {
		$single = array(
			'start' => $start_ts,
			'end'   => $ctx['end_ts'],
		);
		if ( null !== $args['range_start'] && null !== $args['range_end'] ) {
			if ( ! zozo_eb_occurrence_overlaps_range( $single, (int) $args['range_start'], (int) $args['range_end'] ) ) {
				return array();
			}
		}
		return array( $single );
	}

	$until_ts    = $ctx['until_ts'];
	$count_limit = $ctx['count_limit'];
	$every       = $ctx['every'];
	$anchor_day  = $ctx['anchor_day'];
	$never_ends  = $ctx['never_ends'];

	$max_index = ( $count_limit > 0 ) ? ( $count_limit - 1 ) : PHP_INT_MAX;

	$range_start = ( null !== $args['range_start'] ) ? (int) $args['range_start'] : null;
	$range_end   = ( null !== $args['range_end'] ) ? (int) $args['range_end'] : null;

	// Never-ending without an explicit window: use a horizon around "now" so we
	// do not walk from a multi-year-old series origin.
	if ( $never_ends && ( null === $range_start || null === $range_end ) ) {
		$now         = (int) current_time( 'timestamp' );
		$range_start = $now - DAY_IN_SECONDS;
		$range_end   = $now + (int) ZEVENTRA_EB_RECURRENCE_DEFAULT_HORIZON;
	}

	// Bounded series with no window: emit the full valid series (within return cap).
	if ( null === $range_start || null === $range_end ) {
		$limit = ( $count_limit > 0 ) ? $count_limit : ZEVENTRA_EB_RECURRENCE_UNLIMITED_CAP;
		if ( $max > 0 ) {
			$limit = min( $limit, $max );
		}

		$occurrences   = array();
		$current_start = $start_ts;
		for ( $i = 0; $i < $limit; $i++ ) {
			if ( $until_ts && $current_start > $until_ts ) {
				break;
			}
			$occurrences[] = array(
				'start' => $current_start,
				'end'   => $current_start + $duration,
			);
			$next = zozo_eb_build_next_occurrence_pair( $current_start, $duration, $repeating, $every, $anchor_day );
			if ( $next['start'] <= $current_start ) {
				break;
			}
			$current_start = $next['start'];
		}
		return $occurrences;
	}

	if ( $range_end <= $range_start ) {
		return array();
	}

	// Jump to the first index that could still be running at range_start.
	$start_index = zozo_eb_find_first_index_ending_on_or_after(
		$start_ts,
		$duration,
		$repeating,
		$every,
		$anchor_day,
		$range_start,
		$max_index,
		$until_ts
	);

	if ( null === $start_index ) {
		return array();
	}

	$return_cap = ZEVENTRA_EB_RECURRENCE_UNLIMITED_CAP;
	if ( $max > 0 ) {
		$return_cap = min( $return_cap, $max );
	}

	$occurrences = array();
	for ( $i = $start_index; $i <= $max_index; $i++ ) {
		$occ = zozo_eb_occurrence_at_index( $start_ts, $duration, $repeating, $every, $anchor_day, $i );
		if ( ! $occ ) {
			break;
		}
		if ( $until_ts && $occ['start'] > $until_ts ) {
			break;
		}
		// Past the visible window.
		if ( $occ['start'] >= $range_end ) {
			break;
		}
		if ( zozo_eb_occurrence_overlaps_range( $occ, $range_start, $range_end ) ) {
			$occurrences[] = $occ;
			if ( count( $occurrences ) >= $return_cap ) {
				break;
			}
		}
	}

	return $occurrences;
}

/**
 * Whether a timed span should be split into per-day FullCalendar segments.
 *
 * Same-day and overnight/short continuous spans (≤ 24h) stay as one bar.
 * Longer multi-calendar-day spans become per-day start_time–end_time slots
 * so timeGrid week/day views do not paint full-height intermediate bars.
 *
 * @param int $start_ts Occurrence start (Unix).
 * @param int $end_ts   Occurrence end (Unix).
 * @return bool
 */
function zozo_eb_fullcalendar_span_needs_daily_expansion( $start_ts, $end_ts ) {
	$start_ts = (int) $start_ts;
	$end_ts   = (int) $end_ts;
	if ( $start_ts <= 0 || $end_ts < $start_ts ) {
		return false;
	}

	if ( wp_date( 'Y-m-d', $start_ts ) === wp_date( 'Y-m-d', $end_ts ) ) {
		return false;
	}

	$duration = $end_ts - $start_ts;
	if ( $duration > 0 && $duration <= (int) DAY_IN_SECONDS ) {
		return false;
	}

	return true;
}

/**
 * Expand one multi-day timed span into per-day start_time–end_time segments.
 *
 * Calendar-display only — does not alter stored meta or the recurrence engine.
 *
 * @param int         $span_start  Span start (Unix).
 * @param int         $span_end    Span end (Unix).
 * @param string      $start_time  H:i or H:i:s from event meta.
 * @param string      $end_time    H:i or H:i:s from event meta.
 * @param int|null    $range_start Optional visible window start.
 * @param int|null    $range_end   Optional visible window end (exclusive).
 * @param int         $limit       Max segments to return (0 = unlimited within cap).
 * @return array<int, array{start:int,end:int}>
 */
function zozo_eb_expand_multiday_timed_to_daily_segments( $span_start, $span_end, $start_time, $end_time, $range_start = null, $range_end = null, $limit = 0 ) {
	$span_start = (int) $span_start;
	$span_end   = (int) $span_end;
	$start_time = (string) $start_time;
	$end_time   = (string) $end_time;

	$day_cursor = zozo_eb_parse_event_datetime( wp_date( 'Y-m-d', $span_start ), '00:00:00', false );
	$last_day   = zozo_eb_parse_event_datetime( wp_date( 'Y-m-d', $span_end ), '00:00:00', false );
	if ( ! $day_cursor || ! $last_day || $last_day < $day_cursor ) {
		return array(
			array(
				'start' => $span_start,
				'end'   => $span_end,
			),
		);
	}

	// Detect overnight clock window (end clock ≤ start clock on the same reference day).
	$is_overnight = false;
	if ( '' !== $start_time && '' !== $end_time ) {
		$probe_start = zozo_eb_parse_event_datetime( '2000-01-01', $start_time, false );
		$probe_end   = zozo_eb_parse_event_datetime( '2000-01-01', $end_time, true );
		if ( $probe_start && $probe_end && $probe_end <= $probe_start ) {
			$is_overnight = true;
		}
	}

	$cap = ZEVENTRA_EB_RECURRENCE_UNLIMITED_CAP;
	if ( $limit > 0 ) {
		$cap = min( $cap, $limit );
	}

	$range_start = ( null !== $range_start ) ? (int) $range_start : null;
	$range_end   = ( null !== $range_end ) ? (int) $range_end : null;

	$segments = array();
	while ( $day_cursor <= $last_day ) {
		$day = wp_date( 'Y-m-d', $day_cursor );

		$seg_start = zozo_eb_parse_event_datetime( $day, $start_time, false );
		if ( ! $seg_start ) {
			$day_cursor = zozo_eb_advance_occurrence_timestamp( $day_cursor, 'daily', 1 );
			if ( $day_cursor <= 0 ) {
				break;
			}
			continue;
		}

		if ( $is_overnight ) {
			$next_day_ts = zozo_eb_advance_occurrence_timestamp( $day_cursor, 'daily', 1 );
			$next_day    = wp_date( 'Y-m-d', $next_day_ts );
			$seg_end     = zozo_eb_parse_event_datetime( $next_day, $end_time, true );
		} else {
			$seg_end = zozo_eb_parse_event_datetime( $day, $end_time, true );
		}

		if ( ! $seg_end || $seg_end < $seg_start ) {
			$seg_end = $seg_start;
		}

		$seg = array(
			'start' => (int) $seg_start,
			'end'   => (int) $seg_end,
		);

		if ( null !== $range_start && null !== $range_end ) {
			if ( ! zozo_eb_occurrence_overlaps_range( $seg, $range_start, $range_end ) ) {
				$day_cursor = zozo_eb_advance_occurrence_timestamp( $day_cursor, 'daily', 1 );
				if ( $day_cursor <= 0 ) {
					break;
				}
				continue;
			}
		}

		$segments[] = $seg;
		if ( count( $segments ) >= $cap ) {
			break;
		}

		$day_cursor = zozo_eb_advance_occurrence_timestamp( $day_cursor, 'daily', 1 );
		if ( $day_cursor <= 0 ) {
			break;
		}
	}

	return $segments;
}

/**
 * Occurrences shaped for FullCalendar rendering.
 *
 * Same-day and overnight (≤ 24h) occurrences use the standard occurrence
 * engine as-is. Occurrences whose stored start/end span more than 24 hours
 * across multiple calendar days — recurring or not — are expanded into
 * per-day timed segments using `_zozo_start_time` / `_zozo_end_time`.
 *
 * Rationale: a single continuous span (e.g. Oct 12 10:30 → Oct 15 18:00, or
 * Aug 20 01:00 → Nov 20 04:25) makes FullCalendar timeGrid week/day views
 * paint full-height bars on intermediate days. Calendar display only — does
 * not alter stored meta, booking, or `zozo_eb_get_event_occurrences()`.
 *
 * @param int   $post_id Event ID.
 * @param int   $max     Optional hard cap on returned rows.
 * @param array $args    Optional range_start / range_end (Unix, end exclusive).
 * @return array<int, array{start:int,end:int}>
 */
function zozo_eb_get_fullcalendar_occurrences( $post_id, $max = 0, $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'range_start' => null,
			'range_end'   => null,
		)
	);

	$ctx = zozo_eb_get_series_context( $post_id );
	if ( empty( $ctx['ok'] ) ) {
		return array();
	}

	// Engine occurrences first (range-aware). Expansion is display-only on top.
	$base = zozo_eb_get_event_occurrences( $post_id, 0, $args );
	if ( empty( $base ) ) {
		return array();
	}

	$settings   = $ctx['settings'];
	$start_time = (string) $settings['start_time'];
	$end_time   = (string) $settings['end_time'];

	$range_start = ( null !== $args['range_start'] ) ? (int) $args['range_start'] : null;
	$range_end   = ( null !== $args['range_end'] ) ? (int) $args['range_end'] : null;

	$limit = ZEVENTRA_EB_RECURRENCE_UNLIMITED_CAP;
	if ( $max > 0 ) {
		$limit = min( $limit, $max );
	}

	$occurrences = array();
	foreach ( $base as $occ ) {
		$occ_start = isset( $occ['start'] ) ? (int) $occ['start'] : 0;
		$occ_end   = isset( $occ['end'] ) ? (int) $occ['end'] : 0;

		if ( ! zozo_eb_fullcalendar_span_needs_daily_expansion( $occ_start, $occ_end ) ) {
			$occurrences[] = array(
				'start' => $occ_start,
				'end'   => $occ_end,
			);
			if ( count( $occurrences ) >= $limit ) {
				break;
			}
			continue;
		}

		$remaining = $limit - count( $occurrences );
		$segments  = zozo_eb_expand_multiday_timed_to_daily_segments(
			$occ_start,
			$occ_end,
			$start_time,
			$end_time,
			$range_start,
			$range_end,
			$remaining
		);

		foreach ( $segments as $seg ) {
			$occurrences[] = $seg;
			if ( count( $occurrences ) >= $limit ) {
				return $occurrences;
			}
		}
	}

	return $occurrences;
}

/**
 * Full occurrence analysis for an event (cached per request).
 *
 * Uses index jumping so never-ending series remain active long after their
 * historical start without generating every past occurrence.
 *
 * @param int $post_id Event ID.
 * @return array{
 *   is_recurring:bool,never_ends:bool,now:int,
 *   occurrences:array,next:?array,current:?array,last:?array,
 *   is_ended:bool,status:string,status_label:string
 * }
 */
function zozo_eb_get_occurrence_data( $post_id ) {
	$post_id = absint( $post_id );

	if ( isset( $GLOBALS['zozo_eb_occurrence_cache'][ $post_id ] ) ) {
		return $GLOBALS['zozo_eb_occurrence_cache'][ $post_id ];
	}

	$ctx = zozo_eb_get_series_context( $post_id );
	$now = (int) current_time( 'timestamp' );

	if ( empty( $ctx['ok'] ) ) {
		$data = array(
			'is_recurring' => false,
			'never_ends'   => false,
			'now'          => $now,
			'occurrences'  => array(),
			'next'         => null,
			'current'      => null,
			'last'         => null,
			'is_ended'     => true,
			'status'       => 'ended',
			'status_label' => zozo_eb_get_event_status_label( 'ended' ),
			'settings'     => zozo_eb_get_recurrence_settings( $post_id ),
		);
		$GLOBALS['zozo_eb_occurrence_cache'][ $post_id ] = $data;
		return $data;
	}

	$settings     = $ctx['settings'];
	$is_recurring = $ctx['is_recurring'];
	$never_ends   = $ctx['never_ends'];
	$next         = null;
	$current      = null;
	$last         = null;
	$occurrences  = array();

	if ( ! $is_recurring ) {
		$single = array(
			'start' => $ctx['start_ts'],
			'end'   => $ctx['end_ts'],
		);
		$occurrences = array( $single );
		$last        = $single;
		if ( $now >= $single['start'] && $now <= $single['end'] ) {
			$current = $single;
		} elseif ( $single['start'] > $now ) {
			$next = $single;
		}
	} else {
		$max_index = ( $ctx['count_limit'] > 0 ) ? ( $ctx['count_limit'] - 1 ) : PHP_INT_MAX;

		$idx = zozo_eb_find_first_index_ending_on_or_after(
			$ctx['start_ts'],
			$ctx['duration'],
			$ctx['repeating'],
			$ctx['every'],
			$ctx['anchor_day'],
			$now,
			$max_index,
			$ctx['until_ts']
		);

		if ( null !== $idx ) {
			$occ = zozo_eb_occurrence_at_index(
				$ctx['start_ts'],
				$ctx['duration'],
				$ctx['repeating'],
				$ctx['every'],
				$ctx['anchor_day'],
				$idx
			);
			if ( $occ && ! ( $ctx['until_ts'] && $occ['start'] > $ctx['until_ts'] ) ) {
				if ( $now >= $occ['start'] && $now <= $occ['end'] ) {
					$current = $occ;
					$following_idx = $idx + 1;
					if ( $following_idx <= $max_index ) {
						$following = zozo_eb_occurrence_at_index(
							$ctx['start_ts'],
							$ctx['duration'],
							$ctx['repeating'],
							$ctx['every'],
							$ctx['anchor_day'],
							$following_idx
						);
						if ( $following && ! ( $ctx['until_ts'] && $following['start'] > $ctx['until_ts'] ) ) {
							$next = $following;
						}
					}
				} elseif ( $occ['start'] > $now ) {
					$next = $occ;
				} else {
					// Past this occurrence; try the next index.
					$following_idx = $idx + 1;
					if ( $following_idx <= $max_index ) {
						$following = zozo_eb_occurrence_at_index(
							$ctx['start_ts'],
							$ctx['duration'],
							$ctx['repeating'],
							$ctx['every'],
							$ctx['anchor_day'],
							$following_idx
						);
						if ( $following && ! ( $ctx['until_ts'] && $following['start'] > $ctx['until_ts'] ) ) {
							if ( $now >= $following['start'] && $now <= $following['end'] ) {
								$current = $following;
								$after   = zozo_eb_occurrence_at_index(
									$ctx['start_ts'],
									$ctx['duration'],
									$ctx['repeating'],
									$ctx['every'],
									$ctx['anchor_day'],
									$following_idx + 1
								);
								if ( $after && ! ( $ctx['until_ts'] && $after['start'] > $ctx['until_ts'] ) && ( $following_idx + 1 ) <= $max_index ) {
									$next = $after;
								}
							} elseif ( $following['start'] > $now ) {
								$next = $following;
							}
						}
					}
				}
			}
		}

		if ( ! $never_ends ) {
			$final_idx = zozo_eb_get_final_occurrence_index(
				$ctx['start_ts'],
				$ctx['duration'],
				$ctx['repeating'],
				$ctx['every'],
				$ctx['anchor_day'],
				$ctx['count_limit'],
				$ctx['until_ts']
			);
			if ( null !== $final_idx ) {
				$last = zozo_eb_occurrence_at_index(
					$ctx['start_ts'],
					$ctx['duration'],
					$ctx['repeating'],
					$ctx['every'],
					$ctx['anchor_day'],
					$final_idx
				);
			}
		}

		if ( $current ) {
			$occurrences[] = $current;
		}
		if ( $next ) {
			$occurrences[] = $next;
		}
		if ( $last && ( ! $current || $last['start'] !== $current['start'] ) && ( ! $next || $last['start'] !== $next['start'] ) ) {
			$occurrences[] = $last;
		}
	}

	$is_ended = ( null === $current && null === $next );

	if ( $is_ended ) {
		$status = $is_recurring ? 'recurring_ended' : 'ended';
	} elseif ( $current ) {
		$status = $is_recurring ? 'recurring_running' : 'current';
	} else {
		$status = $is_recurring ? 'recurring_upcoming' : 'upcoming';
	}

	$data = array(
		'is_recurring' => $is_recurring,
		'never_ends'   => $never_ends,
		'now'          => $now,
		'occurrences'  => $occurrences,
		'next'         => $next,
		'current'      => $current,
		'last'         => $never_ends ? null : $last,
		'is_ended'     => $is_ended,
		'status'       => $status,
		'status_label' => zozo_eb_get_event_status_label( $status ),
		'settings'     => $settings,
	);

	$GLOBALS['zozo_eb_occurrence_cache'][ $post_id ] = $data;

	return $data;
}

/**
 * Clear request cache for one or all events.
 *
 * @param int $post_id Optional event ID.
 * @return void
 */
function zozo_eb_clear_occurrence_cache( $post_id = 0 ) {
	if ( $post_id ) {
		unset( $GLOBALS['zozo_eb_occurrence_cache'][ absint( $post_id ) ] );
		return;
	}
	$GLOBALS['zozo_eb_occurrence_cache'] = array();
}

/**
 * Next future occurrence, or the one after a currently-running occurrence.
 *
 * @param int $post_id Event ID.
 * @return array{start:int,end:int}|null
 */
function zozo_eb_get_next_occurrence( $post_id ) {
	$data = zozo_eb_get_occurrence_data( $post_id );
	return $data['next'];
}

/**
 * Active display occurrence: currently running, else next upcoming.
 *
 * @param int $post_id Event ID.
 * @return array{start:int,end:int}|null
 */
function zozo_eb_get_active_occurrence( $post_id ) {
	$data = zozo_eb_get_occurrence_data( $post_id );

	if ( ! empty( $data['current'] ) ) {
		return $data['current'];
	}

	return ! empty( $data['next'] ) ? $data['next'] : null;
}

/**
 * Final (last) occurrence array or null if never ends / no dates.
 *
 * @param int $post_id Event ID.
 * @return array{start:int,end:int}|null
 */
function zozo_eb_get_last_occurrence( $post_id ) {
	$data = zozo_eb_get_occurrence_data( $post_id );
	return $data['last'];
}

/**
 * Whether all occurrences have finished.
 *
 * @param int $post_id Event ID.
 * @return bool
 */
function zozo_eb_is_event_ended( $post_id ) {
	$data = zozo_eb_get_occurrence_data( $post_id );
	return (bool) $data['is_ended'];
}

/**
 * Dynamic event status slug.
 *
 * upcoming|current|ended|recurring|recurring_upcoming|recurring_running|recurring_ended
 *
 * @param int $post_id Event ID.
 * @return string
 */
function zozo_eb_get_event_status( $post_id ) {
	$data = zozo_eb_get_occurrence_data( $post_id );

	// Broad "recurring" alias when any recurrence is active and not ended.
	if ( $data['is_recurring'] && ! $data['is_ended'] && 'recurring' === apply_filters( 'zozo_eb_prefer_generic_recurring_status', '' ) ) {
		return 'recurring';
	}

	return $data['status'];
}

/**
 * Human-readable status label.
 *
 * @param string $status Status slug.
 * @return string
 */
function zozo_eb_get_event_status_label( $status ) {
	$labels = array(
		'upcoming'           => __( 'Upcoming', 'zeventra' ),
		'current'            => __( 'Current', 'zeventra' ),
		'ended'              => __( 'Ended', 'zeventra' ),
		'recurring'          => __( 'Recurring', 'zeventra' ),
		'recurring_upcoming' => __( 'Recurring Upcoming', 'zeventra' ),
		'recurring_running'  => __( 'Recurring Running', 'zeventra' ),
		'recurring_ended'    => __( 'Recurring Ended', 'zeventra' ),
	);

	return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
}

/**
 * Format a Unix timestamp or Y-m-d / datetime string for display.
 *
 * Uses wp_date() (site timezone). Passing a bare Y-m-d string to date_i18n()
 * is unsafe — WordPress treats non-numeric values like "now", which made
 * ended events show today's date instead of the saved meta dates.
 *
 * @param int|string  $timestamp Unix timestamp, Y-m-d, or Y-m-d H:i[:s].
 * @param string|null $format    Optional PHP date format.
 * @return string
 */
function zozo_eb_format_occurrence_date( $timestamp, $format = null ) {
	if ( null === $format || '' === $format ) {
		$format = get_option( 'date_format' );
	}

	if ( is_string( $timestamp ) ) {
		$timestamp = trim( $timestamp );
		if ( '' === $timestamp ) {
			return '';
		}

		// Post meta dates are stored as Y-m-d (optionally with time).
		if ( ! is_numeric( $timestamp ) ) {
			$parsed = false;
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $timestamp ) ) {
				$parsed = zozo_eb_parse_event_datetime( $timestamp, '', false );
			} elseif ( preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}(?::\d{2})?)/', $timestamp, $m ) ) {
				$parsed = zozo_eb_parse_event_datetime( $m[1], $m[2], false );
			}

			if ( ! $parsed ) {
				return '';
			}
			$timestamp = $parsed;
		}
	}

	$timestamp = (int) $timestamp;
	if ( $timestamp <= 0 ) {
		return '';
	}

	return wp_date( $format, $timestamp );
}

/**
 * Format a start/end date (or occurrence timestamps) as a display range.
 *
 * @param int|string      $start  Start timestamp or Y-m-d.
 * @param int|string|null $end    End timestamp or Y-m-d.
 * @param string|null     $format Optional PHP date format.
 * @return string
 */
function zozo_eb_format_event_date_range( $start, $end = null, $format = null ) {
	$start_label = zozo_eb_format_occurrence_date( $start, $format );
	if ( '' === $start_label ) {
		return '';
	}

	$end_label = ( null !== $end && '' !== $end && false !== $end )
		? zozo_eb_format_occurrence_date( $end, $format )
		: '';

	if ( '' !== $end_label && $end_label !== $start_label ) {
		return $start_label . ' - ' . $end_label;
	}

	return $start_label;
}

/**
 * Normalize a calendar occurrence date value to Y-m-d (site timezone).
 *
 * @param int|string $value Unix timestamp or Y-m-d[/time] string.
 * @return string Y-m-d or empty string.
 */
function zozo_eb_calendar_occurrence_ymd( $value ) {
	if ( null === $value || false === $value || '' === $value ) {
		return '';
	}

	if ( is_numeric( $value ) ) {
		$ts = (int) $value;
		return ( $ts > 0 ) ? wp_date( 'Y-m-d', $ts ) : '';
	}

	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return $value;
	}

	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[ T]/', $value, $m ) ) {
		return $m[1];
	}

	$formatted = zozo_eb_format_occurrence_date( $value, 'Y-m-d' );
	return is_string( $formatted ) ? $formatted : '';
}

/**
 * Concise occurrence date-range label for yearly/monthly calendar event lists.
 *
 * Rules (localized via wp_date):
 * - Same day: "Dec 5"
 * - Same month/year: "Dec 5 – 8"
 * - Different months, same year: "Dec 20 – Jan 2"
 * - Different years: "Dec 20, 2026 – Jan 2, 2027"
 *
 * Does not alter occurrence timestamps — presentation only.
 *
 * @param int|string      $start Start timestamp or Y-m-d.
 * @param int|string|null $end   End timestamp or Y-m-d.
 * @return string
 */
function zozo_eb_format_calendar_occurrence_range( $start, $end = null ) {
	$start_ymd = zozo_eb_calendar_occurrence_ymd( $start );
	if ( '' === $start_ymd ) {
		return '';
	}

	$end_ymd = zozo_eb_calendar_occurrence_ymd( $end );
	if ( '' === $end_ymd ) {
		$end_ymd = $start_ymd;
	}

	$start_ts = function_exists( 'zozo_eb_parse_event_datetime' )
		? (int) zozo_eb_parse_event_datetime( $start_ymd, '12:00:00', false )
		: (int) strtotime( $start_ymd . ' 12:00:00' );
	$end_ts   = function_exists( 'zozo_eb_parse_event_datetime' )
		? (int) zozo_eb_parse_event_datetime( $end_ymd, '12:00:00', false )
		: (int) strtotime( $end_ymd . ' 12:00:00' );

	if ( $start_ts <= 0 ) {
		return '';
	}
	if ( $end_ts <= 0 ) {
		$end_ts  = $start_ts;
		$end_ymd = $start_ymd;
	}

	// Single-day occurrence.
	if ( $start_ymd === $end_ymd ) {
		return wp_date( 'M j', $start_ts );
	}

	$start_year  = wp_date( 'Y', $start_ts );
	$end_year    = wp_date( 'Y', $end_ts );
	$start_month = wp_date( 'n', $start_ts );
	$end_month   = wp_date( 'n', $end_ts );

	// Same month and year: "Dec 5 – 8".
	if ( $start_year === $end_year && $start_month === $end_month ) {
		return wp_date( 'M j', $start_ts ) . ' – ' . wp_date( 'j', $end_ts );
	}

	// Different months, same year: "Dec 20 – Jan 2".
	if ( $start_year === $end_year ) {
		return wp_date( 'M j', $start_ts ) . ' – ' . wp_date( 'M j', $end_ts );
	}

	// Different years: "Dec 20, 2026 – Jan 2, 2027".
	return wp_date( 'M j, Y', $start_ts ) . ' – ' . wp_date( 'M j, Y', $end_ts );
}

/**
 * Format occurrence time range.
 *
 * @param array{start:int,end:int} $occurrence Occurrence.
 * @return string
 */
function zozo_eb_format_occurrence_time( $occurrence ) {
	if ( empty( $occurrence['start'] ) ) {
		return '';
	}

	// Extract wall-clock times in WP timezone, then use the shared plugin formatter.
	$start_raw = wp_date( 'H:i:s', (int) $occurrence['start'] );
	$end_raw   = '';

	if ( ! empty( $occurrence['end'] ) && (int) $occurrence['end'] !== (int) $occurrence['start'] ) {
		$end_raw = wp_date( 'H:i:s', (int) $occurrence['end'] );
	}

	if ( function_exists( 'zozo_eb_format_event_time_range' ) ) {
		return zozo_eb_format_event_time_range( $start_raw, $end_raw );
	}

	$start = function_exists( 'zozo_eb_format_event_time' )
		? zozo_eb_format_event_time( $start_raw )
		: date_i18n( get_option( 'time_format' ), (int) $occurrence['start'] );

	if ( '' === $end_raw ) {
		return $start;
	}

	$end = function_exists( 'zozo_eb_format_event_time' )
		? zozo_eb_format_event_time( $end_raw )
		: date_i18n( get_option( 'time_format' ), (int) $occurrence['end'] );

	return $start . ' - ' . $end;
}

/**
 * Display date string for widgets/templates: current or next occurrence, or ended label.
 *
 * @param int         $post_id Event ID.
 * @param string|null $format  Date format.
 * @return string
 */
function zozo_eb_get_display_event_date( $post_id, $format = null ) {
	$active = zozo_eb_get_active_occurrence( $post_id );

	if ( ! $active ) {
		return __( 'Event Ended', 'zeventra' );
	}

	return zozo_eb_format_occurrence_date( $active['start'], $format );
}

/**
 * Format a Unix timestamp as site-timezone ISO-8601.
 *
 * @param int $timestamp Unix timestamp.
 * @return string
 */
function zozo_eb_format_occurrence_iso( $timestamp ) {
	$timestamp = (int) $timestamp;
	if ( $timestamp <= 0 ) {
		return '';
	}

	try {
		$dt = new DateTime( '@' . $timestamp );
		$dt->setTimezone( wp_timezone() );
		return $dt->format( 'c' );
	} catch ( Exception $e ) {
		return gmdate( 'c', $timestamp );
	}
}

/**
 * ISO-8601 datetime for countdown (next upcoming start).
 * Falls back to active occurrence start when no later occurrence exists yet.
 *
 * Prefer zozo_eb_get_countdown_display() for single-header upcoming/ongoing/ended UI.
 *
 * @param int $post_id Event ID.
 * @return string
 */
function zozo_eb_get_countdown_target_iso( $post_id ) {
	$data   = zozo_eb_get_occurrence_data( $post_id );
	$target = null;

	if ( ! empty( $data['next'] ) ) {
		$target = $data['next'];
	} elseif ( ! empty( $data['current'] ) ) {
		$target = $data['current'];
	}

	if ( empty( $target['start'] ) ) {
		return '';
	}

	return zozo_eb_format_occurrence_iso( (int) $target['start'] );
}

/**
 * Countdown display state for all countdown renderers (header, sidebar, shortcode, Elementor).
 *
 * Occurrence-resolution rule (authoritative):
 * 1. In progress — if a current occurrence exists (start ≤ now ≤ end), state is `ongoing`
 *    until that occurrence ends (multi-day spans stay ongoing for the whole span).
 *    When a following occurrence exists, `next_start_iso` / `next_end_iso` are filled so
 *    client timers can advance without a reload after the current occurrence ends.
 * 2. Between occurrences — if the previous occurrence has ended and a future occurrence
 *    exists, state is `upcoming` and start/end ISO refer to that next occurrence
 *    (never treat the series as ended solely because the first/series start is past).
 * 3. Finished — `ended` only when there is no current and no future occurrence.
 * 4. Non-recurring — same rules on the single start/end span from event meta.
 *
 * Uses `zozo_eb_get_occurrence_data()` (WP timezone + recurrence engine). Does not invent
 * occurrences or treat invalid recurrence settings as a live series.
 *
 * @param int $post_id Event ID.
 * @return array{
 *   state:string,start_iso:string,end_iso:string,
 *   next_start_iso:string,next_end_iso:string,
 *   ongoing_label:string,ended_label:string
 * }
 */
function zozo_eb_get_countdown_display( $post_id ) {
	$post_id = absint( $post_id );
	$empty   = array(
		'state'          => 'ended',
		'start_iso'      => '',
		'end_iso'        => '',
		'next_start_iso' => '',
		'next_end_iso'   => '',
		'ongoing_label'  => __( 'Event Ongoing', 'zeventra' ),
		'ended_label'    => __( 'Event Ended', 'zeventra' ),
	);

	if ( ! $post_id ) {
		return $empty;
	}

	$data = zozo_eb_get_occurrence_data( $post_id );

	if ( ! empty( $data['is_ended'] ) ) {
		return $empty;
	}

	$labels = array(
		'ongoing_label' => __( 'Event Ongoing', 'zeventra' ),
		'ended_label'   => __( 'Event Ended', 'zeventra' ),
	);

	// Prefer currently running occurrence over counting down to a later one.
	if ( ! empty( $data['current']['start'] ) ) {
		$next_start = '';
		$next_end   = '';
		if ( ! empty( $data['next']['start'] ) ) {
			$next_start = zozo_eb_format_occurrence_iso( (int) $data['next']['start'] );
			$next_end   = zozo_eb_format_occurrence_iso( (int) $data['next']['end'] );
		}

		return array_merge(
			$labels,
			array(
				'state'          => 'ongoing',
				'start_iso'      => zozo_eb_format_occurrence_iso( (int) $data['current']['start'] ),
				'end_iso'        => zozo_eb_format_occurrence_iso( (int) $data['current']['end'] ),
				'next_start_iso' => $next_start,
				'next_end_iso'   => $next_end,
			)
		);
	}

	if ( ! empty( $data['next']['start'] ) ) {
		return array_merge(
			$labels,
			array(
				'state'          => 'upcoming',
				'start_iso'      => zozo_eb_format_occurrence_iso( (int) $data['next']['start'] ),
				'end_iso'        => zozo_eb_format_occurrence_iso( (int) $data['next']['end'] ),
				'next_start_iso' => '',
				'next_end_iso'   => '',
			)
		);
	}

	return $empty;
}

/**
 * Bookable occurrence dates (Y-m-d) from today forward until final occurrence.
 *
 * @param int $post_id Event ID.
 * @return string[]
 */
function zozo_eb_get_bookable_occurrence_dates( $post_id ) {
	if ( zozo_eb_is_event_ended( $post_id ) ) {
		return array();
	}

	$settings = zozo_eb_get_recurrence_settings( $post_id );
	$today    = current_time( 'Y-m-d' );
	$now      = (int) current_time( 'timestamp' );
	$dates    = array();

	// Recurring: occurrence start dates from today through the booking horizon.
	if ( in_array( $settings['repeating'], array( 'weekly', 'monthly', 'yearly' ), true ) ) {
		try {
			$horizon_dt = new DateTimeImmutable( 'now', wp_timezone() );
			$horizon    = $horizon_dt->modify( '+2 years' )->getTimestamp();
		} catch ( Exception $e ) {
			$horizon = $now + (int) ZEVENTRA_EB_RECURRENCE_DEFAULT_HORIZON;
		}

		$occurrences = zozo_eb_get_event_occurrences(
			$post_id,
			0,
			array(
				'range_start' => $now,
				'range_end'   => $horizon,
			)
		);

		foreach ( $occurrences as $occ ) {
			$day = wp_date( 'Y-m-d', (int) $occ['start'] );
			if ( $day >= $today && (int) $occ['end'] >= $now ) {
				$dates[] = $day;
			}
		}

		return array_values( array_unique( $dates ) );
	}

	// Non-recurring: days from start..end that are still bookable.
	$start = zozo_eb_parse_event_datetime( $settings['start_date'], '00:00:00', false );
	$end   = zozo_eb_parse_event_datetime(
		$settings['end_date'] ? $settings['end_date'] : $settings['start_date'],
		'23:59:59',
		true
	);

	if ( ! $start || ! $end ) {
		return array();
	}

	$current = $start;
	while ( $current <= $end ) {
		$day = wp_date( 'Y-m-d', $current );
		if ( $day >= $today ) {
			$dates[] = $day;
		}
		$current = zozo_eb_advance_occurrence_timestamp( $current, 'daily', 1 );
		if ( $current <= 0 ) {
			break;
		}
	}

	return array_values( array_unique( $dates ) );
}

/**
 * Whether booking should remain open based on remaining occurrences.
 *
 * @param int $post_id Event ID.
 * @return bool
 */
function zozo_eb_is_booking_available_by_occurrence( $post_id ) {
	return ! zozo_eb_is_event_ended( $post_id ) && ! empty( zozo_eb_get_bookable_occurrence_dates( $post_id ) );
}

/**
 * Configurable Event Ended message (filterable / translatable).
 *
 * @param string $context single|widget|booking|countdown.
 * @return array{title:string,message:string}
 */
function zozo_eb_get_event_ended_message( $context = 'single' ) {
	$title = __( 'This event has ended.', 'zeventra' );
	$text  = __( 'All scheduled occurrences have been completed.', 'zeventra' );

	/**
	 * Filter the Event Ended copy.
	 *
	 * @param array  $message { title, message }.
	 * @param string $context Context key.
	 */
	return apply_filters(
		'zozo_eb_event_ended_message',
		array(
			'title'   => $title,
			'message' => $text,
		),
		$context
	);
}

/**
 * Render reusable Event Ended notice markup.
 *
 * @param int    $post_id Event ID.
 * @param string $context Context.
 * @param array  $args    Optional: class, show_icon.
 * @return string
 */
function zozo_eb_get_event_ended_html( $post_id = 0, $context = 'single', $args = array() ) {
	if ( $post_id && ! zozo_eb_is_event_ended( $post_id ) ) {
		return '';
	}

	$msg   = zozo_eb_get_event_ended_message( $context );
	$class = isset( $args['class'] ) ? $args['class'] : 'zozo-eb-event-ended-notice';
	$icon  = ! isset( $args['show_icon'] ) || $args['show_icon'];

	ob_start();
	?>
	<div class="<?php echo esc_attr( $class ); ?>" data-context="<?php echo esc_attr( $context ); ?>" role="status">
		<?php if ( $icon ) : ?>
			<span class="zozo-eb-event-ended-icon" aria-hidden="true">
				<i class="fa-solid fa-triangle-exclamation"></i>
			</span>
		<?php endif; ?>

		<span class="zozo-eb-event-ended-text">
			<?php echo esc_html( $msg['title'] ); ?>

			<?php if ( ! empty( $msg['message'] ) ) : ?>
				- <?php echo esc_html( $msg['message'] ); ?>
			<?php endif; ?>
		</span>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Echo Event Ended notice when event is finished.
 *
 * @param int    $post_id Event ID.
 * @param string $context Context.
 * @param array  $args    Args.
 * @return void
 */
function zozo_eb_the_event_ended_notice( $post_id, $context = 'widget', $args = array() ) {
	echo wp_kses( zozo_eb_get_event_ended_html( $post_id, $context, $args ), Helper::get_allowed_tags() );
}

/**
 * Render date badge HTML using next occurrence (or ended state).
 *
 * @param int $post_id Event ID.
 * @return string
 */
function zozo_eb_get_event_date_badge_html( $post_id ) {

    $post_id = absint( $post_id );

    $data = zozo_eb_get_occurrence_data( $post_id );

    $current = ! empty( $data['current'] ) ? $data['current'] : null;
    $next    = ! empty( $data['next'] ) ? $data['next'] : null;

    // Show current occurrence if available, otherwise next occurrence.
    $display = $current ? $current : $next;

    if ( ! $display ) {
        return '<div class="el-zozo-grid-event-date-badge zozo-eb-date-badge-ended">'
            . '<span class="el-day">—</span>'
            . '<span class="el-month">' . esc_html__( 'Ended', 'zeventra' ) . '</span>'
            . '</div>';
    }

    $ts = (int) $display['start'];

    return '<div class="el-zozo-grid-event-date-badge" data-occurrence="' . esc_attr( wp_date( 'Y-m-d', $ts ) ) . '">'
        . '<span class="el-month">' . esc_html( date_i18n( 'M', $ts ) ) . '</span>'
        . '<span class="el-day">' . esc_html( date_i18n( 'd', $ts ) ) . '</span>'
        . '<span class="el-year">' . esc_html( date_i18n( 'Y', $ts ) ) . '</span>'
        . '</div>';
}

/**
 * Sync derived occurrence meta for WP_Query sorting/filtering.
 *
 * @param int $post_id Event ID.
 * @return void
 */
function zozo_eb_sync_event_occurrence_meta( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || 'zozo_event' !== get_post_type( $post_id ) ) {
		return;
	}

	zozo_eb_clear_occurrence_cache( $post_id );
	$data = zozo_eb_get_occurrence_data( $post_id );

	$next_start = $data['next'] ? wp_date( 'Y-m-d H:i:s', $data['next']['start'] ) : '';
	$next_end   = $data['next'] ? wp_date( 'Y-m-d H:i:s', $data['next']['end'] ) : '';
	$next_day   = $data['next'] ? wp_date( 'Y-m-d', $data['next']['start'] ) : '';

	// When currently running with no later occurrence yet, keep sorting meta usable.
	if ( '' === $next_start && ! empty( $data['current'] ) ) {
		$next_start = wp_date( 'Y-m-d H:i:s', $data['current']['start'] );
		$next_end   = wp_date( 'Y-m-d H:i:s', $data['current']['end'] );
		$next_day   = wp_date( 'Y-m-d', $data['current']['start'] );
	}

	$final_end = '';
	if ( $data['never_ends'] ) {
		$final_end = '9999-12-31 23:59:59';
	} elseif ( $data['last'] ) {
		$final_end = wp_date( 'Y-m-d H:i:s', $data['last']['end'] );
	} elseif ( ! empty( $data['occurrences'] ) ) {
		$last      = end( $data['occurrences'] );
		$final_end = wp_date( 'Y-m-d H:i:s', $last['end'] );
	}

	update_post_meta( $post_id, '_zozo_next_occurrence', $next_start );
	update_post_meta( $post_id, '_zozo_next_occurrence_end', $next_end );
	update_post_meta( $post_id, '_zozo_next_occurrence_date', $next_day );
	update_post_meta( $post_id, '_zozo_final_occurrence_end', $final_end );
	update_post_meta( $post_id, '_zozo_is_event_ended', $data['is_ended'] ? '1' : '0' );
	update_post_meta( $post_id, '_zozo_runtime_status', $data['status'] );
}

/**
 * Apply upcoming/past/all occurrence filters + sort to WP_Query args.
 *
 * @param array  $args Query args.
 * @param string $mode upcoming|past|all.
 * @return array
 */
function zozo_eb_apply_occurrence_query_args( $args, $mode = 'upcoming' ) {
	$now_mysql = current_time( 'mysql' );
	$today     = current_time( 'Y-m-d' );

	if ( ! isset( $args['meta_query'] ) || ! is_array( $args['meta_query'] ) ) {
		$args['meta_query'] = array();
	}

	// Prefer derived next-occurrence meta; fall back handled by sync on save.
	switch ( $mode ) {
		case 'past':

			$args['meta_key'] = '_zozo_final_occurrence_end';

			$args['meta_query'] = [
				[
					'key'     => '_zozo_is_event_ended',
					'value'   => '1',
					'compare' => '=',
				],
			];

			$args['orderby'] = 'meta_value';
			$args['order']   = 'DESC';

		break;

		case 'upcoming':
			$args['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => '_zozo_is_event_ended',
					'value'   => '0',
					'compare' => '=',
				),
				array(
					'key'     => '_zozo_next_occurrence_date',
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			);
			$args['meta_key'] = '_zozo_next_occurrence';
			$args['orderby']  = 'meta_value';
			$args['order']    = 'ASC';
			break;

		case 'all':
		default:
			$args['meta_key'] = '_zozo_next_occurrence';
			$args['orderby']  = 'meta_value';
			$args['order']    = isset( $args['order'] ) ? $args['order'] : 'ASC';
			break;
	}

	/**
	 * Filter occurrence-aware query args.
	 *
	 * @param array  $args Query args.
	 * @param string $mode Mode.
	 */
	return apply_filters( 'zozo_eb_occurrence_query_args', $args, $mode );
}

/**
 * Strip legacy `_zozo_start_date` upcoming/past compare clauses from a meta_query.
 *
 * @param array $meta_query Meta query.
 * @return array
 */
function zozo_eb_strip_legacy_start_date_status_clauses( $meta_query ) {
	if ( empty( $meta_query ) || ! is_array( $meta_query ) ) {
		return array();
	}

	$filtered = array();
	foreach ( $meta_query as $key => $clause ) {
		if ( ! is_array( $clause ) ) {
			$filtered[ $key ] = $clause;
			continue;
		}

		if ( isset( $clause['relation'] ) ) {
			$nested = zozo_eb_strip_legacy_start_date_status_clauses( $clause );
			// Keep relation groups that still have real clauses.
			$kids = $nested;
			unset( $kids['relation'] );
			if ( ! empty( $kids ) ) {
				$filtered[ $key ] = $nested;
			}
			continue;
		}

		if (
			isset( $clause['key'], $clause['compare'] )
			&& '_zozo_start_date' === $clause['key']
			&& in_array( (string) $clause['compare'], array( '>=', '>', '<', '<=' ), true )
		) {
			continue;
		}

		$filtered[ $key ] = $clause;
	}

	return $filtered;
}

/**
 * Convert a classic start-date meta_query block to occurrence-aware listing filter.
 *
 * @param array  $args Existing WP_Query args.
 * @param string $mode upcoming|past|all.
 * @return array
 */
function zozo_eb_upgrade_query_to_next_occurrence( $args, $mode = 'upcoming' ) {
	if ( ! empty( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
		$args['meta_query'] = zozo_eb_strip_legacy_start_date_status_clauses( $args['meta_query'] );
	}

	// Replace series-start sort keys with occurrence-aware sorting via apply helper.
	if ( isset( $args['meta_key'] ) && '_zozo_start_date' === $args['meta_key'] ) {
		unset( $args['meta_key'] );
	}

	return zozo_eb_apply_occurrence_query_args( $args, $mode );
}

/**
 * Candidate WP_Query for events that may have occurrences overlapping a date window.
 *
 * Uses derived `_zozo_final_occurrence_end` so recurring series whose original
 * `_zozo_start_date` is before the window are still included. Callers that need
 * exact occurrence rows should expand with `zozo_eb_get_event_occurrences( …, range )`.
 *
 * @param array  $args         WP_Query args.
 * @param string $window_start Y-m-d inclusive.
 * @param string $window_end   Y-m-d inclusive.
 * @return array
 */
function zozo_eb_apply_occurrence_date_window_query_args( $args, $window_start, $window_end ) {
	$window_start = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $window_start ) ? (string) $window_start : '';
	$window_end   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $window_end ) ? (string) $window_end : '';

	if ( '' === $window_start && '' === $window_end ) {
		return zozo_eb_apply_occurrence_query_args( $args, 'all' );
	}

	if ( '' === $window_start ) {
		$window_start = '1970-01-01';
	}
	if ( '' === $window_end ) {
		$window_end = '9999-12-31';
	}

	if ( ! isset( $args['meta_query'] ) || ! is_array( $args['meta_query'] ) ) {
		$args['meta_query'] = array();
	}

	$args['meta_query'][] = array(
		'relation' => 'AND',
		array(
			'key'     => '_zozo_start_date',
			'value'   => $window_end,
			'compare' => '<=',
			'type'    => 'DATE',
		),
		array(
			'relation' => 'OR',
			array(
				'key'     => '_zozo_final_occurrence_end',
				'value'   => $window_start . ' 00:00:00',
				'compare' => '>=',
				'type'    => 'DATETIME',
			),
			array(
				'key'     => '_zozo_final_occurrence_end',
				'compare' => 'NOT EXISTS',
			),
		),
	);

	$args['meta_key'] = '_zozo_next_occurrence';
	$args['orderby']  = 'meta_value';
	$args['order']    = isset( $args['order'] ) ? $args['order'] : 'ASC';

	/**
	 * Filter date-window candidate query args.
	 *
	 * @param array  $args         Query args.
	 * @param string $window_start Start Y-m-d.
	 * @param string $window_end   End Y-m-d.
	 */
	return apply_filters( 'zozo_eb_occurrence_date_window_query_args', $args, $window_start, $window_end );
}

/**
 * Listing display dates for cards/widgets (active occurrence, else original meta).
 *
 * @param int $post_id Event ID.
 * @return array{start:string,end:string,start_ts:int,end_ts:int,is_ended:bool}
 */
function zozo_eb_get_listing_event_dates( $post_id ) {
	$post_id = absint( $post_id );
	$start   = (string) get_post_meta( $post_id, '_zozo_start_date', true );
	$end     = (string) get_post_meta( $post_id, '_zozo_end_date', true );
	$is_ended = function_exists( 'zozo_eb_is_event_ended' ) ? zozo_eb_is_event_ended( $post_id ) : false;

	$start_ts = 0;
	$end_ts   = 0;

	if ( function_exists( 'zozo_eb_get_active_occurrence' ) ) {
		$active = zozo_eb_get_active_occurrence( $post_id );
		if ( $active && ! empty( $active['start'] ) ) {
			$start_ts = (int) $active['start'];
			$end_ts   = ! empty( $active['end'] ) ? (int) $active['end'] : $start_ts;
			$start    = wp_date( 'Y-m-d', $start_ts );
			$end      = wp_date( 'Y-m-d', $end_ts );
		} elseif ( $is_ended && function_exists( 'zozo_eb_get_last_occurrence' ) ) {
			$last = zozo_eb_get_last_occurrence( $post_id );
			if ( $last && ! empty( $last['start'] ) ) {
				$start_ts = (int) $last['start'];
				$end_ts   = ! empty( $last['end'] ) ? (int) $last['end'] : $start_ts;
				$start    = wp_date( 'Y-m-d', $start_ts );
				$end      = wp_date( 'Y-m-d', $end_ts );
			}
		}
	}

	if ( ! $start_ts && '' !== $start ) {
		$start_ts = (int) zozo_eb_parse_event_datetime( $start, '', false );
	}
	if ( ! $end_ts && '' !== $end ) {
		$end_ts = (int) zozo_eb_parse_event_datetime( $end, '', true );
	}

	return array(
		'start'    => $start,
		'end'      => $end ? $end : $start,
		'start_ts' => $start_ts,
		'end_ts'   => $end_ts ? $end_ts : $start_ts,
		'is_ended' => (bool) $is_ended,
	);
}

/**
 * Hook: sync meta when an event is saved.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 * @return void
 */
function zozo_eb_on_save_sync_occurrence_meta( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( ! $post || 'zozo_event' !== $post->post_type ) {
		return;
	}
	zozo_eb_sync_event_occurrence_meta( $post_id );
	update_post_meta( $post_id, '_zozo_occurrence_synced_at', time() );
}
add_action( 'save_post_zozo_event', 'zozo_eb_on_save_sync_occurrence_meta', 20, 2 );

/**
 * Daily cron: refresh next occurrence for published events.
 *
 * @return void
 */
function zozo_eb_cron_sync_occurrences() {
	$q = new WP_Query(
		array(
			'post_type'      => 'zozo_event',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => '_zozo_is_event_ended',
					'value'   => '1',
					'compare' => '!=',
				),
			),
		)
	);

	foreach ( $q->posts as $id ) {
		zozo_eb_sync_event_occurrence_meta( (int) $id );
		update_post_meta( (int) $id, '_zozo_occurrence_synced_at', time() );
	}
}
add_action( 'zozo_eb_daily_occurrence_sync', 'zozo_eb_cron_sync_occurrences' );

/**
 * Schedule daily occurrence sync.
 *
 * @return void
 */
function zozo_eb_schedule_occurrence_cron() {
	if ( ! wp_next_scheduled( 'zozo_eb_daily_occurrence_sync' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'zozo_eb_daily_occurrence_sync' );
	}
}
add_action( 'init', 'zozo_eb_schedule_occurrence_cron', 20 );

/**
 * Normalize a calendar list-row date field to Y-m-d for sorting.
 *
 * Invalid/missing start dates sort last. Missing end falls back to start.
 *
 * @param array  $row   Row with start/end (Y-m-d) and optional start_ts/end_ts.
 * @param string $field 'start' or 'end'.
 * @return string Y-m-d sortable key.
 */
function zozo_eb_calendar_list_row_date_key( $row, $field ) {
	$row   = is_array( $row ) ? $row : array();
	$field = ( 'end' === $field ) ? 'end' : 'start';
	$raw   = isset( $row[ $field ] ) ? (string) $row[ $field ] : '';

	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
		return $raw;
	}

	$ts_key = $field . '_ts';
	if ( ! empty( $row[ $ts_key ] ) && (int) $row[ $ts_key ] > 0 ) {
		return function_exists( 'wp_date' )
			? wp_date( 'Y-m-d', (int) $row[ $ts_key ] )
			: gmdate( 'Y-m-d', (int) $row[ $ts_key ] );
	}

	if ( 'end' === $field ) {
		$start_key = zozo_eb_calendar_list_row_date_key( $row, 'start' );
		return ( '9999-12-31' !== $start_key ) ? $start_key : '9999-12-31';
	}

	return '9999-12-31';
}

/**
 * Compare calendar list rows: start ASC, end ASC, event id ASC.
 *
 * Used by monthly sidebar and yearly shortcode event lists only.
 *
 * @param array $a Row.
 * @param array $b Row.
 * @return int
 */
function zozo_eb_compare_calendar_list_rows( $a, $b ) {
	$a_start = zozo_eb_calendar_list_row_date_key( $a, 'start' );
	$b_start = zozo_eb_calendar_list_row_date_key( $b, 'start' );
	if ( $a_start !== $b_start ) {
		return ( $a_start < $b_start ) ? -1 : 1;
	}

	$a_end = zozo_eb_calendar_list_row_date_key( $a, 'end' );
	$b_end = zozo_eb_calendar_list_row_date_key( $b, 'end' );
	if ( $a_end !== $b_end ) {
		return ( $a_end < $b_end ) ? -1 : 1;
	}

	$a_id = isset( $a['id'] ) ? (int) $a['id'] : 0;
	$b_id = isset( $b['id'] ) ? (int) $b['id'] : 0;
	if ( $a_id === $b_id ) {
		return 0;
	}

	return ( $a_id < $b_id ) ? -1 : 1;
}

/**
 * Sort calendar list rows in place (start → end → id).
 *
 * @param array $rows List rows by reference.
 * @return array Sorted rows.
 */
function zozo_eb_sort_calendar_list_rows( &$rows ) {
	if ( ! is_array( $rows ) || count( $rows ) < 2 ) {
		return is_array( $rows ) ? $rows : array();
	}

	usort( $rows, 'zozo_eb_compare_calendar_list_rows' );
	return $rows;
}
