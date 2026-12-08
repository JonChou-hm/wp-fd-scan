<?php
/**
 * REST API metadata registration.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers RaulRochaCalendar metadata with explicit schemas and authorization.
 */
class RaulRochaCalendar_REST_Meta {
	/**
	 * Registers post metadata for every RaulRochaCalendar content type.
	 */
	public function register_meta(): void {
		$this->register_event_meta();
		$this->register_venue_meta();
		$this->register_organizer_meta();
		$this->register_calendar_meta();
	}

	/**
	 * Registers public event metadata.
	 */
	private function register_event_meta(): void {
		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_start_date',
				'_raul_rocha_calendar_end_date',
			),
			'raul_rocha_calendar_sanitize_date'
		);

		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_start_time',
				'_raul_rocha_calendar_end_time',
			),
			'raul_rocha_calendar_sanitize_time'
		);

		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_event_type' ),
			static function ( $value ): string {
				return raul_rocha_calendar_sanitize_select( sanitize_key( (string) $value ), raul_rocha_calendar_get_event_types(), 'physical' );
			}
		);

		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_event_status' ),
			static function ( $value ): string {
				return raul_rocha_calendar_sanitize_select( sanitize_key( (string) $value ), raul_rocha_calendar_get_event_statuses(), 'active' );
			}
		);

		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_online_url',
				'_raul_rocha_calendar_cta_url',
			),
			'esc_url_raw'
		);

		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_online_platform',
				'_raul_rocha_calendar_cta_text',
			)
		);

		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_cta_target' ),
			static function ( $value ): string {
				return raul_rocha_calendar_sanitize_select( sanitize_key( (string) $value ), raul_rocha_calendar_get_cta_targets(), '_self' );
			}
		);

		$this->register_string_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_all_day' ),
			static function ( $value ): string {
				return empty( $value ) ? '0' : '1';
			}
		);

		$this->register_integer_meta(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_venue_id',
				'_raul_rocha_calendar_organizer_id',
			)
		);
	}

	/**
	 * Registers public venue metadata.
	 */
	private function register_venue_meta(): void {
		$this->register_string_meta(
			RaulRochaCalendar_Venues_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_venue_address',
				'_raul_rocha_calendar_venue_city',
				'_raul_rocha_calendar_venue_state',
				'_raul_rocha_calendar_venue_country',
				'_raul_rocha_calendar_venue_zip',
				'_raul_rocha_calendar_venue_phone',
			)
		);

		$this->register_string_meta(
			RaulRochaCalendar_Venues_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_venue_website',
				'_raul_rocha_calendar_venue_map_url',
			),
			'esc_url_raw'
		);
	}

	/**
	 * Registers public organizer metadata.
	 */
	private function register_organizer_meta(): void {
		$this->register_string_meta(
			RaulRochaCalendar_Organizers_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_organizer_email' ),
			'sanitize_email'
		);

		$this->register_string_meta(
			RaulRochaCalendar_Organizers_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_organizer_phone',
				'_raul_rocha_calendar_organizer_whatsapp',
			)
		);

		$this->register_string_meta(
			RaulRochaCalendar_Organizers_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_organizer_website',
				'_raul_rocha_calendar_organizer_instagram',
				'_raul_rocha_calendar_organizer_facebook',
			),
			'esc_url_raw'
		);
	}

	/**
	 * Registers calendar configuration metadata.
	 */
	private function register_calendar_meta(): void {
		$this->register_string_meta(
			RaulRochaCalendar_Calendars_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_calendar_layout' ),
			static function ( $value ): string {
				return raul_rocha_calendar_sanitize_select( sanitize_key( (string) $value ), raul_rocha_calendar_get_calendar_layouts(), 'list' );
			}
		);

		$this->register_string_meta(
			RaulRochaCalendar_Calendars_CPT::POST_TYPE,
			array(
				'_raul_rocha_calendar_calendar_show_filters',
				'_raul_rocha_calendar_calendar_show_past',
			),
			static function ( $value ): string {
				return empty( $value ) ? '0' : '1';
			}
		);

		$this->register_string_meta(
			RaulRochaCalendar_Calendars_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_calendar_order' ),
			static function ( $value ): string {
				return raul_rocha_calendar_sanitize_select( strtoupper( sanitize_text_field( (string) $value ) ), raul_rocha_calendar_get_calendar_orders(), 'ASC' );
			}
		);

		$this->register_string_meta(
			RaulRochaCalendar_Calendars_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_calendar_card_style' ),
			static function ( $value ): string {
				return raul_rocha_calendar_sanitize_select( sanitize_key( (string) $value ), raul_rocha_calendar_get_calendar_card_styles(), 'default' );
			}
		);

		$this->register_integer_meta(
			RaulRochaCalendar_Calendars_CPT::POST_TYPE,
			array( '_raul_rocha_calendar_calendar_limit' )
		);

		foreach ( array( '_raul_rocha_calendar_calendar_category_ids', '_raul_rocha_calendar_calendar_tag_ids' ) as $meta_key ) {
			register_post_meta(
				RaulRochaCalendar_Calendars_CPT::POST_TYPE,
				$meta_key,
				array(
					'type'              => 'array',
					'single'            => true,
					'default'           => array(),
					'sanitize_callback' => array( $this, 'sanitize_integer_list' ),
					'auth_callback'     => array( $this, 'can_edit_post_meta' ),
					'show_in_rest'      => array(
						'schema' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
				)
			);
		}
	}

	/**
	 * Registers string metadata.
	 *
	 * @param string        $post_type Post type.
	 * @param string[]      $meta_keys Meta keys.
	 * @param callable|null $sanitize_callback Optional sanitization callback.
	 */
	private function register_string_meta( string $post_type, array $meta_keys, ?callable $sanitize_callback = null ): void {
		foreach ( $meta_keys as $meta_key ) {
			register_post_meta(
				$post_type,
				$meta_key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => $sanitize_callback ?? 'sanitize_text_field',
					'auth_callback'     => array( $this, 'can_edit_post_meta' ),
					'show_in_rest'      => true,
				)
			);
		}
	}

	/**
	 * Registers integer metadata.
	 *
	 * @param string   $post_type Post type.
	 * @param string[] $meta_keys Meta keys.
	 */
	private function register_integer_meta( string $post_type, array $meta_keys ): void {
		foreach ( $meta_keys as $meta_key ) {
			register_post_meta(
				$post_type,
				$meta_key,
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => 0,
					'sanitize_callback' => 'absint',
					'auth_callback'     => array( $this, 'can_edit_post_meta' ),
					'show_in_rest'      => true,
				)
			);
		}
	}

	/**
	 * Authorizes REST metadata updates against the post being edited.
	 *
	 * @param bool   $allowed Existing authorization result.
	 * @param string $meta_key Metadata key.
	 * @param int    $post_id Post ID.
	 */
	public function can_edit_post_meta( bool $allowed, string $meta_key, int $post_id ): bool {
		unset( $allowed, $meta_key );

		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Sanitizes a REST array to unique positive integers.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public function sanitize_integer_list( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}
}
