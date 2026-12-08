<?php
/**
 * Event metadata handling.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers event metaboxes and saves event fields.
 */
class RaulRochaCalendar_Events_Meta {
	private const NONCE_ACTION = 'raul_rocha_calendar_save_event_details';
	private const NONCE_NAME   = 'raul_rocha_calendar_event_details_nonce';

	/**
	 * Adds event metaboxes.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'raul_rocha_calendar_event_details',
			__( 'Event Details', 'raul-rocha-calendar' ),
			array( $this, 'render_event_details_metabox' ),
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Renders the event details metabox.
	 */
	public function render_event_details_metabox( WP_Post $post ): void {
		$raul_rocha_calendar_meta           = $this->get_event_meta_values( $post->ID );
		$raul_rocha_calendar_event_types    = raul_rocha_calendar_get_event_types();
		$raul_rocha_calendar_event_statuses = raul_rocha_calendar_get_event_statuses();
		$raul_rocha_calendar_cta_targets    = raul_rocha_calendar_get_cta_targets();

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		include RAUL_ROCHA_CALENDAR_PATH . 'admin/views/metaboxes/event-details.php';
	}

	/**
	 * Saves event metadata.
	 *
	 * @param int     $post_id Event ID.
	 * @param WP_Post $post Event post.
	 * @param bool    $update Whether this is an update.
	 */
	public function save_event_meta( int $post_id, WP_Post $post, bool $update ): void {
		unset( $update );

		if ( RaulRochaCalendar_Events_CPT::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! $this->can_save_event( $post_id ) ) {
			return;
		}

		$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by can_save_event() above.

		$values = array(
			'_raul_rocha_calendar_start_date'      => raul_rocha_calendar_sanitize_date( (string) ( $raw['_raul_rocha_calendar_start_date'] ?? '' ) ),
			'_raul_rocha_calendar_start_time'      => raul_rocha_calendar_sanitize_time( (string) ( $raw['_raul_rocha_calendar_start_time'] ?? '' ) ),
			'_raul_rocha_calendar_end_date'        => raul_rocha_calendar_sanitize_date( (string) ( $raw['_raul_rocha_calendar_end_date'] ?? '' ) ),
			'_raul_rocha_calendar_end_time'        => raul_rocha_calendar_sanitize_time( (string) ( $raw['_raul_rocha_calendar_end_time'] ?? '' ) ),
			'_raul_rocha_calendar_all_day'         => isset( $raw['_raul_rocha_calendar_all_day'] ) ? '1' : '0',
			'_raul_rocha_calendar_event_type'      => raul_rocha_calendar_sanitize_select( sanitize_key( (string) ( $raw['_raul_rocha_calendar_event_type'] ?? '' ) ), raul_rocha_calendar_get_event_types(), 'physical' ),
			'_raul_rocha_calendar_event_status'    => raul_rocha_calendar_sanitize_select( sanitize_key( (string) ( $raw['_raul_rocha_calendar_event_status'] ?? '' ) ), raul_rocha_calendar_get_event_statuses(), 'active' ),
			'_raul_rocha_calendar_venue_id'        => $this->sanitize_post_reference( absint( $raw['_raul_rocha_calendar_venue_id'] ?? 0 ), RaulRochaCalendar_Venues_CPT::POST_TYPE ),
			'_raul_rocha_calendar_organizer_id'    => $this->sanitize_post_reference( absint( $raw['_raul_rocha_calendar_organizer_id'] ?? 0 ), RaulRochaCalendar_Organizers_CPT::POST_TYPE ),
			'_raul_rocha_calendar_online_url'      => esc_url_raw( (string) ( $raw['_raul_rocha_calendar_online_url'] ?? '' ) ),
			'_raul_rocha_calendar_online_platform' => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_online_platform'] ?? '' ) ),
			'_raul_rocha_calendar_cta_text'        => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_cta_text'] ?? '' ) ),
			'_raul_rocha_calendar_cta_url'         => esc_url_raw( (string) ( $raw['_raul_rocha_calendar_cta_url'] ?? '' ) ),
			'_raul_rocha_calendar_cta_target'      => raul_rocha_calendar_sanitize_select( sanitize_key( (string) ( $raw['_raul_rocha_calendar_cta_target'] ?? '' ) ), raul_rocha_calendar_get_cta_targets(), '_self' ),
		);

		foreach ( $values as $meta_key => $value ) {
			if ( '' === $value || 0 === $value ) {
				delete_post_meta( $post_id, $meta_key );
				continue;
			}

			update_post_meta( $post_id, $meta_key, $value );
		}
	}

