<?php
/**
 * Shared helper functions.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns allowed event types.
 *
 * @return array<string, string>
 */
function raul_rocha_calendar_get_event_types(): array {
	$types = array(
		'physical' => __( 'Physical', 'raul-rocha-calendar' ),
		'online'   => __( 'Online', 'raul-rocha-calendar' ),
		'hybrid'   => __( 'Hybrid', 'raul-rocha-calendar' ),
	);

	/**
	 * Filters the event types available to RaulRochaCalendar.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $types Event type labels keyed by slug.
	 */
	return (array) apply_filters( 'raul_rocha_calendar_event_types', $types );
}

/**
 * Returns allowed event statuses.
 *
 * @return array<string, string>
 */
function raul_rocha_calendar_get_event_statuses(): array {
	$statuses = array(
		'active'    => __( 'Active', 'raul-rocha-calendar' ),
		'cancelled' => __( 'Cancelled', 'raul-rocha-calendar' ),
		'postponed' => __( 'Postponed', 'raul-rocha-calendar' ),
		'sold_out'  => __( 'Sold out', 'raul-rocha-calendar' ),
		'finished'  => __( 'Finished', 'raul-rocha-calendar' ),
	);

	/**
	 * Filters the event statuses available to RaulRochaCalendar.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $statuses Event status labels keyed by slug.
	 */
	return (array) apply_filters( 'raul_rocha_calendar_event_statuses', $statuses );
}

/**
 * Returns allowed CTA targets.
 *
 * @return array<string, string>
 */
function raul_rocha_calendar_get_cta_targets(): array {
	return array(
		'_self'  => __( 'Same window', 'raul-rocha-calendar' ),
		'_blank' => __( 'New window', 'raul-rocha-calendar' ),
	);
}

/**
 * Returns allowed calendar layouts.
 *
 * @return array<string, string>
 */
function raul_rocha_calendar_get_calendar_layouts(): array {
	$layouts = array(
		'list' => __( 'List', 'raul-rocha-calendar' ),
		'grid' => __( 'Grid', 'raul-rocha-calendar' ),
	);

	/**
	 * Filters the calendar layouts available to RaulRochaCalendar.
	 *
	 * Add-ons may register additional layouts and provide a matching template
	 * through the raul_rocha_calendar_template_path filter.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $layouts Calendar layout labels keyed by slug.
	 */
	return (array) apply_filters( 'raul_rocha_calendar_layouts', $layouts );
}

/**
 * Returns allowed calendar ordering options.
 *
 * @return array<string, string>
 */
function raul_rocha_calendar_get_calendar_orders(): array {
	return array(
		'ASC'  => __( 'Ascending', 'raul-rocha-calendar' ),
		'DESC' => __( 'Descending', 'raul-rocha-calendar' ),
	);
}

/**
 * Returns allowed calendar card styles.
 *
 * @return array<string, string>
 */
function raul_rocha_calendar_get_calendar_card_styles(): array {
	$styles = array(
		'default'  => __( 'Default', 'raul-rocha-calendar' ),
		'compact'  => __( 'Compact', 'raul-rocha-calendar' ),
		'outlined' => __( 'Outlined', 'raul-rocha-calendar' ),
	);

	/**
	 * Filters the card styles available to RaulRochaCalendar.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $styles Card style labels keyed by slug.
	 */
	return (array) apply_filters( 'raul_rocha_calendar_card_styles', $styles );
}

/**
 * Sanitizes a select value against an allowed list.
 *
 * @param string $value Value to sanitize.
 * @param array  $allowed Allowed values.
 * @param string $fallback Fallback value.
 */
function raul_rocha_calendar_sanitize_select( string $value, array $allowed, string $fallback ): string {
	return array_key_exists( $value, $allowed ) ? $value : $fallback;
}

/**
 * Sanitizes a date in Y-m-d format.
 *
 * @param string $date Raw date.
 */
function raul_rocha_calendar_sanitize_date( string $date ): string {
	$date = sanitize_text_field( $date );

	if ( '' === $date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return '';
	}

	$parts = explode( '-', $date );

	return checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ? $date : '';
}

/**
 * Sanitizes a time in H:i format.
 *
 * @param string $time Raw time.
 */
function raul_rocha_calendar_sanitize_time( string $time ): string {
	$time = sanitize_text_field( $time );

	if ( '' === $time || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
		return '';
	}

	return $time;
}

/**
 * Formats an event date label.
 */
function raul_rocha_calendar_format_date_label( string $start_date, string $end_date = '' ): string {
	if ( '' === $start_date ) {
		return '';
	}

	$date_format = get_option( 'date_format' );
	$start_label = date_i18n( $date_format, strtotime( $start_date ) );

	if ( '' === $end_date || $end_date === $start_date ) {
		return $start_label;
	}

	return sprintf(
		/* translators: 1: start date, 2: end date. */
		_x( '%1$s to %2$s', 'event date range', 'raul-rocha-calendar' ),
		$start_label,
		date_i18n( $date_format, strtotime( $end_date ) )
	);
}

/**
 * Formats an event time label.
 */
function raul_rocha_calendar_format_time_label( string $start_time, string $end_time = '', bool $all_day = false ): string {
	if ( $all_day ) {
		return __( 'All day', 'raul-rocha-calendar' );
	}

	if ( '' === $start_time ) {
		return '';
	}

	if ( '' === $end_time || $end_time === $start_time ) {
		return $start_time;
	}

	return sprintf(
		/* translators: 1: start time, 2: end time. */
		_x( '%1$s to %2$s', 'event time range', 'raul-rocha-calendar' ),
		$start_time,
		$end_time
	);
}
