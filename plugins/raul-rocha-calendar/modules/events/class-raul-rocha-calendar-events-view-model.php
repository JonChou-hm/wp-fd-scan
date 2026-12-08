<?php
/**
 * Event view model.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalizes event posts for layouts and outputs.
 */
class RaulRochaCalendar_Events_View_Model {
	/**
	 * Normalizes a single event into the required structure.
	 *
	 * @param WP_Post|int $event Event post or ID.
	 * @return array<string, mixed>
	 */
	public function normalize( $event ): array {
		$post = get_post( $event );

		if ( ! $post instanceof WP_Post || RaulRochaCalendar_Events_CPT::POST_TYPE !== $post->post_type ) {
			return array();
		}

		$start_date = raul_rocha_calendar_sanitize_date( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_start_date', true ) );
		$start_time = raul_rocha_calendar_sanitize_time( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_start_time', true ) );
		$end_date   = raul_rocha_calendar_sanitize_date( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_end_date', true ) );
		$end_time   = raul_rocha_calendar_sanitize_time( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_end_time', true ) );
		$all_day    = '1' === get_post_meta( $post->ID, '_raul_rocha_calendar_all_day', true );
		$type       = raul_rocha_calendar_sanitize_select( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_event_type', true ), raul_rocha_calendar_get_event_types(), 'physical' );
		$status     = raul_rocha_calendar_sanitize_select( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_event_status', true ), raul_rocha_calendar_get_event_statuses(), 'active' );
		$venue      = $this->get_venue_data( absint( get_post_meta( $post->ID, '_raul_rocha_calendar_venue_id', true ) ) );
		$organizer  = $this->get_organizer_data( absint( get_post_meta( $post->ID, '_raul_rocha_calendar_organizer_id', true ) ) );
		$image_url  = get_the_post_thumbnail_url( $post, 'large' );

		$normalized = array(
			'id'                => $post->ID,
			'title'             => get_the_title( $post ),
			'permalink'         => get_permalink( $post ),
			'excerpt'           => get_the_excerpt( $post ),
			'content'           => apply_filters( 'the_content', $post->post_content ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applies the standard WordPress content pipeline.
			'image_url'         => $image_url ? $image_url : RAUL_ROCHA_CALENDAR_URL . 'assets/images/placeholder-event.svg',
			'start_date'        => $start_date,
			'start_time'        => $start_time,
			'end_date'          => $end_date,
			'end_time'          => $end_time,
			'all_day'           => $all_day,
			'date_label'        => raul_rocha_calendar_format_date_label( $start_date, $end_date ),
			'time_label'        => raul_rocha_calendar_format_time_label( $start_time, $end_time, $all_day ),
			'type'              => $type,
			'type_label'        => raul_rocha_calendar_get_event_types()[ $type ],
			'status'            => $status,
			'status_label'      => raul_rocha_calendar_get_event_statuses()[ $status ],
			'venue_name'        => $venue['name'],
			'venue_address'     => $venue['address'],
			'venue_map_url'     => $venue['map_url'],
			'organizer_name'    => $organizer['name'],
			'organizer_contact' => $organizer['contact'],
			'online_url'        => esc_url_raw( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_online_url', true ) ),
			'online_platform'   => sanitize_text_field( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_online_platform', true ) ),
			'cta_text'          => get_post_meta( $post->ID, '_raul_rocha_calendar_cta_text', true ),
			'cta_url'           => get_post_meta( $post->ID, '_raul_rocha_calendar_cta_url', true ),
			'cta_target'        => raul_rocha_calendar_sanitize_select( (string) get_post_meta( $post->ID, '_raul_rocha_calendar_cta_target', true ), raul_rocha_calendar_get_cta_targets(), '_self' ),
			'category_names'    => $this->get_term_names( $post->ID, RaulRochaCalendar_Events_CPT::TAX_CATEGORY ),
			'tag_names'         => $this->get_term_names( $post->ID, RaulRochaCalendar_Events_CPT::TAX_TAG ),
			'ical_url'          => add_query_arg( 'raul_rocha_calendar_ical', $post->ID, home_url( '/' ) ),
		);

		/**
		 * Filters normalized event data used by templates and integrations.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $normalized Normalized event data.
		 * @param WP_Post              $post       Event post.
		 */
		return (array) apply_filters( 'raul_rocha_calendar_normalized_event', $normalized, $post );
	}

	/**
	 * Returns venue data when the venue module is available.
	 *
	 * @return array{name: string, address: string, map_url: string}
	 */
	private function get_venue_data( int $venue_id ): array {
		$venue = $venue_id > 0 ? get_post( $venue_id ) : null;

		if ( ! $venue instanceof WP_Post || RaulRochaCalendar_Venues_CPT::POST_TYPE !== $venue->post_type ) {
			return array(
				'name'    => '',
				'address' => '',
				'map_url' => '',
			);
		}

		return array(
			'name'    => get_the_title( $venue ),
			'address' => sanitize_text_field( (string) get_post_meta( $venue_id, '_raul_rocha_calendar_venue_address', true ) ),
			'map_url' => esc_url_raw( (string) get_post_meta( $venue_id, '_raul_rocha_calendar_venue_map_url', true ) ),
		);
	}

	/**
	 * Returns organizer data when the organizer module is available.
	 *
	 * @return array{name: string, contact: string}
	 */
	private function get_organizer_data( int $organizer_id ): array {
		$organizer = $organizer_id > 0 ? get_post( $organizer_id ) : null;

		if ( ! $organizer instanceof WP_Post || RaulRochaCalendar_Organizers_CPT::POST_TYPE !== $organizer->post_type ) {
			return array(
				'name'    => '',
				'contact' => '',
			);
		}

		$contact = sanitize_email( (string) get_post_meta( $organizer_id, '_raul_rocha_calendar_organizer_email', true ) );

		if ( '' === $contact ) {
			$contact = sanitize_text_field( (string) get_post_meta( $organizer_id, '_raul_rocha_calendar_organizer_phone', true ) );
		}

		if ( '' === $contact ) {
			$contact = esc_url_raw( (string) get_post_meta( $organizer_id, '_raul_rocha_calendar_organizer_website', true ) );
		}

		return array(
			'name'    => get_the_title( $organizer ),
			'contact' => $contact,
		);
	}

	/**
	 * Gets term names for a taxonomy.
	 *
	 * @return string[]
	 */
	private function get_term_names( int $post_id, string $taxonomy ): array {
		$terms = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		return array_values( array_map( 'sanitize_text_field', $terms ) );
	}
}
