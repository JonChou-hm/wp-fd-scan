<?php
/**
 * Organizer metadata handling.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers organizer metaboxes and saves organizer fields.
 */
class RaulRochaCalendar_Organizers_Meta {
	private const NONCE_ACTION = 'raul_rocha_calendar_save_organizer_details';
	private const NONCE_NAME   = 'raul_rocha_calendar_organizer_details_nonce';

	/**
	 * Adds organizer metaboxes.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'raul_rocha_calendar_organizer_details',
			__( 'Organizer Details', 'raul-rocha-calendar' ),
			array( $this, 'render_organizer_details_metabox' ),
			RaulRochaCalendar_Organizers_CPT::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Renders the organizer details metabox.
	 */
	public function render_organizer_details_metabox( WP_Post $post ): void {
		$raul_rocha_calendar_meta = $this->get_organizer_meta_values( $post->ID );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		include RAUL_ROCHA_CALENDAR_PATH . 'admin/views/metaboxes/organizer-details.php';
	}

	/**
	 * Saves organizer metadata.
	 *
	 * @param int     $post_id Organizer ID.
	 * @param WP_Post $post Organizer post.
	 * @param bool    $update Whether this is an update.
	 */
	public function save_organizer_meta( int $post_id, WP_Post $post, bool $update ): void {
		unset( $update );

		if ( RaulRochaCalendar_Organizers_CPT::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! $this->can_save_organizer( $post_id ) ) {
			return;
		}

		$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by can_save_organizer() above.

		$values = array(
			'_raul_rocha_calendar_organizer_email'     => sanitize_email( (string) ( $raw['_raul_rocha_calendar_organizer_email'] ?? '' ) ),
			'_raul_rocha_calendar_organizer_phone'     => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_organizer_phone'] ?? '' ) ),
			'_raul_rocha_calendar_organizer_website'   => esc_url_raw( (string) ( $raw['_raul_rocha_calendar_organizer_website'] ?? '' ) ),
			'_raul_rocha_calendar_organizer_whatsapp'  => sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_organizer_whatsapp'] ?? '' ) ),
			'_raul_rocha_calendar_organizer_instagram' => esc_url_raw( (string) ( $raw['_raul_rocha_calendar_organizer_instagram'] ?? '' ) ),
			'_raul_rocha_calendar_organizer_facebook'  => esc_url_raw( (string) ( $raw['_raul_rocha_calendar_organizer_facebook'] ?? '' ) ),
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
	 * Checks whether the current organizer can be saved.
	 */
	private function can_save_organizer( int $post_id ): bool {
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
	private function get_organizer_meta_values( int $post_id ): array {
		return array(
			'_raul_rocha_calendar_organizer_email'     => (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_email', true ),
			'_raul_rocha_calendar_organizer_phone'     => (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_phone', true ),
			'_raul_rocha_calendar_organizer_website'   => (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_website', true ),
			'_raul_rocha_calendar_organizer_whatsapp'  => (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_whatsapp', true ),
			'_raul_rocha_calendar_organizer_instagram' => (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_instagram', true ),
			'_raul_rocha_calendar_organizer_facebook'  => (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_facebook', true ),
		);
	}
}
