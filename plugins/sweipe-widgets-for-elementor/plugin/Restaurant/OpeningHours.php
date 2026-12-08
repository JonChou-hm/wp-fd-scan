<?php
/**
 * Opening hours, open-now, next change (RS-3d).
 *
 * Reads a location's hours and answers the four questions the HTML shell asks —
 * "Open now · until 23:30", "Closed now", "Opens at 12:00", "Opens Tuesday at 12:00" —
 * plus today's range for the footer and JSON-LD's openingHoursSpecification. Every
 * consumer (chip, ordering gate, reservation picker, footer, schema) goes through here,
 * so the answer is the same everywhere and cached per location per minute.
 *
 * Periods may cross midnight ("18:00–01:00" is Friday's period; at 00:30 on Saturday
 * the kitchen is still open on Friday's hours). Special dates override a weekday.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Restaurant;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Hours engine.
 */
final class OpeningHours {

	/**
	 * The default location's id, or 0 when none exists.
	 *
	 * The flagged one; failing that the oldest published location.
	 *
	 * @return int
	 */
	public static function default_location_id(): int {
		/**
		 * Filter the current location before the stored default is consulted (D-R3: the
		 * visitor's choice, a per-page override).
		 *
		 * @param int $id Location id (0 = none chosen).
		 */
		$chosen = (int) apply_filters( 'sweipe_current_location_id', 0 );

		if ( $chosen > 0 && 'location' === get_post_type( $chosen ) && 'publish' === get_post_status( $chosen ) ) {
			return $chosen;
		}

		$cached = wp_cache_get( 'default_location', 'sweipe_restaurant' );

		if ( is_int( $cached ) ) {
			return $cached;
		}

		$ids = get_posts(
			array(
				'post_type'      => 'location',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => Meta::LOC_IS_DEFAULT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		if ( empty( $ids ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'location',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
				)
			);
		}

		$id = empty( $ids ) ? 0 : (int) $ids[0];
		wp_cache_set( 'default_location', $id, 'sweipe_restaurant', 60 );

		return $id;
	}

	/**
	 * Resolve a location id: the given one, or the default.
	 *
	 * @param int $location_id Location id or 0.
	 * @return int
	 */
	public static function resolve( int $location_id = 0 ): int {
		return $location_id > 0 ? $location_id : self::default_location_id();
	}

	/**
	 * The location's timezone.
	 *
	 * @param int $location_id Location id.
	 * @return DateTimeZone
	 */
	public static function timezone( int $location_id ): DateTimeZone {
		$tz = (string) get_post_meta( $location_id, Meta::LOC_TIMEZONE, true );

		if ( '' !== $tz && in_array( $tz, timezone_identifiers_list(), true ) ) {
			return new DateTimeZone( $tz );
		}

		return wp_timezone();
	}

	/**
	 * The weekly hours: `{ mon: [[open, close], …], … }`.
	 *
	 * @param int $location_id Location id.
	 * @return array<string, array<int, array<int, string>>>
	 */
	public static function week( int $location_id, string $set = '' ): array {
		if ( '' !== $set ) {
			$sets = self::sets( $location_id );

			return $sets[ $set ]['hours'] ?? array();
		}

		$hours = get_post_meta( $location_id, Meta::LOC_HOURS, true );

		return is_array( $hours ) ? Meta::sanitize_hours( $hours ) : array();
	}

	/**
	 * The location's named hour sets (#372) — kitchen / bar / terrace on one address — keyed by key.
	 *
	 * @param int $location_id Location id (0 = default).
	 * @return array<string, array{key: string, label: string, hours: array}>
	 */
	public static function sets( int $location_id = 0 ): array {
		$rows = get_post_meta( self::resolve( $location_id ), Meta::LOC_HOUR_SETS, true );
		$out  = array();

		foreach ( is_array( $rows ) ? Meta::sanitize_hour_sets( $rows ) : array() as $row ) {
			$out[ $row['key'] ] = $row;
		}

		return $out;
	}

	/**
	 * One state line per hour set — "Kitchen · until 22:00", "Bar · opens at 17:00" — or the venue
	 * alone when it has no sets. What a header row, a footer column and a location card print.
	 *
	 * @param int                    $location_id Location id (0 = default).
	 * @param DateTimeImmutable|null $now         The moment; null = now.
	 * @return array<int, array{key: string, label: string, state: array, text: string}>
	 */
	public static function lines( int $location_id = 0, ?DateTimeImmutable $now = null ): array {
		$location_id = self::resolve( $location_id );
		$sets        = self::sets( $location_id );
		$out         = array();

		if ( empty( $sets ) ) {
			$state = self::state( $location_id, $now );

			return $state['has_hours'] ? array( array( 'key' => '', 'label' => '', 'state' => $state, 'text' => $state['label'] ) ) : array();
		}

		foreach ( $sets as $key => $set ) {
			$state = self::state( $location_id, $now, $key );
			$tz    = self::timezone( $location_id );

			if ( $state['open'] && $state['until'] ) {
				/* translators: 1: hour set label (Kitchen), 2: closing time */
				$text = sprintf( __( '%1$s until %2$s', 'sweipe-widgets-for-elementor' ), $set['label'], wp_date( get_option( 'time_format' ), $state['until']->getTimestamp(), $tz ) );
			} else {
				/* translators: 1: hour set label (Bar), 2: the closed state ("opens at 17:00") */
				$text = sprintf( __( '%1$s · %2$s', 'sweipe-widgets-for-elementor' ), $set['label'], lcfirst( $state['label'] ) );
			}

			$out[] = array( 'key' => $key, 'label' => $set['label'], 'state' => $state, 'text' => $text );
		}

		return $out;
	}

	/**
	 * The periods that apply on a calendar date, special dates considered.
	 *
	 * @param int               $location_id Location id.
	 * @param DateTimeImmutable $date        Any moment on that date, in the location's zone.
	 * @return array<int, array<int, string>> Empty when closed.
	 */
	public static function periods_on( int $location_id, DateTimeImmutable $date, string $set = '' ): array {
		$ymd = $date->format( 'Y-m-d' );

		foreach ( self::special_dates( $location_id ) as $row ) {
			if ( $row['date'] !== $ymd ) {
				continue;
			}

			if ( $row['closed'] || '' === $row['open'] || '' === $row['close'] ) {
				return array();
			}

			return array( array( $row['open'], $row['close'] ) );
		}

		$week = self::week( $location_id, $set );

		return $week[ strtolower( $date->format( 'D' ) ) ] ?? array();
	}

	/**
	 * Special dates.
	 *
	 * @param int $location_id Location id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function special_dates( int $location_id ): array {
		$rows = get_post_meta( $location_id, Meta::LOC_SPECIAL_DATES, true );

		return is_array( $rows ) ? Meta::sanitize_special_dates( $rows ) : array();
	}

	/**
	 * The open intervals as absolute moments around a date: yesterday's overnight tail,
	 * today's periods, tomorrow's — enough to answer "now" and "next change".
	 *
	 * @param int               $location_id Location id.
	 * @param DateTimeImmutable $now         The moment, in the location's zone.
	 * @param int               $days_ahead  How many days forward to include.
	 * @return array<int, array{0: DateTimeImmutable, 1: DateTimeImmutable}>
	 */
	private static function intervals( int $location_id, DateTimeImmutable $now, int $days_ahead = 8, string $set = '' ): array {
		$out   = array();
		$start = $now->setTime( 0, 0 )->modify( '-1 day' );

		for ( $i = 0; $i <= $days_ahead + 1; $i++ ) {
			$day = $start->modify( "+{$i} day" );

			foreach ( self::periods_on( $location_id, $day, $set ) as $period ) {
				list( $oh, $om ) = array_map( 'intval', explode( ':', $period[0] ) );
				list( $ch, $cm ) = array_map( 'intval', explode( ':', $period[1] ) );

				$open  = $day->setTime( $oh, $om );
				$close = $day->setTime( $ch, $cm );

				if ( $close <= $open ) {
					$close = $close->modify( '+1 day' );
				}

				$out[] = array( $open, $close );
			}
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);

		return $out;
	}

	/**
	 * The state at a moment.
	 *
	 * @param int                    $location_id Location id (0 = default).
	 * @param DateTimeImmutable|null $now         The moment; null = now.
	 * @return array{open: bool, label: string, until: ?DateTimeImmutable, opens: ?DateTimeImmutable, today: string, has_hours: bool}
	 */
	public static function state( int $location_id = 0, ?DateTimeImmutable $now = null, string $set = '' ): array {
		$location_id = self::resolve( $location_id );
		$tz          = self::timezone( $location_id );
		$now         = $now ? $now->setTimezone( $tz ) : new DateTimeImmutable( 'now', $tz );

		$key    = 'sweipe_oh_' . $location_id . '_' . $set . '_' . $now->format( 'YmdHi' );
		$cached = wp_cache_get( $key, 'sweipe_restaurant' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$intervals = self::intervals( $location_id, $now, 8, $set );
		$state     = array(
			'open'      => false,
			'label'     => __( 'Closed now', 'sweipe-widgets-for-elementor' ),
			'until'     => null,
			'opens'     => null,
			'today'     => self::today_label( $location_id, $now, $set ),
			'has_hours' => ! empty( self::week( $location_id, $set ) ),
		);

		foreach ( $intervals as $interval ) {
			if ( $now >= $interval[0] && $now < $interval[1] ) {
				$state['open']  = true;
				$state['until'] = $interval[1];
				$state['label'] = sprintf(
					/* translators: %s: closing time */
					__( 'Open now · until %s', 'sweipe-widgets-for-elementor' ),
					wp_date( get_option( 'time_format' ), $interval[1]->getTimestamp(), $tz )
				);
				break;
			}

			if ( $interval[0] > $now ) {
				$state['opens'] = $interval[0];
				$same_day       = $interval[0]->format( 'Y-m-d' ) === $now->format( 'Y-m-d' );
				$state['label'] = $same_day
					? sprintf(
						/* translators: %s: opening time */
						__( 'Opens at %s', 'sweipe-widgets-for-elementor' ),
						wp_date( get_option( 'time_format' ), $interval[0]->getTimestamp(), $tz )
					)
					: sprintf(
						/* translators: 1: weekday, 2: opening time */
						__( 'Opens %1$s at %2$s', 'sweipe-widgets-for-elementor' ),
						wp_date( 'l', $interval[0]->getTimestamp(), $tz ),
						wp_date( get_option( 'time_format' ), $interval[0]->getTimestamp(), $tz )
					);
				break;
			}
		}

		wp_cache_set( $key, $state, 'sweipe_restaurant', 90 );

		return $state;
	}

	/**
	 * Whether the location is open at a moment.
	 *
	 * @param int                    $location_id Location id (0 = default).
	 * @param DateTimeImmutable|null $now         The moment; null = now.
	 * @return bool
	 */
	public static function is_open( int $location_id = 0, ?DateTimeImmutable $now = null, string $set = '' ): bool {
		return self::state( $location_id, $now, $set )['open'];
	}

	/**
	 * Today's range as text: "12:00 – 23:30", two periods joined with a comma, or "Closed".
	 *
	 * @param int                    $location_id Location id (0 = default).
	 * @param DateTimeImmutable|null $now         The day; null = today.
	 * @return string
	 */
	public static function today_label( int $location_id = 0, ?DateTimeImmutable $now = null, string $set = '' ): string {
		$location_id = self::resolve( $location_id );
		$tz          = self::timezone( $location_id );
		$now         = $now ? $now->setTimezone( $tz ) : new DateTimeImmutable( 'now', $tz );
		$periods     = self::periods_on( $location_id, $now, $set );

		if ( empty( $periods ) ) {
			return __( 'Closed', 'sweipe-widgets-for-elementor' );
		}

		return implode(
			', ',
			array_map(
				static function ( $p ) {
					return $p[0] . ' – ' . $p[1];
				},
				$periods
			)
		);
	}

	/**
	 * The week as rows for a table: [ [ key, label, text, is_today ], … ], Monday first.
	 *
	 * @param int $location_id Location id (0 = default).
	 * @return array<int, array{key: string, label: string, text: string, today: bool, periods: array}>
	 */
	public static function week_rows( int $location_id = 0, string $set = '' ): array {
		$location_id = self::resolve( $location_id );
		$week        = self::week( $location_id, $set );
		$tz          = self::timezone( $location_id );
		$today       = strtolower( ( new DateTimeImmutable( 'now', $tz ) )->format( 'D' ) );
		$monday      = new DateTimeImmutable( 'monday this week', $tz );
		$rows        = array();

		foreach ( Meta::DAYS as $i => $day ) {
			$periods = $week[ $day ] ?? array();
			$rows[]  = array(
				'key'     => $day,
				'label'   => wp_date( 'l', $monday->modify( "+{$i} day" )->getTimestamp(), $tz ),
				'text'    => empty( $periods )
					? __( 'Closed', 'sweipe-widgets-for-elementor' )
					: implode(
						', ',
						array_map(
							static function ( $p ) {
								return $p[0] . ' – ' . $p[1];
							},
							$periods
						)
					),
				'today'   => $day === $today,
				'periods' => $periods,
			);
		}

		return $rows;
	}

	/**
	 * Schema.org `openingHoursSpecification`.
	 *
	 * @param int $location_id Location id (0 = default).
	 * @return array<int, array<string, string>>
	 */
	public static function specification( int $location_id = 0 ): array {
		$names = array(
			'mon' => 'Monday',
			'tue' => 'Tuesday',
			'wed' => 'Wednesday',
			'thu' => 'Thursday',
			'fri' => 'Friday',
			'sat' => 'Saturday',
			'sun' => 'Sunday',
		);
		$out   = array();

		foreach ( self::week( self::resolve( $location_id ) ) as $day => $periods ) {
			foreach ( $periods as $period ) {
				$out[] = array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => 'https://schema.org/' . $names[ $day ],
					'opens'     => $period[0],
					'closes'    => $period[1],
				);
			}
		}

		return $out;
	}

	/**
	 * Locations for a select control: 0 → the default, then every published location.
	 *
	 * @return array<int, string>
	 */
	public static function location_choices(): array {
		$choices = array( 0 => __( 'Default location', 'sweipe-widgets-for-elementor' ) );

		if ( ! post_type_exists( 'location' ) ) {
			return $choices;
		}

		foreach ( get_posts( array( 'post_type' => 'location', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC' ) ) as $location ) {
			$choices[ (int) $location->ID ] = $location->post_title;
		}

		return $choices;
	}

	/**
	 * The open-now chip (A-R1): one chip the Chips widget renders in the `open-now` role.
	 *
	 * The dot is the live signal — success while open, danger while closed — and the
	 * label is the state sentence. `value` carries today's range when asked for.
	 *
	 * @param int  $location_id Location id (0 = default).
	 * @param bool $show_today  Append today's range as the trailing value.
	 * @return array<string, string>|null Null when there is no location with hours.
	 */
	public static function chip( int $location_id = 0, bool $show_today = false, string $set = '' ): ?array {
		$location_id = self::resolve( $location_id );

		if ( $location_id <= 0 ) {
			return null;
		}

		$state = self::state( $location_id, null, $set );

		if ( ! $state['has_hours'] ) {
			return null;
		}

		return array(
			'label' => $state['label'],
			'dot'   => $state['open'] ? 'var(--sweipe-color-success)' : 'var(--sweipe-color-danger)',
			'value' => $show_today ? $state['today'] : '',
			'state' => $state['open'] ? '' : 'disabled',
			'open'  => $state['open'] ? 'yes' : 'no',
		);
	}

	/**
	 * The week as Schedule-widget data (A-R4): seven columns, one entry each.
	 *
	 * A closed day is an entry in the `cancelled` state, so it renders struck rather than
	 * as a hole; today's column carries the tint.
	 *
	 * @param int $location_id Location id (0 = default).
	 * @return array{columns: array, entries: array, state: array|null}
	 */
	public static function schedule( int $location_id = 0, string $set = '' ): array {
		$location_id = self::resolve( $location_id );
		$columns     = array();
		$entries     = array();

		foreach ( self::week_rows( $location_id, $set ) as $i => $row ) {
			$columns[] = array(
				'label' => wp_date( 'D', strtotime( 'monday this week +' . $i . ' days' ) ),
				'sub'   => '',
				'today' => $row['today'] ? 'yes' : '',
			);

			$entries[] = array(
				'title'  => $row['text'],
				'column' => $i + 1,
				'row'    => 1,
				'span'   => 1,
				'state'  => empty( $row['periods'] ) ? 'cancelled' : 'open',
				'meta'   => $row['label'],
			);
		}

		return array(
			'columns' => $columns,
			'entries' => $entries,
			'state'   => $location_id > 0 ? self::state( $location_id, null, $set ) : null,
		);
	}

	/**
	 * Which services a location offers.
	 *
	 * @param int $location_id Location id (0 = default).
	 * @return array<int, string>
	 */
	public static function services( int $location_id = 0 ): array {
		$services = get_post_meta( self::resolve( $location_id ), Meta::LOC_SERVICES, true );

		return is_array( $services ) ? array_values( array_intersect( Meta::SERVICES, $services ) ) : array();
	}
}
