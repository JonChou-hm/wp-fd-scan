<?php
/**
 * Single event public template loader.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the RaulRochaCalendar single event template.
 */
class RaulRochaCalendar_Single_Event {
	/**
	 * Replaces the active theme template for single RaulRochaCalendar events.
	 */
	public function load_single_event_template( string $template ): string {
		if ( ! is_singular( RaulRochaCalendar_Events_CPT::POST_TYPE ) ) {
			return $template;
		}

		$event = get_queried_object();

		if ( ! $event instanceof WP_Post || RaulRochaCalendar_Events_CPT::POST_TYPE !== $event->post_type ) {
			return $template;
		}

		$single_template = locate_template( 'raul-rocha-calendar/single-event.php' );

		if ( '' === $single_template ) {
			$single_template = RAUL_ROCHA_CALENDAR_PATH . 'templates/single-event/default.php';
		}

		/**
		 * Filters the template used for a single RaulRochaCalendar event.
		 *
		 * @since 1.0.0
		 *
		 * @param string  $single_template Template path.
		 * @param WP_Post $event           Event post.
		 */
		$single_template = (string) apply_filters( 'raul_rocha_calendar_single_event_template', $single_template, $event );

		if ( is_readable( $single_template ) ) {
			return $single_template;
		}

		return $template;
	}
}
