<?php
/**
 * Event iCal generation and download handling.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates .ics files for published events.
 */
class RaulRochaCalendar_Ical_Generator {
	/**
	 * Registers the public iCal query var.
	 *
	 * @param string[] $vars Public query vars.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'raul_rocha_calendar_ical';

		return array_values( array_unique( $vars ) );
	}

	/**
	 * Handles public iCal download requests.
	 */
	public function handle_ical_download(): void {
		$event_id = absint( get_query_var( 'raul_rocha_calendar_ical' ) );

		if ( 0 === $event_id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only download endpoint.
			$event_id = isset( $_GET['raul_rocha_calendar_ical'] ) ? absint( wp_unslash( $_GET['raul_rocha_calendar_ical'] ) ) : 0;
		}

		if ( 0 === $event_id ) {
			return;
		}

		$content = $this->build_ical_content( $event_id );

		if ( '' === $content ) {
			status_header( 404 );
			wp_die(
				esc_html__( 'Event calendar file not found.', 'raul-rocha-calendar' ),
				esc_html__( 'Event not found', 'raul-rocha-calendar' ),
				array( 'response' => 404 )
			);
		}

		$filename = $this->build_filename( $event_id );

		$this->clean_output_buffers();
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Content is escaped and folded as iCalendar text.
		exit;
	}

	/**
	 * Builds the complete iCalendar content for a published event.
	 *
	 * @param WP_Post|int $event Event post or ID.
	 */
	public function build_ical_content( $event ): string {
		$post = get_post( $event );

		if ( ! $post instanceof WP_Post || RaulRochaCalendar_Events_CPT::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return '';
		}

		$view_model = new RaulRochaCalendar_Events_View_Model();
		$event_data = $view_model->normalize( $post );
		$title      = sanitize_text_field( (string) ( $event_data['title'] ?? '' ) );
		$url        = esc_url_raw( (string) ( $event_data['permalink'] ?? '' ) );
		$dates      = $this->build_date_properties( $event_data );

		if ( '' === $title || '' === $url || empty( $dates ) ) {
			return '';
		}

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Raul Rocha Calendar//Raul Rocha Calendar//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			$this->format_property( 'UID', $this->build_uid( $post->ID ) ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			$dates['dtstart'],
			$dates['dtend'],
			$this->format_property( 'SUMMARY', $title ),
			$this->format_property( 'DESCRIPTION', $this->build_description( $event_data, $title ) ),
			$this->format_property( 'LOCATION', $this->build_location( $event_data ) ),
			$this->format_property( 'URL', $url ),
			'END:VEVENT',
			'END:VCALENDAR',
		);

