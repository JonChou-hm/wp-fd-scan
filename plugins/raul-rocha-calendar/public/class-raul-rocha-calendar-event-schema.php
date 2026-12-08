<?php
/**
 * Event Schema.org JSON-LD output.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates structured data for single event pages.
 */
class RaulRochaCalendar_Event_Schema {
	/**
	 * Prints the JSON-LD Event schema on published single event pages.
	 */
	public function render_event_schema(): void {
		if ( is_admin() || ! is_singular( RaulRochaCalendar_Events_CPT::POST_TYPE ) ) {
			return;
		}

		$event = get_queried_object();

		if ( ! $event instanceof WP_Post || RaulRochaCalendar_Events_CPT::POST_TYPE !== $event->post_type || 'publish' !== $event->post_status ) {
			return;
		}

		$schema = $this->build_event_schema( $event );

		if ( empty( $schema ) ) {
			return;
		}

		$json = wp_json_encode(
			$schema,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
		);

		if ( ! is_string( $json ) || '' === $json ) {
			return;
		}

		printf(
			"\n" . '<script type="application/ld+json" class="raul_rocha_calendar-schema">%s</script>' . "\n",
			$json // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON is encoded with HEX flags for a script context.
		);
	}

	/**
	 * Builds the Schema.org Event payload.
	 *
	 * @param WP_Post|int $event Event post or ID.
	 * @return array<string, mixed>
	 */
	public function build_event_schema( $event ): array {
		$view_model      = new RaulRochaCalendar_Events_View_Model();
		$event_data      = $view_model->normalize( $event );
		$event_name      = sanitize_text_field( (string) ( $event_data['title'] ?? '' ) );
		$event_url       = esc_url_raw( (string) ( $event_data['permalink'] ?? '' ) );
		$start_date      = $this->build_iso_date(
			(string) ( $event_data['start_date'] ?? '' ),
			(string) ( $event_data['start_time'] ?? '' )
		);
		$end_date        = $this->build_end_date( $event_data, $start_date );
		$description     = $this->build_description( $event_data, $event_name );
		$image_url       = esc_url_raw( (string) ( $event_data['image_url'] ?? '' ) );
		$attendance_mode = $this->map_attendance_mode( (string) ( $event_data['type'] ?? 'physical' ) );
		$event_status    = $this->map_event_status( (string) ( $event_data['status'] ?? 'active' ) );
		$location        = $this->build_location( $event_data, $event_name, $event_url );
		$organizer       = $this->build_organizer( $event_data );

		if ( '' === $event_name || '' === $event_url || '' === $start_date || '' === $end_date ) {
			return array();
		}

		return array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => $event_name,
			'description'         => $description,
			'startDate'           => $start_date,
			'endDate'             => $end_date,
			'eventStatus'         => $event_status,
			'eventAttendanceMode' => $attendance_mode,
			'location'            => $location,
			'organizer'           => $organizer,
			'image'               => array( $image_url ),
			'url'                 => $event_url,
		);
	}

	/**
	 * Builds an ISO date or datetime value for Schema.org.
	 */
	private function build_iso_date( string $date, string $time = '' ): string {
		$date = raul_rocha_calendar_sanitize_date( $date );
		$time = raul_rocha_calendar_sanitize_time( $time );

		if ( '' === $date ) {
			return '';
		}

		if ( '' === $time ) {
			return $date;
		}

		$date_time = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );

		if ( ! $date_time instanceof DateTimeImmutable ) {
			return $date . 'T' . $time;
		}

		return $date_time->format( DateTimeInterface::ATOM );
	}

	/**
	 * Builds the end date using the start date as a safe fallback.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 */
	private function build_end_date( array $event_data, string $start_date ): string {
		$end_date = (string) ( $event_data['end_date'] ?? '' );
		$end_time = (string) ( $event_data['end_time'] ?? '' );

		if ( '' === $end_date ) {
			$end_date = (string) ( $event_data['start_date'] ?? '' );
		}

		if ( '' === $end_time ) {
			$end_time = (string) ( $event_data['start_time'] ?? '' );
		}

		$schema_end_date = $this->build_iso_date( $end_date, $end_time );

		return '' !== $schema_end_date ? $schema_end_date : $start_date;
	}

	/**
	 * Builds the plain-text event description.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 */
	private function build_description( array $event_data, string $fallback ): string {
		$description = sanitize_textarea_field( wp_strip_all_tags( (string) ( $event_data['excerpt'] ?? '' ) ) );

		if ( '' === $description ) {
			$description = sanitize_textarea_field( wp_strip_all_tags( (string) ( $event_data['content'] ?? '' ) ) );
		}

		return '' !== $description ? $description : $fallback;
	}

	/**
	 * Maps RaulRochaCalendar statuses to Schema.org eventStatus values.
	 */
	private function map_event_status( string $status ): string {
		$status = raul_rocha_calendar_sanitize_select( $status, raul_rocha_calendar_get_event_statuses(), 'active' );

		if ( 'cancelled' === $status ) {
			return 'https://schema.org/EventCancelled';
		}

		if ( 'postponed' === $status ) {
			return 'https://schema.org/EventPostponed';
		}

		return 'https://schema.org/EventScheduled';
	}

	/**
	 * Maps RaulRochaCalendar event types to Schema.org attendance modes.
	 */
	private function map_attendance_mode( string $type ): string {
		$type = raul_rocha_calendar_sanitize_select( $type, raul_rocha_calendar_get_event_types(), 'physical' );

		if ( 'online' === $type ) {
			return 'https://schema.org/OnlineEventAttendanceMode';
		}

		if ( 'hybrid' === $type ) {
			return 'https://schema.org/MixedEventAttendanceMode';
		}

		return 'https://schema.org/OfflineEventAttendanceMode';
	}

	/**
	 * Builds the event location payload.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 * @return array<int|string, mixed>
	 */
	private function build_location( array $event_data, string $event_name, string $event_url ): array {
		$type      = raul_rocha_calendar_sanitize_select( (string) ( $event_data['type'] ?? 'physical' ), raul_rocha_calendar_get_event_types(), 'physical' );
		$locations = array();

		if ( 'online' !== $type ) {
			$locations[] = $this->build_place_location( $event_data, $event_name );
		}

		if ( 'physical' !== $type ) {
			$locations[] = $this->build_virtual_location( $event_data, $event_url );
		}

		if ( 1 === count( $locations ) ) {
			return $locations[0];
		}

		return $locations;
	}

	/**
	 * Builds a Schema.org Place location.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 * @return array<string, mixed>
	 */
	private function build_place_location( array $event_data, string $event_name ): array {
		$venue_name    = sanitize_text_field( (string) ( $event_data['venue_name'] ?? '' ) );
		$venue_address = sanitize_text_field( (string) ( $event_data['venue_address'] ?? '' ) );
		$venue_map_url = esc_url_raw( (string) ( $event_data['venue_map_url'] ?? '' ) );

		$place = array(
			'@type' => 'Place',
			'name'  => '' !== $venue_name ? $venue_name : $event_name,
		);

		if ( '' !== $venue_address ) {
			$place['address'] = $venue_address;
		}

		if ( '' !== $venue_map_url ) {
			$place['hasMap'] = $venue_map_url;
		}

		return $place;
	}

	/**
	 * Builds a Schema.org VirtualLocation.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 * @return array<string, string>
	 */
	private function build_virtual_location( array $event_data, string $event_url ): array {
		$cta_url = esc_url_raw( (string) ( $event_data['cta_url'] ?? '' ) );

		return array(
			'@type' => 'VirtualLocation',
			'url'   => '' !== $cta_url ? $cta_url : $event_url,
		);
	}

	/**
	 * Builds the event organizer payload.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 * @return array<string, string>
	 */
	private function build_organizer( array $event_data ): array {
		$organizer_name    = sanitize_text_field( (string) ( $event_data['organizer_name'] ?? '' ) );
		$organizer_contact = sanitize_text_field( (string) ( $event_data['organizer_contact'] ?? '' ) );
		$organizer         = array(
			'@type' => 'Organization',
			'name'  => '' !== $organizer_name ? $organizer_name : sanitize_text_field( get_bloginfo( 'name' ) ),
		);

		if ( '' === $organizer_contact ) {
			return $organizer;
		}

		if ( is_email( $organizer_contact ) ) {
			$organizer['email'] = sanitize_email( $organizer_contact );

			return $organizer;
		}

		if ( wp_http_validate_url( $organizer_contact ) ) {
			$organizer['url'] = esc_url_raw( $organizer_contact );

			return $organizer;
		}

		$organizer['telephone'] = $organizer_contact;

		return $organizer;
	}
}