	/**
	 * Prevents publishing events without a start date.
	 *
	 * @param array<string, mixed> $data Post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public function require_start_date_before_publish( array $data, array $postarr ): array {
		if ( RaulRochaCalendar_Events_CPT::POST_TYPE !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}

		if ( ! in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
			return $data;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return $data;
		}

		$post_id    = absint( $postarr['ID'] ?? 0 );
		$start_date = '';

		if ( isset( $_POST[ self::NONCE_NAME ] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			$start_date = raul_rocha_calendar_sanitize_date( sanitize_text_field( wp_unslash( $_POST['_raul_rocha_calendar_start_date'] ?? '' ) ) );
		} elseif ( $post_id > 0 ) {
			$start_date = raul_rocha_calendar_sanitize_date( (string) get_post_meta( $post_id, '_raul_rocha_calendar_start_date', true ) );
		}

		if ( '' === $start_date ) {
			$data['post_status'] = 'draft';
			set_transient( 'raul_rocha_calendar_event_start_date_required_' . get_current_user_id(), '1', 30 );
		}

		return $data;
	}

	/**
	 * Renders admin notices for event validation.
	 */
	public function render_admin_notices(): void {
		$transient_key = 'raul_rocha_calendar_event_start_date_required_' . get_current_user_id();

		if ( ! get_transient( $transient_key ) ) {
			return;
		}

		delete_transient( $transient_key );

		printf(
			'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
			esc_html__( 'Event start date is required before publishing.', 'raul-rocha-calendar' )
		);
	}

	/**
	 * Checks whether the current event can be saved.
	 */
	private function can_save_event( int $post_id ): bool {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return false;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}

		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return false;
		}

		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Sanitizes a post relationship by ID and post type.
	 */
	private function sanitize_post_reference( int $post_id, string $post_type ): int {
		if ( $post_id <= 0 ) {
			return 0;
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || $post_type !== $post->post_type ) {
			return 0;
		}

		return $post_id;
	}

	/**
	 * Returns metabox values with defaults.
	 *
	 * @return array<string, mixed>
	 */
	private function get_event_meta_values( int $post_id ): array {
		$event_type   = (string) get_post_meta( $post_id, '_raul_rocha_calendar_event_type', true );
		$event_status = (string) get_post_meta( $post_id, '_raul_rocha_calendar_event_status', true );
		$cta_target   = (string) get_post_meta( $post_id, '_raul_rocha_calendar_cta_target', true );

		return array(
			'_raul_rocha_calendar_start_date'      => get_post_meta( $post_id, '_raul_rocha_calendar_start_date', true ),
			'_raul_rocha_calendar_start_time'      => get_post_meta( $post_id, '_raul_rocha_calendar_start_time', true ),
			'_raul_rocha_calendar_end_date'        => get_post_meta( $post_id, '_raul_rocha_calendar_end_date', true ),
			'_raul_rocha_calendar_end_time'        => get_post_meta( $post_id, '_raul_rocha_calendar_end_time', true ),
			'_raul_rocha_calendar_all_day'         => get_post_meta( $post_id, '_raul_rocha_calendar_all_day', true ),
			'_raul_rocha_calendar_event_type'      => '' !== $event_type ? $event_type : 'physical',
			'_raul_rocha_calendar_event_status'    => '' !== $event_status ? $event_status : 'active',
			'_raul_rocha_calendar_venue_id'        => absint( get_post_meta( $post_id, '_raul_rocha_calendar_venue_id', true ) ),
			'_raul_rocha_calendar_organizer_id'    => absint( get_post_meta( $post_id, '_raul_rocha_calendar_organizer_id', true ) ),
			'_raul_rocha_calendar_online_url'      => get_post_meta( $post_id, '_raul_rocha_calendar_online_url', true ),
			'_raul_rocha_calendar_online_platform' => get_post_meta( $post_id, '_raul_rocha_calendar_online_platform', true ),
			'_raul_rocha_calendar_cta_text'        => get_post_meta( $post_id, '_raul_rocha_calendar_cta_text', true ),
			'_raul_rocha_calendar_cta_url'         => get_post_meta( $post_id, '_raul_rocha_calendar_cta_url', true ),
			'_raul_rocha_calendar_cta_target'      => '' !== $cta_target ? $cta_target : '_self',
		);
	}
}
