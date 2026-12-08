<?php
/**
 * Venue metadata handling.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers venue metaboxes and saves venue fields.
 */
class RaulRochaCalendar_Venues_Meta {
	private const NONCE_ACTION = 'raul_rocha_calendar_save_venue_details';
	private const NONCE_NAME   = 'raul_rocha_calendar_venue_details_nonce';

	/**
	 * Adds venue metaboxes.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'raul_rocha_calendar_venue_details',
			__( 'Venue Details', 'raul-rocha-calendar' ),
			array( $this, 'render_venue_details_metabox' ),
			RaulRochaCalendar_Venues_CPT::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Renders the venue details metabox.
	 */
	public function render_venue_details_metabox( WP_Post $post ): void {
		$raul_rocha_calendar_meta = $this->get_venue_meta_values( $post->ID );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		include RAUL_ROCHA_CALENDAR_PATH . 'admin/views/metaboxes/venue-details.php';
	}

	/**
	 * Saves venue metadata.
	 *
	 * @param int     $post_id Venue ID.
	 * @param WP_Post $post Venue post.
	 * @param bool    $update Whether this is an update.
	 */
	public function save_venue_meta( int $post_id, WP_Post $post, bool $update ): void {
		unset( $update );

		if ( RaulRochaCalendar_Venues_CPT::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! $this->can_save_venue( $post_id ) ) {
			return;
		}

		$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by can_save_venue() above.

		$values = array(
			'_raul_rocha_calendar_venue_address' => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_venue_address'] ?? '' ) ),
			'_raul_rocha_calendar_venue_city'    => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_venue_city'] ?? '' ) ),
			'_raul_rocha_calendar_venue_state'   => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_venue_state'] ?? '' ) ),
			'_raul_rocha_calendar_venue_country' => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_venue_country'] ?? '' ) ),
			'_raul_rocha_calendar_venue_zip'     => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_venue_zip'] ?? '' ) ),
			'_raul_rocha_calendar_venue_phone'   => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_venue_phone'] ?? '' ) ),
			'_raul_rocha_calendar_venue_website' => esc_url_raw( (string) ( $raw['_raul_rocha_calendar_venue_website'] ?? '' ) ),
			'_raul_rocha_calendar_venue_map_url' => esc_url_raw( (string) ( $raw['_raul_rocha_calendar_venue_map_url'] ?? '' ) ),
		);

		foreach ( $values as $meta_key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $meta_key );
				continue;
			}

			update_post_meta( $post_id, $meta_key, $value );
		}
	}

	/**
	 * Checks whether the current venue can be saved.
	 */
	private function can_save_venue( int $post_id ): bool {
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
	 * Returns metabox values with defaults.
	 *
	 * @return array<string, string>
	 */
	private function get_venue_meta_values( int $post_id ): array {
		return array(
			'_raul_rocha_calendar_venue_address' => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_address', true ),
			'_raul_rocha_calendar_venue_city'    => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_city', true ),
			'_raul_rocha_calendar_venue_state'   => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_state', true ),
			'_raul_rocha_calendar_venue_country' => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_country', true ),
			'_raul_rocha_calendar_venue_zip'     => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_zip', true ),
			'_raul_rocha_calendar_venue_phone'   => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_phone', true ),
			'_raul_rocha_calendar_venue_website' => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_website', true ),
			'_raul_rocha_calendar_venue_map_url' => (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_map_url', true ),
		);
	}
}
