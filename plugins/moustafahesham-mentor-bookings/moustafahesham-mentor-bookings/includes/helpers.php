<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Whether the current user may manage bookings belonging to the given mentor post.
 *
 * @param int $mentor_post_id
 * @return bool
 */
function mhmb_current_user_can_manage_mentor( $mentor_post_id ) {
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}

	if ( ! is_user_logged_in() ) {
		return false;
	}

	$mentor_post = get_post( $mentor_post_id );
	if ( ! $mentor_post ) {
		return false;
	}

	return (int) get_current_user_id() === (int) $mentor_post->post_author;
}

/**
 * Whether the current user may confirm/cancel/complete the given booking.
 *
 * @param int $booking_id
 * @return bool
 */
function mhmb_current_user_can_manage_booking( $booking_id ) {
	$booking = MHMB_Booking::get_booking( $booking_id );
	if ( ! $booking ) {
		return false;
	}

	return mhmb_current_user_can_manage_mentor( $booking->get_mentor_id() );
}

/**
 * Get all non-cancelled booked time ranges for a mentor, as UTC timestamps.
 *
 * @param int          $mentor_id
 * @param DateTimeZone $tz
 * @return array<int, array{start:int,end:int}>
 */
function mhmb_get_booked_slots( $mentor_id, DateTimeZone $tz ) {
	$booked_sessions = get_posts( array(
		'post_type'      => 'mhmb_booking',
		'posts_per_page' => 500, // Bounded: a single mentor realistically never has this many active bookings at once.
		'fields'         => 'ids',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded per-mentor lookup; every booking must be checked to avoid double-booking, there is no custom table.
		'meta_query'     => array(
			array(
				'key'     => '_mhmb_mentor',
				'value'   => $mentor_id,
				'compare' => '=',
			),
		),
	) );

	$booked_slots = array();

	foreach ( $booked_sessions as $booking_id ) {
		$booking = MHMB_Booking::get_booking( $booking_id );
		if ( ! $booking || 'cancelled' === $booking->get_status() ) {
			continue;
		}

		$start_raw = $booking->get_start_time();
		$end_raw   = $booking->get_end_time();

		if ( ! $start_raw || ! $end_raw ) {
			continue;
		}

		try {
			$start_utc = ( new DateTime( $start_raw, $tz ) )->setTimezone( new DateTimeZone( 'UTC' ) );
			$end_utc   = ( new DateTime( $end_raw, $tz ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		} catch ( Exception $e ) {
			continue;
		}

		$booked_slots[] = array(
			'start' => $start_utc->getTimestamp(),
			'end'   => $end_utc->getTimestamp(),
		);
	}

	return $booked_slots;
}

/**
 * Resolve the mentor's saved timezone (falls back to Africa/Cairo).
 *
 * @return DateTimeZone
 */
function mhmb_get_settings_timezone() {
	$options  = get_option( 'mhmb_settings' );
	$timezone = ! empty( $options['mhmb_timezone'] ) ? $options['mhmb_timezone'] : 'Africa/Cairo';

	try {
		return new DateTimeZone( $timezone );
	} catch ( Exception $e ) {
		return new DateTimeZone( 'UTC' );
	}
}

/**
 * Build the list of currently available (unbooked) slots for a mentor, within their
 * configured advance-booking window. Single source of truth shared by the calendar
 * renderer and the booking AJAX handler, so a slot can never be booked unless it was
 * actually offered.
 *
 * @param int $mentor_id
 * @return array
 */
function mhmb_get_available_slots( $mentor_id ) {
	$mentor = MHMB_Mentor::get_mentor( $mentor_id );
	if ( ! $mentor ) {
		return array();
	}

	$min_advance_days = (int) $mentor->get_availability_start();
	$max_advance_days = (int) $mentor->get_availability_end();
	$individual_days  = $mentor->is_individual_days();
	$available_days   = $mentor->get_available_days();

	if ( empty( $min_advance_days ) || empty( $max_advance_days ) || $min_advance_days > $max_advance_days ) {
		return array();
	}

	$tz           = mhmb_get_settings_timezone();
	$booked_slots = mhmb_get_booked_slots( $mentor_id, $tz );

	$slots = array();
	$today = new DateTime( 'now', $tz );

	$start_date = clone $today;
	$start_date->modify( "+{$min_advance_days} days" );

	$end_date = clone $today;
	$end_date->modify( "+{$max_advance_days} days" );

	$current_day = clone $start_date;
	while ( $current_day <= $end_date ) {
		$day_of_week = (int) $current_day->format( 'w' );
		$day_name    = strtolower( $current_day->format( 'l' ) );

		if ( in_array( $day_of_week, $available_days, true ) ) {
			$hours = $individual_days ? $mentor->get_day_hours( $day_of_week ) : $mentor->get_hours();

			foreach ( $hours as $time_slot ) {
				if ( empty( $time_slot['start_time'] ) ) {
					continue;
				}

				$start_time = DateTime::createFromFormat( 'g:i a', $time_slot['start_time'], $tz );
				if ( ! $start_time ) {
					continue;
				}

				$start_time->setDate(
					(int) $current_day->format( 'Y' ),
					(int) $current_day->format( 'm' ),
					(int) $current_day->format( 'd' )
				);

				$duration = isset( $time_slot['session_duration'] ) ? (int) $time_slot['session_duration'] : 0;
				$end_time = clone $start_time;
				$end_time->modify( "+{$duration} minutes" );

				$slot_start_utc_ts = ( clone $start_time )->setTimezone( new DateTimeZone( 'UTC' ) )->getTimestamp();
				$slot_end_utc_ts   = ( clone $end_time )->setTimezone( new DateTimeZone( 'UTC' ) )->getTimestamp();

				$is_conflict = false;
				foreach ( $booked_slots as $booked ) {
					if ( $slot_start_utc_ts === $booked['start'] && $slot_end_utc_ts === $booked['end'] ) {
						$is_conflict = true;
						break;
					}
				}

				if ( $is_conflict ) {
					continue;
				}

				$slots[] = array(
					'id'            => 'slot_' . $start_time->format( 'YmdHis' ),
					'title'         => __( 'Available', 'moustafahesham-mentor-bookings' ),
					'start'         => $start_time->format( 'c' ),
					'end'           => $end_time->format( 'c' ),
					'start_utc'     => $slot_start_utc_ts,
					'end_utc'       => $slot_end_utc_ts,
					'color'         => '#28a745',
					'textColor'     => '#ffffff',
					'extendedProps' => array(
						'mentor_id'    => $mentor_id,
						'mentor_name'  => get_the_title( $mentor_id ),
						'day'          => $day_name,
						'session_rate' => isset( $time_slot['session_rate'] ) ? (int) $time_slot['session_rate'] : 0,
						'booked'       => false,
					),
				);
			}
		}

		$current_day->modify( '+1 day' );
	}

	return $slots;
}

/**
 * Whether the given start/end datetime pair matches one of the mentor's currently
 * available (unbooked) slots. Used server-side to reject bookings for times that were
 * never actually offered, or that raced another booking.
 *
 * @param int    $mentor_id
 * @param string $start_time Any DateTime-parseable string (the client sends ISO 8601 UTC).
 * @param string $end_time   Any DateTime-parseable string (the client sends ISO 8601 UTC).
 * @return bool
 */
function mhmb_is_slot_available( $mentor_id, $start_time, $end_time ) {
	try {
		$utc       = new DateTimeZone( 'UTC' );
		$req_start = ( new DateTime( $start_time ) )->setTimezone( $utc )->getTimestamp();
		$req_end   = ( new DateTime( $end_time ) )->setTimezone( $utc )->getTimestamp();
	} catch ( Exception $e ) {
		return false;
	}

	foreach ( mhmb_get_available_slots( $mentor_id ) as $slot ) {
		if ( $slot['start_utc'] === $req_start && $slot['end_utc'] === $req_end ) {
			return true;
		}
	}

	return false;
}
