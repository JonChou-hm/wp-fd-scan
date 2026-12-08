<?php
/**
 * Shared weekly hours and holidays for every staff member.
 *
 * Stored as options because the schedule is common to the business and each payload is a small validated list.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Shifts {
	/**
	 * Resolve booking windows in business time. Days are calendar days; time components are elapsed minutes.
	 *
	 * @param array                  $accurateorbitab_service  Service with its own window modes.
	 * @param array                  $accurateorbitab_settings General settings with the shared windows.
	 * @param DateTimeImmutable|null $accurateorbitab_now      Current time; defaults to now in the site timezone.
	 * @return array Earliest ('min') and latest ('max') bookable times.
	 */
	public static function accurateorbitab_booking_window( array $accurateorbitab_service, array $accurateorbitab_settings, ?DateTimeImmutable $accurateorbitab_now = null ): array {
		$accurateorbitab_now    = $accurateorbitab_now ?? new DateTimeImmutable( 'now', wp_timezone() );
		$accurateorbitab_bounds = array(
			'min' => $accurateorbitab_now,
			'max' => $accurateorbitab_now->modify( '+1 year' ),
		);
		foreach ( array( 'min', 'max' ) as $accurateorbitab_limit ) {
			$accurateorbitab_prefix  = 'accurateorbitab_' . $accurateorbitab_limit . '_booking_';
			$accurateorbitab_mode    = $accurateorbitab_service[ $accurateorbitab_prefix . 'mode' ] ?? 'inherit';
			$accurateorbitab_source  = 'inherit' === $accurateorbitab_mode ? $accurateorbitab_settings : $accurateorbitab_service;
			$accurateorbitab_enabled = 'inherit' === $accurateorbitab_mode ? ! empty( $accurateorbitab_source[ $accurateorbitab_prefix . 'enabled' ] ) : 'enabled' === $accurateorbitab_mode;
			if ( ! $accurateorbitab_enabled ) {
				continue; }
			$accurateorbitab_days    = (int) ( $accurateorbitab_source[ $accurateorbitab_prefix . 'days' ] ?? 0 );
			$accurateorbitab_minutes = (int) ( $accurateorbitab_source[ $accurateorbitab_prefix . 'hours' ] ?? 0 ) * 60 + (int) ( $accurateorbitab_source[ $accurateorbitab_prefix . 'minutes' ] ?? 0 );
			// A one-day minimum means tomorrow at opening, rather than 24 hours from now.
			$accurateorbitab_base  = 'min' === $accurateorbitab_limit && $accurateorbitab_days > 0 ? $accurateorbitab_now->setTime( 0, 0 ) : $accurateorbitab_now;
			$accurateorbitab_bound = $accurateorbitab_base->modify( '+' . $accurateorbitab_days . ' days' );
			$accurateorbitab_bound = $accurateorbitab_bound->setTimestamp( $accurateorbitab_bound->getTimestamp() + $accurateorbitab_minutes * MINUTE_IN_SECONDS );
			if ( 'min' === $accurateorbitab_limit || $accurateorbitab_bound < $accurateorbitab_bounds['max'] ) {
				$accurateorbitab_bounds[ $accurateorbitab_limit ] = $accurateorbitab_bound; }
		}
		return $accurateorbitab_bounds;
	}

	/**
	 * Cutoffs are elapsed time before the original appointment.
	 *
	 * @param array  $accurateorbitab_settings General settings.
	 * @param string $accurateorbitab_action   'cancel' or 'reschedule'.
	 * @return int Cutoff in seconds.
	 */
	public static function accurateorbitab_policy_cutoff( array $accurateorbitab_settings, string $accurateorbitab_action ): int {
		$accurateorbitab_prefix = 'accurateorbitab_' . ( 'cancel' === $accurateorbitab_action ? 'cancel' : 'reschedule' );
		return (int) ( $accurateorbitab_settings[ $accurateorbitab_prefix . '_cutoff' ] ?? 0 ) * ( 'days' === ( $accurateorbitab_settings[ $accurateorbitab_prefix . '_unit' ] ?? 'hours' ) ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
	}

	/**
	 * Monday-to-Friday 08:00–18:00, with Saturday and Sunday off.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_default(): array {
		$accurateorbitab_days = array();
		for ( $accurateorbitab_day = 1; $accurateorbitab_day <= 7; $accurateorbitab_day++ ) {
			$accurateorbitab_days[] = array(
				'accurateorbitab_day'     => $accurateorbitab_day,
				'accurateorbitab_start'   => '08:00',
				'accurateorbitab_end'     => '18:00',
				'accurateorbitab_working' => $accurateorbitab_day <= 5,
				'accurateorbitab_breaks'  => array(),
			);
		}
		return $accurateorbitab_days;
	}

	/**
	 * Read the saved week, or the default week when nothing valid is stored.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_read(): array {
		$accurateorbitab_stored = get_option( 'ACCURATEORBITAB_staff_shifts', false );
		if ( ! is_array( $accurateorbitab_stored ) ) {
			return self::accurateorbitab_default();
		}
		$accurateorbitab_clean = self::accurateorbitab_clean( $accurateorbitab_stored );
		return is_wp_error( $accurateorbitab_clean ) ? self::accurateorbitab_default() : $accurateorbitab_clean;
	}

	/**
	 * Validate and store the weekly schedule.
	 *
	 * @param array $accurateorbitab_days  days value.
	 * @return array|WP_Error Operation result.
	 */
	public static function accurateorbitab_save( array $accurateorbitab_days ) {
		$accurateorbitab_clean = self::accurateorbitab_clean( $accurateorbitab_days );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		update_option( 'ACCURATEORBITAB_staff_shifts', $accurateorbitab_clean, false );
		return $accurateorbitab_clean;
	}

	/**
	 * Shift that applies to a WordPress-local calendar day.
	 *
	 * @param DateTimeImmutable $accurateorbitab_day        day value.
	 * @param int               $accurateorbitab_service_id Service being booked, or 0 when no single service applies.
	 * @param int               $accurateorbitab_staff_id   Staff member who would serve it, or 0 for none or any.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_for_local_day( DateTimeImmutable $accurateorbitab_day, int $accurateorbitab_service_id = 0, int $accurateorbitab_staff_id = 0 ): array {
		$accurateorbitab_date = $accurateorbitab_day->format( 'Y-m-d' );
		foreach ( array_reverse( self::accurateorbitab_special_read() ) as $accurateorbitab_special ) {
			if ( $accurateorbitab_date >= $accurateorbitab_special['accurateorbitab_start_date'] && $accurateorbitab_date <= $accurateorbitab_special['accurateorbitab_end_date'] ) {
				return array(
					'accurateorbitab_day'     => (int) $accurateorbitab_day->format( 'N' ),
					'accurateorbitab_start'   => $accurateorbitab_special['accurateorbitab_start'],
					'accurateorbitab_end'     => $accurateorbitab_special['accurateorbitab_end'],
					'accurateorbitab_working' => ! $accurateorbitab_special['accurateorbitab_off'],
					'accurateorbitab_breaks'  => $accurateorbitab_special['accurateorbitab_off'] ? array() : $accurateorbitab_special['accurateorbitab_breaks'],
				);
			}
		}
		/**
		 * Filters the hours of one local day that is not a holiday, before the weekly hours are used.
		 *
		 * Holidays always close the day first. Return null to keep the weekly hours, or a day in the
		 * same shape as a weekly day: accurateorbitab_day, accurateorbitab_start and accurateorbitab_end
		 * ("HH:MM"), accurateorbitab_working (bool; false closes the day) and accurateorbitab_breaks.
		 * Anything else is ignored.
		 *
		 * @param array|null        $accurateorbitab_shift      Null, or the hours to use.
		 * @param DateTimeImmutable $accurateorbitab_day        The local day.
		 * @param int               $accurateorbitab_service_id Service being booked, or 0.
		 * @param int               $accurateorbitab_staff_id   Staff member who would serve it, or 0.
		 */
		$accurateorbitab_override = apply_filters( 'accurateorbitab_local_day_shift', null, $accurateorbitab_day, $accurateorbitab_service_id, $accurateorbitab_staff_id );
		if ( self::accurateorbitab_shift_shape( $accurateorbitab_override ) ) {
			return $accurateorbitab_override;
		}
		$accurateorbitab_index = (int) $accurateorbitab_day->format( 'N' );
		foreach ( self::accurateorbitab_read() as $accurateorbitab_shift ) {
			if ( (int) $accurateorbitab_shift['accurateorbitab_day'] === $accurateorbitab_index ) {
				return $accurateorbitab_shift;
			}
		}
		return self::accurateorbitab_default()[ $accurateorbitab_index - 1 ];
	}

	/**
	 * Whether a value is a usable day shift (used for filtered results).
	 *
	 * @param mixed $accurateorbitab_shift Value to check.
	 * @return bool
	 */
	private static function accurateorbitab_shift_shape( $accurateorbitab_shift ): bool {
		if ( ! is_array( $accurateorbitab_shift ) || ! isset( $accurateorbitab_shift['accurateorbitab_start'], $accurateorbitab_shift['accurateorbitab_end'], $accurateorbitab_shift['accurateorbitab_breaks'] ) ) {
			return false;
		}
		if ( ! is_bool( $accurateorbitab_shift['accurateorbitab_working'] ?? null ) || ! is_array( $accurateorbitab_shift['accurateorbitab_breaks'] ) ) {
			return false;
		}
		if ( '' === self::accurateorbitab_clock( $accurateorbitab_shift['accurateorbitab_start'] ) || '' === self::accurateorbitab_clock( $accurateorbitab_shift['accurateorbitab_end'] ) ) {
			return false;
		}
		foreach ( $accurateorbitab_shift['accurateorbitab_breaks'] as $accurateorbitab_break ) {
			if ( ! is_array( $accurateorbitab_break ) || '' === self::accurateorbitab_clock( $accurateorbitab_break['accurateorbitab_start'] ?? '' ) || '' === self::accurateorbitab_clock( $accurateorbitab_break['accurateorbitab_end'] ?? '' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Place a stored clock time on a local day.
	 *
	 * @param DateTimeImmutable $accurateorbitab_day   day value.
	 * @param string            $accurateorbitab_time  time value.
	 * @return DateTimeImmutable Operation result.
	 */
	public static function accurateorbitab_at( DateTimeImmutable $accurateorbitab_day, string $accurateorbitab_time ): DateTimeImmutable {
		$accurateorbitab_minutes = self::accurateorbitab_minutes( $accurateorbitab_time );
		return $accurateorbitab_day->setTime( intdiv( $accurateorbitab_minutes, 60 ), $accurateorbitab_minutes % 60 );
	}

	/**
	 * Open, close, and breaks for one local day. A close at or before the open is the next day, at most 24 hours later.
	 *
	 * @param DateTimeImmutable $accurateorbitab_day    day value.
	 * @param array             $accurateorbitab_shift  shift value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_window( DateTimeImmutable $accurateorbitab_day, array $accurateorbitab_shift ): array {
		$accurateorbitab_open_minutes  = self::accurateorbitab_minutes( $accurateorbitab_shift['accurateorbitab_start'] );
		$accurateorbitab_end_minutes   = self::accurateorbitab_minutes( $accurateorbitab_shift['accurateorbitab_end'] );
		$accurateorbitab_close_minutes = self::accurateorbitab_close_minutes( $accurateorbitab_open_minutes, $accurateorbitab_end_minutes );
		$accurateorbitab_open          = self::accurateorbitab_at( $accurateorbitab_day, $accurateorbitab_shift['accurateorbitab_start'] );
		$accurateorbitab_close         = self::accurateorbitab_at( $accurateorbitab_day, $accurateorbitab_shift['accurateorbitab_end'] );
		if ( $accurateorbitab_close_minutes >= 1440 ) {
			$accurateorbitab_close = $accurateorbitab_close->modify( '+1 day' );
		}
		$accurateorbitab_breaks = array();
		foreach ( $accurateorbitab_shift['accurateorbitab_breaks'] as $accurateorbitab_break ) {
			$accurateorbitab_breaks[] = array(
				'accurateorbitab_start' => self::accurateorbitab_place( $accurateorbitab_day, $accurateorbitab_break['accurateorbitab_start'], $accurateorbitab_open_minutes, $accurateorbitab_close_minutes, false ),
				'accurateorbitab_end'   => self::accurateorbitab_place( $accurateorbitab_day, $accurateorbitab_break['accurateorbitab_end'], $accurateorbitab_open_minutes, $accurateorbitab_close_minutes, true ),
			);
		}
		return array(
			'accurateorbitab_open'   => $accurateorbitab_open,
			'accurateorbitab_close'  => $accurateorbitab_close,
			'accurateorbitab_breaks' => $accurateorbitab_breaks,
		);
	}

	/**
	 * Require an appointment to sit inside working hours and outside breaks.
	 *
	 * @param DateTimeImmutable $accurateorbitab_start      start value.
	 * @param DateTimeImmutable $accurateorbitab_end        end value.
	 * @param int               $accurateorbitab_service_id Service being booked, or 0.
	 * @param int               $accurateorbitab_staff_id   Staff member who would serve it, or 0.
	 * @return true|WP_Error Operation result.
	 */
	public static function accurateorbitab_allows( DateTimeImmutable $accurateorbitab_start, DateTimeImmutable $accurateorbitab_end, int $accurateorbitab_service_id = 0, int $accurateorbitab_staff_id = 0 ) {
		if ( $accurateorbitab_end <= $accurateorbitab_start ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That time is outside working hours.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_own = self::accurateorbitab_for_local_day( $accurateorbitab_start, $accurateorbitab_service_id, $accurateorbitab_staff_id );
		$accurateorbitab_fit = self::accurateorbitab_fits( $accurateorbitab_own, $accurateorbitab_start, $accurateorbitab_start, $accurateorbitab_end );
		if ( true === $accurateorbitab_fit ) {
			return true;
		}
		if ( 'break' === $accurateorbitab_fit ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That time falls during a break.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_previous = $accurateorbitab_start->modify( '-1 day' );
		$accurateorbitab_fit      = self::accurateorbitab_fits( self::accurateorbitab_for_local_day( $accurateorbitab_previous, $accurateorbitab_service_id, $accurateorbitab_staff_id ), $accurateorbitab_previous, $accurateorbitab_start, $accurateorbitab_end );
		if ( true === $accurateorbitab_fit ) {
			return true;
		}
		if ( 'break' === $accurateorbitab_fit ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That time falls during a break.', 'accurateorbit-appointment-booking' ) );
		}
		if ( ! $accurateorbitab_own['accurateorbitab_working'] ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That day is off.', 'accurateorbit-appointment-booking' ) );
		}
		return accurateorbitab_Validation::accurateorbitab_error( __( 'That time is outside working hours.', 'accurateorbit-appointment-booking' ) );
	}

	/**
	 * True when the range sits inside the shift, "break" when it crosses a break, or null when it is outside.
	 *
	 * @param array             $accurateorbitab_shift  shift value.
	 * @param DateTimeImmutable $accurateorbitab_day    day value.
	 * @param DateTimeImmutable $accurateorbitab_start  start value.
	 * @param DateTimeImmutable $accurateorbitab_end    end value.
	 * @return true|string|null Operation result.
	 */
	private static function accurateorbitab_fits( array $accurateorbitab_shift, DateTimeImmutable $accurateorbitab_day, DateTimeImmutable $accurateorbitab_start, DateTimeImmutable $accurateorbitab_end ) {
		if ( ! $accurateorbitab_shift['accurateorbitab_working'] ) {
			return null;
		}
		$accurateorbitab_window = self::accurateorbitab_window( $accurateorbitab_day, $accurateorbitab_shift );
		if ( $accurateorbitab_start < $accurateorbitab_window['accurateorbitab_open'] || $accurateorbitab_end > $accurateorbitab_window['accurateorbitab_close'] ) {
			return null;
		}
		foreach ( $accurateorbitab_window['accurateorbitab_breaks'] as $accurateorbitab_break ) {
			if ( $accurateorbitab_start < $accurateorbitab_break['accurateorbitab_end'] && $accurateorbitab_end > $accurateorbitab_break['accurateorbitab_start'] ) {
				return 'break';
			}
		}
		return true;
	}

	/**
	 * Whether an item has exactly these fields, in any order (JSON object key order carries no meaning).
	 *
	 * @param array    $accurateorbitab_item   Decoded JSON object.
	 * @param string[] $accurateorbitab_fields Required field names.
	 * @return bool
	 */
	private static function accurateorbitab_has_fields( array $accurateorbitab_item, array $accurateorbitab_fields ): bool {
		$accurateorbitab_keys = array_map( 'strval', array_keys( $accurateorbitab_item ) );
		sort( $accurateorbitab_keys );
		sort( $accurateorbitab_fields );
		return $accurateorbitab_keys === $accurateorbitab_fields;
	}

	/**
	 * Accept exactly seven days with clock times on a 30-minute grid.
	 *
	 * @param array $accurateorbitab_days  days value.
	 * @return array|WP_Error Operation result.
	 */
	public static function accurateorbitab_clean( array $accurateorbitab_days ) {
		if ( array_keys( $accurateorbitab_days ) !== range( 0, 6 ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send all seven days of the week.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_seen  = array();
		$accurateorbitab_clean = array();
		foreach ( $accurateorbitab_days as $accurateorbitab_day ) {
			if ( ! is_array( $accurateorbitab_day ) || ! self::accurateorbitab_has_fields( $accurateorbitab_day, array( 'accurateorbitab_day', 'accurateorbitab_start', 'accurateorbitab_end', 'accurateorbitab_working', 'accurateorbitab_breaks' ) ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the hours for each day.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_index = (int) $accurateorbitab_day['accurateorbitab_day'];
			if ( $accurateorbitab_index < 1 || $accurateorbitab_index > 7 || isset( $accurateorbitab_seen[ $accurateorbitab_index ] ) || ! is_bool( $accurateorbitab_day['accurateorbitab_working'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the hours for each day.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_start = self::accurateorbitab_clock( $accurateorbitab_day['accurateorbitab_start'] );
			$accurateorbitab_end   = self::accurateorbitab_clock( $accurateorbitab_day['accurateorbitab_end'] );
			if ( '' === $accurateorbitab_start || '' === $accurateorbitab_end ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'A shift must end after it starts.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_breaks = self::accurateorbitab_breaks( $accurateorbitab_day['accurateorbitab_breaks'], self::accurateorbitab_minutes( $accurateorbitab_start ), self::accurateorbitab_close_minutes( self::accurateorbitab_minutes( $accurateorbitab_start ), self::accurateorbitab_minutes( $accurateorbitab_end ) ) );
			if ( is_wp_error( $accurateorbitab_breaks ) ) {
				return $accurateorbitab_breaks;
			}
			$accurateorbitab_seen[ $accurateorbitab_index ] = true;
			$accurateorbitab_clean[]                        = array(
				'accurateorbitab_day'     => $accurateorbitab_index,
				'accurateorbitab_start'   => $accurateorbitab_start,
				'accurateorbitab_end'     => $accurateorbitab_end,
				'accurateorbitab_working' => $accurateorbitab_day['accurateorbitab_working'],
				'accurateorbitab_breaks'  => $accurateorbitab_breaks,
			);
		}
		usort(
			$accurateorbitab_clean,
			static function ( $accurateorbitab_left, $accurateorbitab_right ) {
				return $accurateorbitab_left['accurateorbitab_day'] <=> $accurateorbitab_right['accurateorbitab_day'];
			}
		);
		$accurateorbitab_overlap = self::accurateorbitab_next_day_overlap( $accurateorbitab_clean );
		if ( is_wp_error( $accurateorbitab_overlap ) ) {
			return $accurateorbitab_overlap;
		}
		return $accurateorbitab_clean;
	}

	/**
	 * Keep breaks inside the shift, without overlaps, and at most eight per day.
	 *
	 * @param mixed $accurateorbitab_breaks  breaks value.
	 * @param int   $accurateorbitab_open    open value.
	 * @param int   $accurateorbitab_close   close value.
	 * @return array|WP_Error Operation result.
	 */
	private static function accurateorbitab_breaks( $accurateorbitab_breaks, int $accurateorbitab_open, int $accurateorbitab_close ) {
		if ( ! is_array( $accurateorbitab_breaks ) || ( array() !== $accurateorbitab_breaks && array_keys( $accurateorbitab_breaks ) !== range( 0, count( $accurateorbitab_breaks ) - 1 ) ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the breaks for this day.', 'accurateorbit-appointment-booking' ) );
		}
		if ( count( $accurateorbitab_breaks ) > 8 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'A day can have at most 8 breaks.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_clean = array();
		foreach ( $accurateorbitab_breaks as $accurateorbitab_break ) {
			if ( ! is_array( $accurateorbitab_break ) || ! self::accurateorbitab_has_fields( $accurateorbitab_break, array( 'accurateorbitab_start', 'accurateorbitab_end' ) ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the breaks for this day.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_start = self::accurateorbitab_clock( $accurateorbitab_break['accurateorbitab_start'] );
			$accurateorbitab_end   = self::accurateorbitab_clock( $accurateorbitab_break['accurateorbitab_end'] );
			$accurateorbitab_from  = '' === $accurateorbitab_start ? 0 : self::accurateorbitab_point( self::accurateorbitab_minutes( $accurateorbitab_start ), $accurateorbitab_open, $accurateorbitab_close, false );
			$accurateorbitab_to    = '' === $accurateorbitab_end ? 0 : self::accurateorbitab_point( self::accurateorbitab_minutes( $accurateorbitab_end ), $accurateorbitab_open, $accurateorbitab_close, true );
			if ( '' === $accurateorbitab_start || '' === $accurateorbitab_end || $accurateorbitab_to <= $accurateorbitab_from || $accurateorbitab_from < $accurateorbitab_open || $accurateorbitab_to > $accurateorbitab_close ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'A break must stay inside the shift.', 'accurateorbit-appointment-booking' ) );
			}
			foreach ( $accurateorbitab_clean as $accurateorbitab_existing ) {
				if ( $accurateorbitab_from < $accurateorbitab_existing['accurateorbitab_to'] && $accurateorbitab_to > $accurateorbitab_existing['accurateorbitab_from'] ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Breaks cannot overlap.', 'accurateorbit-appointment-booking' ) );
				}
			}
			$accurateorbitab_clean[] = array(
				'accurateorbitab_start' => $accurateorbitab_start,
				'accurateorbitab_end'   => $accurateorbitab_end,
				'accurateorbitab_from'  => $accurateorbitab_from,
				'accurateorbitab_to'    => $accurateorbitab_to,
			);
		}
		usort(
			$accurateorbitab_clean,
			static function ( $accurateorbitab_left, $accurateorbitab_right ) {
				return $accurateorbitab_left['accurateorbitab_from'] <=> $accurateorbitab_right['accurateorbitab_from'];
			}
		);
		return array_map(
			static function ( $accurateorbitab_break ) {
				return array(
					'accurateorbitab_start' => $accurateorbitab_break['accurateorbitab_start'],
					'accurateorbitab_end'   => $accurateorbitab_break['accurateorbitab_end'],
				);
			},
			$accurateorbitab_clean
		);
	}

	/**
	 * Minutes when the shift closes. A close at or before the open belongs to the next day.
	 *
	 * @param int $accurateorbitab_open   open value.
	 * @param int $accurateorbitab_close  close value.
	 * @return int Operation result.
	 */
	private static function accurateorbitab_close_minutes( int $accurateorbitab_open, int $accurateorbitab_close ): int {
		return $accurateorbitab_close <= $accurateorbitab_open ? $accurateorbitab_close + 1440 : $accurateorbitab_close;
	}

	/**
	 * Place one clock on the shift timeline, moving a next-day time forward by one day.
	 *
	 * @param int  $accurateorbitab_minutes  minutes value.
	 * @param int  $accurateorbitab_open     open value.
	 * @param int  $accurateorbitab_close    close value.
	 * @param bool $accurateorbitab_is_end   is end value.
	 * @return int Operation result.
	 */
	private static function accurateorbitab_point( int $accurateorbitab_minutes, int $accurateorbitab_open, int $accurateorbitab_close, bool $accurateorbitab_is_end ): int {
		if ( $accurateorbitab_minutes < $accurateorbitab_open || ( $accurateorbitab_is_end && $accurateorbitab_minutes === $accurateorbitab_open && $accurateorbitab_close > 1440 && ( $accurateorbitab_close % 1440 ) === $accurateorbitab_open ) ) {
			return $accurateorbitab_minutes + 1440;
		}
		return $accurateorbitab_minutes;
	}

	/**
	 * Place a stored clock on the shift day, or the following day when it falls after midnight.
	 *
	 * @param DateTimeImmutable $accurateorbitab_day      day value.
	 * @param string            $accurateorbitab_time     time value.
	 * @param int               $accurateorbitab_open     open value.
	 * @param int               $accurateorbitab_close    close value.
	 * @param bool              $accurateorbitab_is_end   is end value.
	 * @return DateTimeImmutable Operation result.
	 */
	private static function accurateorbitab_place( DateTimeImmutable $accurateorbitab_day, string $accurateorbitab_time, int $accurateorbitab_open, int $accurateorbitab_close, bool $accurateorbitab_is_end ): DateTimeImmutable {
		$accurateorbitab_instant = self::accurateorbitab_at( $accurateorbitab_day, $accurateorbitab_time );
		$accurateorbitab_point   = self::accurateorbitab_point( self::accurateorbitab_minutes( $accurateorbitab_time ), $accurateorbitab_open, $accurateorbitab_close, $accurateorbitab_is_end );
		return $accurateorbitab_point >= 1440 ? $accurateorbitab_instant->modify( '+1 day' ) : $accurateorbitab_instant;
	}

	/**
	 * Reject a next-day close that runs into the following working day.
	 *
	 * @param array $accurateorbitab_days  days value.
	 * @return true|WP_Error Operation result.
	 */
	private static function accurateorbitab_next_day_overlap( array $accurateorbitab_days ) {
		$accurateorbitab_by_day = array();
		foreach ( $accurateorbitab_days as $accurateorbitab_day ) {
			$accurateorbitab_by_day[ $accurateorbitab_day['accurateorbitab_day'] ] = $accurateorbitab_day;
		}
		foreach ( $accurateorbitab_by_day as $accurateorbitab_index => $accurateorbitab_day ) {
			if ( ! $accurateorbitab_day['accurateorbitab_working'] ) {
				continue;
			}
			$accurateorbitab_open  = self::accurateorbitab_minutes( $accurateorbitab_day['accurateorbitab_start'] );
			$accurateorbitab_close = self::accurateorbitab_close_minutes( $accurateorbitab_open, self::accurateorbitab_minutes( $accurateorbitab_day['accurateorbitab_end'] ) );
			$accurateorbitab_next  = 7 === $accurateorbitab_index ? 1 : $accurateorbitab_index + 1;
			if ( $accurateorbitab_close <= 1440 || ! $accurateorbitab_by_day[ $accurateorbitab_next ]['accurateorbitab_working'] ) {
				continue;
			}
			if ( ( $accurateorbitab_close - 1440 ) > self::accurateorbitab_minutes( $accurateorbitab_by_day[ $accurateorbitab_next ]['accurateorbitab_start'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'A shift cannot run into the next working day.', 'accurateorbit-appointment-booking' ) );
			}
		}
		return true;
	}

	/**
	 * Accept a 30-minute clock time.
	 *
	 * @param mixed $accurateorbitab_time  time value.
	 * @return string Operation result.
	 */
	private static function accurateorbitab_clock( $accurateorbitab_time ): string {
		$accurateorbitab_value = is_string( $accurateorbitab_time ) ? $accurateorbitab_time : '';
		return preg_match( '/^([01][0-9]|2[0-3]):(00|30)$/', $accurateorbitab_value ) ? $accurateorbitab_value : '';
	}

	/**
	 * Convert HH:MM into minutes after midnight.
	 *
	 * @param string $accurateorbitab_time  time value.
	 * @return int Operation result.
	 */
	private static function accurateorbitab_minutes( string $accurateorbitab_time ): int {
		$accurateorbitab_parts = explode( ':', $accurateorbitab_time );
		return ( (int) ( $accurateorbitab_parts[0] ?? 0 ) * 60 ) + (int) ( $accurateorbitab_parts[1] ?? 0 );
	}

	/**
	 * Read saved special and holiday ranges.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_special_read(): array {
		$accurateorbitab_stored = get_option( 'ACCURATEORBITAB_staff_special_days', false );
		if ( ! is_array( $accurateorbitab_stored ) ) {
			return array();
		}
		$accurateorbitab_clean = self::accurateorbitab_special_clean( $accurateorbitab_stored );
		return is_wp_error( $accurateorbitab_clean ) ? array() : $accurateorbitab_clean;
	}

	/**
	 * Replace the special and holiday ranges.
	 *
	 * @param array $accurateorbitab_days  days value.
	 * @return array|WP_Error Operation result.
	 */
	public static function accurateorbitab_special_save( array $accurateorbitab_days ) {
		$accurateorbitab_clean = self::accurateorbitab_special_clean( $accurateorbitab_days );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		update_option( 'ACCURATEORBITAB_staff_special_days', $accurateorbitab_clean, false );
		return $accurateorbitab_clean;
	}

	/**
	 * Accept dated ranges that do not overlap.
	 *
	 * @param array $accurateorbitab_days  days value.
	 * @return array|WP_Error Operation result.
	 */
	public static function accurateorbitab_special_clean( array $accurateorbitab_days ) {
		if ( array() === $accurateorbitab_days ) {
			return array();
		}
		if ( count( $accurateorbitab_days ) > 400 || array_keys( $accurateorbitab_days ) !== range( 0, count( $accurateorbitab_days ) - 1 ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the special days.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_seen  = array();
		$accurateorbitab_clean = array();
		foreach ( $accurateorbitab_days as $accurateorbitab_day ) {
			if ( ! is_array( $accurateorbitab_day ) || ! self::accurateorbitab_has_fields( $accurateorbitab_day, array( 'accurateorbitab_id', 'accurateorbitab_start_date', 'accurateorbitab_end_date', 'accurateorbitab_off', 'accurateorbitab_start', 'accurateorbitab_end', 'accurateorbitab_breaks' ) ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the special days.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_id    = is_string( $accurateorbitab_day['accurateorbitab_id'] ) ? $accurateorbitab_day['accurateorbitab_id'] : '';
			$accurateorbitab_start = self::accurateorbitab_date( $accurateorbitab_day['accurateorbitab_start_date'] );
			$accurateorbitab_end   = self::accurateorbitab_date( $accurateorbitab_day['accurateorbitab_end_date'] );
			if ( ! preg_match( '/^sd-[a-z0-9]{6,20}$/', $accurateorbitab_id ) || isset( $accurateorbitab_seen[ $accurateorbitab_id ] ) || '' === $accurateorbitab_start || '' === $accurateorbitab_end || ! is_bool( $accurateorbitab_day['accurateorbitab_off'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the special days.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_span = date_diff( date_create( $accurateorbitab_start ), date_create( $accurateorbitab_end ) );
			if ( $accurateorbitab_end < $accurateorbitab_start || false === $accurateorbitab_span || $accurateorbitab_span->days > 366 ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'The end date must be on or after the start date.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_open  = self::accurateorbitab_clock( $accurateorbitab_day['accurateorbitab_start'] );
			$accurateorbitab_close = self::accurateorbitab_clock( $accurateorbitab_day['accurateorbitab_end'] );
			if ( '' === $accurateorbitab_open || '' === $accurateorbitab_close ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'A shift must end after it starts.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_breaks = $accurateorbitab_day['accurateorbitab_off'] ? array() : self::accurateorbitab_breaks( $accurateorbitab_day['accurateorbitab_breaks'], self::accurateorbitab_minutes( $accurateorbitab_open ), self::accurateorbitab_close_minutes( self::accurateorbitab_minutes( $accurateorbitab_open ), self::accurateorbitab_minutes( $accurateorbitab_close ) ) );
			if ( is_wp_error( $accurateorbitab_breaks ) ) {
				return $accurateorbitab_breaks;
			}
			$accurateorbitab_seen[ $accurateorbitab_id ] = true;
			$accurateorbitab_clean[]                     = array(
				'accurateorbitab_id'         => $accurateorbitab_id,
				'accurateorbitab_start_date' => $accurateorbitab_start,
				'accurateorbitab_end_date'   => $accurateorbitab_end,
				'accurateorbitab_off'        => $accurateorbitab_day['accurateorbitab_off'],
				'accurateorbitab_start'      => $accurateorbitab_open,
				'accurateorbitab_end'        => $accurateorbitab_close,
				'accurateorbitab_breaks'     => $accurateorbitab_breaks,
			);
		}
		foreach ( $accurateorbitab_clean as $accurateorbitab_index => $accurateorbitab_left ) {
			foreach ( $accurateorbitab_clean as $accurateorbitab_other => $accurateorbitab_right ) {
				if ( $accurateorbitab_other <= $accurateorbitab_index ) {
					continue;
				}
				if ( $accurateorbitab_left['accurateorbitab_start_date'] <= $accurateorbitab_right['accurateorbitab_end_date'] && $accurateorbitab_left['accurateorbitab_end_date'] >= $accurateorbitab_right['accurateorbitab_start_date'] ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Special days cannot overlap.', 'accurateorbit-appointment-booking' ) );
				}
			}
		}
		return $accurateorbitab_clean;
	}

	/**
	 * Accept a real calendar date.
	 *
	 * @param mixed $accurateorbitab_value  value.
	 * @return string Operation result.
	 */
	private static function accurateorbitab_date( $accurateorbitab_value ): string {
		if ( ! is_string( $accurateorbitab_value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $accurateorbitab_value, $accurateorbitab_match ) ) {
			return '';
		}
		return checkdate( (int) $accurateorbitab_match[2], (int) $accurateorbitab_match[3], (int) $accurateorbitab_match[1] ) ? $accurateorbitab_value : '';
	}
}
