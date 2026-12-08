<?php
/**
 * Admin columns.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds event admin list columns.
 */
class RaulRochaCalendar_Admin_Columns {
	/**
	 * Adds custom event columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function event_columns( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;

			if ( 'title' === $key ) {
				$new_columns['raul_rocha_calendar_start_date'] = __( 'Start date', 'raul-rocha-calendar' );
				$new_columns['raul_rocha_calendar_type']       = __( 'Type', 'raul-rocha-calendar' );
				$new_columns['raul_rocha_calendar_status']     = __( 'Status', 'raul-rocha-calendar' );
			}
		}

		return $new_columns;
	}

	/**
	 * Renders custom event column content.
	 */
	public function render_event_column( string $column, int $post_id ): void {
		if ( 'raul_rocha_calendar_start_date' === $column ) {
			$start_date = raul_rocha_calendar_sanitize_date( (string) get_post_meta( $post_id, '_raul_rocha_calendar_start_date', true ) );
			$start_time = raul_rocha_calendar_sanitize_time( (string) get_post_meta( $post_id, '_raul_rocha_calendar_start_time', true ) );
			$label      = raul_rocha_calendar_format_date_label( $start_date );

			if ( '' !== $start_time ) {
				$label = trim( $label . ' ' . $start_time );
			}

			echo esc_html( '' !== $label ? $label : __( 'Not set', 'raul-rocha-calendar' ) );
			return;
		}

		if ( 'raul_rocha_calendar_type' === $column ) {
			$type = raul_rocha_calendar_sanitize_select( (string) get_post_meta( $post_id, '_raul_rocha_calendar_event_type', true ), raul_rocha_calendar_get_event_types(), 'physical' );
			echo esc_html( raul_rocha_calendar_get_event_types()[ $type ] );
			return;
		}

		if ( 'raul_rocha_calendar_status' === $column ) {
			$status = raul_rocha_calendar_sanitize_select( (string) get_post_meta( $post_id, '_raul_rocha_calendar_event_status', true ), raul_rocha_calendar_get_event_statuses(), 'active' );
			echo esc_html( raul_rocha_calendar_get_event_statuses()[ $status ] );
		}
	}

	/**
	 * Makes event columns sortable.
	 *
	 * @param array<string, string> $columns Existing sortable columns.
	 * @return array<string, string>
	 */
	public function sortable_event_columns( array $columns ): array {
		$columns['raul_rocha_calendar_start_date'] = 'raul_rocha_calendar_start_date';

		return $columns;
	}

	/**
	 * Applies sorting query vars for event columns.
	 *
	 * @param array<string, mixed> $vars Query vars.
	 * @return array<string, mixed>
	 */
	public function sort_event_columns( array $vars ): array {
		if ( RaulRochaCalendar_Events_CPT::POST_TYPE !== ( $vars['post_type'] ?? '' ) ) {
			return $vars;
		}

		if ( 'raul_rocha_calendar_start_date' === ( $vars['orderby'] ?? '' ) ) {
			$vars['meta_key']  = '_raul_rocha_calendar_start_date'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required to sort the event list by its canonical date field.
			$vars['orderby']   = 'meta_value';
			$vars['meta_type'] = 'DATE';
		}

		return $vars;
	}

	/**
	 * Adds custom venue columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function venue_columns( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;

			if ( 'title' === $key ) {
				$new_columns['raul_rocha_calendar_venue_city']  = __( 'City', 'raul-rocha-calendar' );
				$new_columns['raul_rocha_calendar_venue_phone'] = __( 'Phone', 'raul-rocha-calendar' );
			}
		}

		return $new_columns;
	}

	/**
	 * Renders custom venue column content.
	 */
	public function render_venue_column( string $column, int $post_id ): void {
		if ( 'raul_rocha_calendar_venue_city' === $column ) {
			$city = (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_city', true );
			echo esc_html( '' !== $city ? $city : __( 'Not set', 'raul-rocha-calendar' ) );
			return;
		}

		if ( 'raul_rocha_calendar_venue_phone' === $column ) {
			$phone = (string) get_post_meta( $post_id, '_raul_rocha_calendar_venue_phone', true );
			echo esc_html( '' !== $phone ? $phone : __( 'Not set', 'raul-rocha-calendar' ) );
		}
	}

	/**
	 * Adds custom organizer columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function organizer_columns( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;

			if ( 'title' === $key ) {
				$new_columns['raul_rocha_calendar_organizer_email'] = __( 'Email', 'raul-rocha-calendar' );
				$new_columns['raul_rocha_calendar_organizer_phone'] = __( 'Phone', 'raul-rocha-calendar' );
			}
		}

		return $new_columns;
	}

	/**
	 * Renders custom organizer column content.
	 */
	public function render_organizer_column( string $column, int $post_id ): void {
		if ( 'raul_rocha_calendar_organizer_email' === $column ) {
			$email = (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_email', true );
			echo esc_html( '' !== $email ? $email : __( 'Not set', 'raul-rocha-calendar' ) );
			return;
		}

		if ( 'raul_rocha_calendar_organizer_phone' === $column ) {
			$phone = (string) get_post_meta( $post_id, '_raul_rocha_calendar_organizer_phone', true );
			echo esc_html( '' !== $phone ? $phone : __( 'Not set', 'raul-rocha-calendar' ) );
		}
	}

	/**
	 * Adds custom calendar columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function calendar_columns( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;

			if ( 'title' === $key ) {
				$new_columns['raul_rocha_calendar_calendar_layout']    = __( 'Layout', 'raul-rocha-calendar' );
				$new_columns['raul_rocha_calendar_calendar_limit']     = __( 'Limit', 'raul-rocha-calendar' );
				$new_columns['raul_rocha_calendar_calendar_shortcode'] = __( 'Shortcode', 'raul-rocha-calendar' );
			}
		}

		return $new_columns;
	}

	/**
	 * Renders custom calendar column content.
	 */
	public function render_calendar_column( string $column, int $post_id ): void {
		if ( 'raul_rocha_calendar_calendar_layout' === $column ) {
			$layout = raul_rocha_calendar_sanitize_select( (string) get_post_meta( $post_id, '_raul_rocha_calendar_calendar_layout', true ), raul_rocha_calendar_get_calendar_layouts(), 'list' );
			echo esc_html( raul_rocha_calendar_get_calendar_layouts()[ $layout ] );
			return;
		}

		if ( 'raul_rocha_calendar_calendar_limit' === $column ) {
			$limit = absint( get_post_meta( $post_id, '_raul_rocha_calendar_calendar_limit', true ) );
			echo esc_html( (string) ( $limit > 0 ? $limit : 10 ) );
			return;
		}

		if ( 'raul_rocha_calendar_calendar_shortcode' === $column ) {
			echo esc_html( RaulRochaCalendar_Calendar_Renderer::get_shortcode( $post_id ) );
		}
	}
}
