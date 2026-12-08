<?php
defined( 'ABSPATH' ) || exit;

/**
 * Works out which times can be booked for a date and party size, and which table to use.
 *
 * Rules:
 *  - Service periods come from weekly hours. Add-ons can change a day through the
 *    "primores_day_info" filter (different hours, closed, a cover limit, notes for guests and staff).
 *  - A slot needs a free table whose seat range fits the party for the whole dining duration.
 *    If no floor plan exists yet, only pacing / capacity limits apply.
 *  - Pacing: optional cap on covers starting in the same slot.
 *  - Optional per-day limits from add-ons: total covers and largest online party.
 */
class Primores_Availability {

	public static function to_min( $hhmm ) {
		$p = explode( ':', $hhmm );
		return (int) $p[0] * 60 + (int) ( $p[1] ?? 0 );
	}

	public static function to_hhmm( $min ) {
		return sprintf( '%02d:%02d', intdiv( $min, 60 ), $min % 60 );
	}

	/**
	 * What a date looks like: service periods, whether it's closed, and optional limits and notes.
	 *
	 * @return array {
	 *   date, periods: [ {start,end} ], closed: bool,
	 *   max_party: int (0 = no extra limit), capacity: int total covers (0 = none),
	 *   link_id: int stored on new reservations (0 = none),
	 *   notes: [ {title, description} ] shown to guests, staff_notes: [ {text, closed} ] shown on the host stand
	 * }
	 */
	public static function day_info( $date ) {
		$dow   = (int) ( new DateTimeImmutable( $date, wp_timezone() ) )->format( 'w' );
		$hours = Primores_Settings::get( 'hours' );
		$info  = array(
			'date'        => $date,
			'periods'     => $hours[ $dow ] ?? array(),
			'closed'      => false,
			'max_party'   => 0,
			'capacity'    => 0,
			'link_id'     => 0,
			'notes'       => array(),
			'staff_notes' => array(),
		);
		$info = (array) apply_filters( 'primores_day_info', $info, $date );
		return array_merge( array( 'periods' => array(), 'closed' => false, 'max_party' => 0, 'capacity' => 0, 'link_id' => 0, 'notes' => array(), 'staff_notes' => array() ), $info );
	}