		return implode( "\r\n", array_map( array( $this, 'fold_line' ), $lines ) ) . "\r\n";
	}

	/**
	 * Builds DTSTART and DTEND properties.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 * @return array{dtstart: string, dtend: string}|array{}
	 */
	private function build_date_properties( array $event_data ): array {
		$start_date = raul_rocha_calendar_sanitize_date( (string) ( $event_data['start_date'] ?? '' ) );
		$start_time = raul_rocha_calendar_sanitize_time( (string) ( $event_data['start_time'] ?? '' ) );
		$end_date   = raul_rocha_calendar_sanitize_date( (string) ( $event_data['end_date'] ?? '' ) );
		$end_time   = raul_rocha_calendar_sanitize_time( (string) ( $event_data['end_time'] ?? '' ) );
		$all_day    = ! empty( $event_data['all_day'] );

		if ( '' === $start_date ) {
			return array();
		}

		if ( $all_day || '' === $start_time ) {
			$exclusive_end_date = $this->add_days( '' !== $end_date ? $end_date : $start_date, 1 );

			return array(
				'dtstart' => 'DTSTART;VALUE=DATE:' . str_replace( '-', '', $start_date ),
				'dtend'   => 'DTEND;VALUE=DATE:' . str_replace( '-', '', $exclusive_end_date ),
			);
		}

		$start = $this->build_datetime( $start_date, $start_time );

		if ( ! $start instanceof DateTimeImmutable ) {
			return array();
		}

		$end = null;

		if ( '' !== $end_time ) {
			$end = $this->build_datetime( '' !== $end_date ? $end_date : $start_date, $end_time );
		}

		if ( ! $end instanceof DateTimeImmutable || $end <= $start ) {
			$end = $start->modify( '+1 hour' );
		}

		return array(
			'dtstart' => 'DTSTART:' . $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' ),
			'dtend'   => 'DTEND:' . $end->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' ),
		);
	}

	/**
	 * Builds a DateTimeImmutable in the site timezone.
	 */
	private function build_datetime( string $date, string $time ): ?DateTimeImmutable {
		$date_time = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );

		return $date_time instanceof DateTimeImmutable ? $date_time : null;
	}

	/**
	 * Adds days to a Y-m-d date.
	 */
	private function add_days( string $date, int $days ): string {
		$date_time = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );

		if ( ! $date_time instanceof DateTimeImmutable ) {
			return $date;
		}

		return $date_time->modify( sprintf( '+%d days', $days ) )->format( 'Y-m-d' );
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
	 * Builds the iCal LOCATION value.
	 *
	 * @param array<string, mixed> $event_data Normalized event data.
	 */
	private function build_location( array $event_data ): string {
		$venue_name      = sanitize_text_field( (string) ( $event_data['venue_name'] ?? '' ) );
		$venue_address   = sanitize_text_field( (string) ( $event_data['venue_address'] ?? '' ) );
		$online_platform = sanitize_text_field( (string) ( $event_data['online_platform'] ?? '' ) );
		$online_url      = esc_url_raw( (string) ( $event_data['online_url'] ?? '' ) );
		$type            = raul_rocha_calendar_sanitize_select( (string) ( $event_data['type'] ?? 'physical' ), raul_rocha_calendar_get_event_types(), 'physical' );
		$parts           = array();

		if ( '' !== $venue_name ) {
			$parts[] = $venue_name;
		}

		if ( '' !== $venue_address ) {
			$parts[] = $venue_address;
		}

		if ( 'physical' !== $type ) {
			if ( '' !== $online_platform ) {
				$parts[] = $online_platform;
			}

			if ( '' !== $online_url ) {
				$parts[] = $online_url;
			}
		}

		if ( empty( $parts ) && '' !== $online_url ) {
			$parts[] = $online_url;
		}

		return implode( "\n", $parts );
	}

	/**
	 * Builds a stable UID for the event.
	 */
	private function build_uid( int $event_id ): string {
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = preg_replace( '/[^A-Za-z0-9.-]/', '', $host );
		$host = is_string( $host ) && '' !== $host ? $host : 'raul_rocha_calendar.local';

		return 'raul_rocha_calendar-event-' . absint( $event_id ) . '@' . $host;
	}

	/**
	 * Builds a safe download filename.
	 */
	private function build_filename( int $event_id ): string {
		$title = sanitize_title( get_the_title( $event_id ) );

		if ( '' === $title ) {
			$title = 'raul_rocha_calendar-event-' . absint( $event_id );
		}

		return $title . '.ics';
	}

	/**
	 * Formats an escaped iCalendar property line.
	 */
	private function format_property( string $name, string $value ): string {
		return $name . ':' . $this->escape_text( $value );
	}

	/**
	 * Escapes text according to iCalendar text value rules.
	 */
	private function escape_text( string $value ): string {
		$value = wp_strip_all_tags( $value );
		$value = str_replace( '\\', '\\\\', $value );
		$value = str_replace( array( "\r\n", "\r", "\n" ), '\\n', $value );
		$value = str_replace( array( ';', ',' ), array( '\;', '\,' ), $value );

		return $value;
	}

	/**
	 * Folds long iCalendar lines without splitting UTF-8 characters.
	 */
	private function fold_line( string $line ): string {
		if ( strlen( $line ) <= 73 ) {
			return $line;
		}

		preg_match_all( '/./us', $line, $matches );
		$characters = $matches[0] ?? array();
		$lines      = array();
		$current    = '';

		foreach ( $characters as $character ) {
			if ( strlen( $current . $character ) > 73 ) {
				$lines[] = $current;
				$current = ' ' . $character;
				continue;
			}

			$current .= $character;
		}

		if ( '' !== $current ) {
			$lines[] = $current;
		}

		return implode( "\r\n", $lines );
	}

	/**
	 * Clears buffers before sending the calendar download.
	 */
	private function clean_output_buffers(): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
	}
}
