<?php
/**
 * Calendar metadata handling.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers calendar metaboxes and saves calendar settings.
 */
class RaulRochaCalendar_Calendars_Meta {
	private const NONCE_ACTION = 'raul_rocha_calendar_save_calendar_details';
	private const NONCE_NAME   = 'raul_rocha_calendar_calendar_details_nonce';

	/**
	 * Adds calendar metaboxes.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'raul_rocha_calendar_calendar_details',
			__( 'Calendar Details', 'raul-rocha-calendar' ),
			array( $this, 'render_calendar_details_metabox' ),
			RaulRochaCalendar_Calendars_CPT::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Renders the calendar details metabox.
	 */
	public function render_calendar_details_metabox( WP_Post $post ): void {
		$raul_rocha_calendar_meta        = $this->get_calendar_meta_values( $post->ID );
		$raul_rocha_calendar_layouts     = raul_rocha_calendar_get_calendar_layouts();
		$raul_rocha_calendar_orders      = raul_rocha_calendar_get_calendar_orders();
		$raul_rocha_calendar_card_styles = raul_rocha_calendar_get_calendar_card_styles();
		$raul_rocha_calendar_categories  = $this->get_terms_for_select( RaulRochaCalendar_Events_CPT::TAX_CATEGORY );
		$raul_rocha_calendar_tags        = $this->get_terms_for_select( RaulRochaCalendar_Events_CPT::TAX_TAG );
		$raul_rocha_calendar_shortcode   = RaulRochaCalendar_Calendar_Renderer::get_shortcode( $post->ID );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		include RAUL_ROCHA_CALENDAR_PATH . 'admin/views/metaboxes/calendar-details.php';
	}

	/**
	 * Saves calendar metadata.
	 *
	 * @param int     $post_id Calendar ID.
	 * @param WP_Post $post Calendar post.
	 * @param bool    $update Whether this is an update.
	 */
	public function save_calendar_meta( int $post_id, WP_Post $post, bool $update ): void {
		unset( $update );

		if ( RaulRochaCalendar_Calendars_CPT::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! $this->can_save_calendar( $post_id ) ) {
			return;
		}

		$raw   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by can_save_calendar() above.
		$order = strtoupper( sanitize_text_field( (string) ( $raw['_raul_rocha_calendar_calendar_order'] ?? '' ) ) );

		$values = array(
			'_raul_rocha_calendar_calendar_layout'       => raul_rocha_calendar_sanitize_select( sanitize_key( (string) ( $raw['_raul_rocha_calendar_calendar_layout'] ?? '' ) ), raul_rocha_calendar_get_calendar_layouts(), 'list' ),
			'_raul_rocha_calendar_calendar_limit'        => max( 1, absint( $raw['_raul_rocha_calendar_calendar_limit'] ?? 10 ) ),
			'_raul_rocha_calendar_calendar_show_filters' => isset( $raw['_raul_rocha_calendar_calendar_show_filters'] ) ? '1' : '0',
			'_raul_rocha_calendar_calendar_show_past'    => isset( $raw['_raul_rocha_calendar_calendar_show_past'] ) ? '1' : '0',
			'_raul_rocha_calendar_calendar_category_ids' => $this->sanitize_term_ids( $raw['_raul_rocha_calendar_calendar_category_ids'] ?? array(), RaulRochaCalendar_Events_CPT::TAX_CATEGORY ),
			'_raul_rocha_calendar_calendar_tag_ids'      => $this->sanitize_term_ids( $raw['_raul_rocha_calendar_calendar_tag_ids'] ?? array(), RaulRochaCalendar_Events_CPT::TAX_TAG ),
			'_raul_rocha_calendar_calendar_order'        => raul_rocha_calendar_sanitize_select( $order, raul_rocha_calendar_get_calendar_orders(), 'ASC' ),
			'_raul_rocha_calendar_calendar_card_style'   => raul_rocha_calendar_sanitize_select( sanitize_key( (string) ( $raw['_raul_rocha_calendar_calendar_card_style'] ?? '' ) ), raul_rocha_calendar_get_calendar_card_styles(), 'default' ),
		);

		foreach ( $values as $meta_key => $value ) {
			if ( is_array( $value ) && empty( $value ) ) {
				delete_post_meta( $post_id, $meta_key );
				continue;
			}

			update_post_meta( $post_id, $meta_key, $value );
		}
	}

	/**
	 * Checks whether the current calendar can be saved.
	 */
	private function can_save_calendar( int $post_id ): bool {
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
	 * @return array<string, mixed>
	 */
	private function get_calendar_meta_values( int $post_id ): array {
		$category_ids = get_post_meta( $post_id, '_raul_rocha_calendar_calendar_category_ids', true );
		$tag_ids      = get_post_meta( $post_id, '_raul_rocha_calendar_calendar_tag_ids', true );
		$layout       = (string) get_post_meta( $post_id, '_raul_rocha_calendar_calendar_layout', true );
		$limit        = absint( get_post_meta( $post_id, '_raul_rocha_calendar_calendar_limit', true ) );
		$order        = (string) get_post_meta( $post_id, '_raul_rocha_calendar_calendar_order', true );
		$card_style   = (string) get_post_meta( $post_id, '_raul_rocha_calendar_calendar_card_style', true );

		return array(
			'_raul_rocha_calendar_calendar_layout'       => '' !== $layout ? $layout : 'list',
			'_raul_rocha_calendar_calendar_limit'        => $limit > 0 ? $limit : 10,
			'_raul_rocha_calendar_calendar_show_filters' => get_post_meta( $post_id, '_raul_rocha_calendar_calendar_show_filters', true ),
			'_raul_rocha_calendar_calendar_show_past'    => get_post_meta( $post_id, '_raul_rocha_calendar_calendar_show_past', true ),
			'_raul_rocha_calendar_calendar_category_ids' => is_array( $category_ids ) ? array_map( 'absint', $category_ids ) : array(),
			'_raul_rocha_calendar_calendar_tag_ids'      => is_array( $tag_ids ) ? array_map( 'absint', $tag_ids ) : array(),
			'_raul_rocha_calendar_calendar_order'        => '' !== $order ? $order : 'ASC',
			'_raul_rocha_calendar_calendar_card_style'   => '' !== $card_style ? $card_style : 'default',
		);
	}

	/**
	 * Returns terms for metabox selects.
	 *
	 * @return WP_Term[]
	 */
	private function get_terms_for_select( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		return $terms;
	}

	/**
	 * Sanitizes term IDs for a taxonomy.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $taxonomy Taxonomy name.
	 * @return int[]
	 */
	private function sanitize_term_ids( $value, string $taxonomy ): array {
		$ids = is_array( $value ) ? $value : array( $value );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		return array_values(
			array_filter(
				$ids,
				static function ( int $term_id ) use ( $taxonomy ): bool {
					return term_exists( $term_id, $taxonomy ) !== 0 && term_exists( $term_id, $taxonomy ) !== null;
				}
			)
		);
	}
}