	/** Does table $tid have a conflicting reservation between [$start,$end) minutes? */
	private static function table_busy( $tid, $start, $end, $reservations, $exclude_id ) {
		foreach ( $reservations as $r ) {
			if ( $r['id'] === $exclude_id || ! in_array( $tid, $r['table_ids'], true ) ) {
				continue;
			}
			$rs = self::to_min( $r['time'] );
			$re = $rs + $r['duration'];
			if ( $start < $re && $rs < $end ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Best free table for a party at a time, or 0. Smallest fitting table wins.
	 */
	public static function find_table( $time, $party, $duration, $reservations, $tables, $online_only, $exclude_id = 0 ) {
		$start = self::to_min( $time );
		$end   = $start + $duration;
		usort( $tables, function ( $a, $b ) {
			return $a['max_seats'] <=> $b['max_seats'] ?: $a['id'] <=> $b['id'];
		} );
		foreach ( $tables as $t ) {
			if ( $online_only && ! $t['online'] ) {
				continue;
			}
			if ( $party < $t['min_seats'] || $party > $t['max_seats'] ) {
				continue;
			}
			if ( ! self::table_busy( $t['id'], $start, $end, $reservations, $exclude_id ) ) {
				return $t['id'];
			}
		}
		return 0;
	}

	/** Distance (floor-plan px) within which two tables count as "next to each other". */
	const COMBINE_GAP = 60;
	/** Largest number of tables pushed together automatically. */
	const COMBINE_MAX = 4;

	public static function adjacent( $a, $b ) {
		if ( $a['area_id'] !== $b['area_id'] ) {
			return false;
		}
		$dx = max( 0, max( $a['x'], $b['x'] ) - min( $a['x'] + $a['w'], $b['x'] + $b['w'] ) );
		$dy = max( 0, max( $a['y'], $b['y'] ) - min( $a['y'] + $a['h'], $b['y'] + $b['h'] ) );
		return $dx <= self::COMBINE_GAP && $dy <= self::COMBINE_GAP;
	}

	/**
	 * Best tables for a party: a single fitting table if one is free, otherwise the smallest
	 * group of neighbouring "combinable" tables (same area, next to each other) that seats everyone.
	 *
	 * @return int[] table ids (empty = nothing fits)
	 */
	public static function find_tables( $time, $party, $duration, $reservations, $tables, $online_only, $exclude_id = 0 ) {
		$single = self::find_table( $time, $party, $duration, $reservations, $tables, $online_only, $exclude_id );
		if ( $single ) {
			return array( $single );
		}
		$start = self::to_min( $time );
		$end   = $start + $duration;
		$free  = array();
		foreach ( $tables as $t ) {
			if ( empty( $t['combinable'] ) || ( $online_only && ! $t['online'] ) ) {
				continue;
			}
			if ( ! self::table_busy( $t['id'], $start, $end, $reservations, $exclude_id ) ) {
				$free[ $t['id'] ] = $t;
			}
		}
		if ( count( $free ) < 2 ) {
			return array();
		}
		// Neighbour lists.
		$nb = array();
		foreach ( $free as $id => $t ) {
			$nb[ $id ] = array();
			foreach ( $free as $id2 => $t2 ) {
				if ( $id !== $id2 && self::adjacent( $t, $t2 ) ) {
					$nb[ $id ][] = $id2;
				}
			}
		}
		// Grow connected groups outward from each table; keep the tightest fit.
		$best  = null;
		$seen  = array();
		$stack = array();
		foreach ( array_keys( $free ) as $id ) {
			$stack[] = array( $id );
		}
		while ( $stack ) {
			$group = array_pop( $stack );
			sort( $group );
			$key = implode( ',', $group );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$seats        = 0;
			foreach ( $group as $gid ) {
				$seats += $free[ $gid ]['max_seats'];
			}
			if ( count( $group ) > 1 && $seats >= $party ) {
				$score = array( $seats, count( $group ), $key );
				if ( ! $best || $score < $best['score'] ) {
					$best = array( 'score' => $score, 'ids' => $group );
				}
				continue; // Adding more tables would only make it bigger.
			}
			if ( count( $group ) >= self::COMBINE_MAX ) {
				continue;
			}
			foreach ( $group as $gid ) {
				foreach ( $nb[ $gid ] as $n ) {
					if ( ! in_array( $n, $group, true ) ) {
						$stack[] = array_merge( $group, array( $n ) );
					}
				}
			}
		}
		return $best ? array_map( 'intval', $best['ids'] ) : array();
	}

	/**
	 * Suggest tables to seat a party right now (walk-ins, seating a guest who arrived).
	 * Seated parties block their tables until they are finished, even if they run long.
	 */
	public static function suggest_now( $date, $party, $exclude_id = 0 ) {
		$now  = current_datetime();
		$nowm = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		$res  = array();
		foreach ( Primores_DB::reservations_for_date( $date, Primores_DB::ACTIVE_STATUSES ) as $r ) {
			if ( 'seated' === $r['status'] ) {
				$end           = self::to_min( $r['time'] ) + $r['duration'];
				$r['time']     = self::to_hhmm( $nowm );
				$r['duration'] = max( 30, $end - $nowm );
			}
			$res[] = $r;
		}
		$duration = Primores_Settings::duration_for( $party );
		return self::find_tables( self::to_hhmm( $nowm ), $party, $duration, $res, Primores_DB::get_tables(), false, $exclude_id );
	}

	/** Is the date bookable online (window + not in the past)? */
	public static function date_in_window( $date ) {
		$today = current_datetime()->format( 'Y-m-d' );
		$last  = current_datetime()->modify( '+' . (int) Primores_Settings::get( 'window_days' ) . ' days' )->format( 'Y-m-d' );
		return $date >= $today && $date <= $last;
	}

	/**
	 * Slots for a date.
	 *
	 * @param string $context 'online' (guest-facing, strict) or 'host' (staff: shows every slot with reasons).
	 * @return array { info, slots: [ { time, available, table_id, reason } ] }
	 */
	public static function slots( $date, $party, $context = 'online', $exclude_id = 0 ) {
		$info   = self::day_info( $date );
		$online = 'online' === $context;
		$result = array(
			'date'    => $date,
			'closed'  => $info['closed'],
			'notes'   => array_values( (array) $info['notes'] ),
			'staff_notes' => 'host' === $context ? array_values( (array) $info['staff_notes'] ) : array(),
			'slots'   => array(),
			'message' => '',
		);

		if ( $online ) {
			if ( ! self::date_in_window( $date ) ) {
				$result['message'] = __( 'Online booking is not available for that date.', 'primo-reservations' );
				return $result;
			}
			if ( $info['closed'] ) {
				$result['message'] = __( 'We are closed on this date.', 'primo-reservations' );
				return $result;
			}
			$max_online = (int) Primores_Settings::get( 'max_party_online' );
			if ( $info['max_party'] ) {
				$max_online = min( $max_online, (int) $info['max_party'] );
			}
			if ( $party > $max_online ) {
				$phone             = Primores_Settings::get( 'phone' );
				$result['message'] = $phone
					/* translators: 1: max party, 2: phone */
					? sprintf( __( 'For parties larger than %1$d, please call us at %2$s.', 'primo-reservations' ), $max_online, $phone )
					/* translators: %d: max party */
					: sprintf( __( 'For parties larger than %d, please call us.', 'primo-reservations' ), $max_online );
				return $result;
			}
		}

		if ( empty( $info['periods'] ) ) {
			$result['message'] = __( 'We are not open for reservations on this date.', 'primo-reservations' );
			if ( $online ) {
				return $result;
			}
		}

		$reservations = Primores_DB::reservations_for_date( $date, Primores_DB::ACTIVE_STATUSES );
		$tables       = Primores_DB::get_tables();
		if ( $online ) {
			// Tables an add-on books through its own form (e.g. a private dining room) are left out.
			$private = array_map( 'intval', (array) apply_filters( 'primores_reserved_table_ids', array() ) );
			$tables  = array_values( array_filter( $tables, function ( $t ) use ( $private ) {
				return ! in_array( $t['id'], $private, true );
			} ) );
		}
		$has_tables   = ! empty( $tables );
		$interval     = (int) Primores_Settings::get( 'interval' );
		$pacing       = (int) Primores_Settings::get( 'max_covers_slot' );
		$duration     = Primores_Settings::duration_for( $party );

		$now_min  = -1;
		$today    = current_datetime()->format( 'Y-m-d' );
		if ( $online && $date === $today ) {
			$now     = current_datetime();
			$now_min = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' ) + (int) Primores_Settings::get( 'min_notice' );
		}

		$day_covers = 0;
		if ( $info['capacity'] ) {
			foreach ( $reservations as $r ) {
				if ( $r['id'] !== $exclude_id ) {
					$day_covers += $r['party_size'];
				}
			}
		}

		foreach ( $info['periods'] as $p ) {
			$start = self::to_min( $p['start'] );
			$end   = self::to_min( $p['end'] );
			for ( $m = $start; $m <= $end; $m += $interval ) {
				$time   = self::to_hhmm( $m );
				$reason = '';
				$ids    = array();

				if ( $now_min >= 0 && $m < $now_min ) {
					continue; // Too soon / in the past: hide for guests.
				}
				if ( $pacing ) {
					$covers = 0;
					foreach ( $reservations as $r ) {
						if ( $r['id'] !== $exclude_id && $r['time'] === $time ) {
							$covers += $r['party_size'];
						}
					}
					if ( $covers + $party > $pacing ) {
						$reason = 'pacing';
					}
				}
				if ( ! $reason && $info['capacity'] && $day_covers + $party > (int) $info['capacity'] ) {
					$reason = 'day_full';
				}
				if ( $has_tables ) {
					$ids = self::find_tables( $time, $party, $duration, $reservations, $tables, $online, $exclude_id );
					if ( ! $ids && ! $reason ) {
						$reason = 'no_table';
					}
				}
				$available = '' === $reason;
				if ( $online && ! $available ) {
					continue;
				}
				$result['slots'][] = array(
					'time'      => $time,
					'available' => $available,
					'table_ids' => $ids,
					'reason'    => $reason,
				);
			}
		}

		if ( $online && empty( $result['slots'] ) && '' === $result['message'] ) {
			$result['message'] = __( 'Sorry, we are fully booked for that party size on this date. Try another day.', 'primo-reservations' );
		}
		return $result;
	}

	/** Strict check used right before saving an online booking (prevents double-booking races). */
	public static function check_online( $date, $time, $party ) {
		$res = self::slots( $date, $party, 'online' );
		foreach ( $res['slots'] as $s ) {
			if ( $s['time'] === $time && $s['available'] ) {
				return $s;
			}
		}
		return false;
	}
}
