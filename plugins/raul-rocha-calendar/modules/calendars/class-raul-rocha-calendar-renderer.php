<?php
/**
 * Calendar renderer.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides calendar configuration data and shortcode shell rendering.
 */
class RaulRochaCalendar_Calendar_Renderer {
	/**
	 * Returns the official shortcode for a saved calendar.
	 */
	public static function get_shortcode( int $calendar_id ): string {
		if ( $calendar_id <= 0 ) {
			return '';
		}

		return sprintf( '[raul_rocha_calendar id="%d"]', $calendar_id );
	}

	/**
	 * Returns normalized calendar settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_calendar_settings( int $calendar_id ): array {
		$calendar = get_post( $calendar_id );

		if ( ! $calendar instanceof WP_Post || RaulRochaCalendar_Calendars_CPT::POST_TYPE !== $calendar->post_type ) {
			return array();
		}

		$layout     = raul_rocha_calendar_sanitize_select( (string) get_post_meta( $calendar_id, '_raul_rocha_calendar_calendar_layout', true ), raul_rocha_calendar_get_calendar_layouts(), 'list' );
		$order      = raul_rocha_calendar_sanitize_select( strtoupper( (string) get_post_meta( $calendar_id, '_raul_rocha_calendar_calendar_order', true ) ), raul_rocha_calendar_get_calendar_orders(), 'ASC' );
		$card_style = raul_rocha_calendar_sanitize_select( (string) get_post_meta( $calendar_id, '_raul_rocha_calendar_calendar_card_style', true ), raul_rocha_calendar_get_calendar_card_styles(), 'default' );
		$limit      = absint( get_post_meta( $calendar_id, '_raul_rocha_calendar_calendar_limit', true ) );

		$settings = array(
			'id'           => $calendar_id,
			'title'        => get_the_title( $calendar ),
			'shortcode'    => self::get_shortcode( $calendar_id ),
			'layout'       => $layout,
			'limit'        => $limit > 0 ? $limit : 10,
			'show_filters' => '1' === get_post_meta( $calendar_id, '_raul_rocha_calendar_calendar_show_filters', true ),
			'show_past'    => '1' === get_post_meta( $calendar_id, '_raul_rocha_calendar_calendar_show_past', true ),
			'category_ids' => $this->get_id_list_meta( $calendar_id, '_raul_rocha_calendar_calendar_category_ids' ),
			'tag_ids'      => $this->get_id_list_meta( $calendar_id, '_raul_rocha_calendar_calendar_tag_ids' ),
			'order'        => $order,
			'card_style'   => $card_style,
		);

		/**
		 * Filters normalized calendar settings.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $settings    Calendar settings.
		 * @param int                  $calendar_id Calendar post ID.
		 */
		return (array) apply_filters( 'raul_rocha_calendar_settings', $settings, $calendar_id );
	}

	/**
	 * Renders the shortcode calendar shell.
	 *
	 * Renders the configured calendar layout.
	 *
	 * @param array<string, mixed> $settings Calendar settings.
	 * @param array<int, array<string, mixed>> $events Normalized events.
	 * @param array<string, mixed>             $filters Active filters.
	 * @param array<string, mixed>             $filter_options Filter options.
	 */
	public function render_shortcode_calendar( array $settings, array $events, array $filters = array(), array $filter_options = array() ): string {
		$layout             = raul_rocha_calendar_sanitize_select( (string) ( $settings['layout'] ?? 'list' ), raul_rocha_calendar_get_calendar_layouts(), 'list' );
		$template_variables = array(
			'raul_rocha_calendar_settings'       => $settings,
			'raul_rocha_calendar_events'         => $events,
			'raul_rocha_calendar_filters'        => $filters,
			'raul_rocha_calendar_filter_options' => $filter_options,
		);

		if ( 'list' === $layout ) {
			return $this->render_template(
				'layouts/list.php',
				$template_variables
			);
		}

		if ( 'grid' === $layout ) {
			return $this->render_template(
				'layouts/grid.php',
				$template_variables
			);
		}

		/**
		 * Filters the template name used for a calendar layout.
		 *
		 * @since 1.0.0
		 *
		 * @param string               $template Template name relative to the templates directory.
		 * @param string               $layout   Layout slug.
		 * @param array<string, mixed> $settings Calendar settings.
		 */
		$template = (string) apply_filters( 'raul_rocha_calendar_layout_template', '', $layout, $settings );

		return '' !== $template ? $this->render_template( $template, $template_variables ) : '';
	}

	/**
	 * Renders a template file from the plugin templates directory.
	 *
	 * @param string               $template Relative template path.
	 * @param array<string, mixed> $variables Template variables.
	 */
	private function render_template( string $template, array $variables = array() ): string {
		$template_path = RAUL_ROCHA_CALENDAR_PATH . 'templates/' . ltrim( $template, '/\\' );

		/**
		 * Filters a resolved RaulRochaCalendar template path.
		 *
		 * @since 1.0.0
		 *
		 * @param string $template_path Resolved template path.
		 * @param string $template      Relative template name.
		 */
		$template_path = (string) apply_filters( 'raul_rocha_calendar_template_path', $template_path, $template );

		if ( ! is_readable( $template_path ) ) {
			return '';
		}

		$raul_rocha_calendar_settings       = isset( $variables['raul_rocha_calendar_settings'] ) && is_array( $variables['raul_rocha_calendar_settings'] ) ? $variables['raul_rocha_calendar_settings'] : array();
		$raul_rocha_calendar_events         = isset( $variables['raul_rocha_calendar_events'] ) && is_array( $variables['raul_rocha_calendar_events'] ) ? $variables['raul_rocha_calendar_events'] : array();
		$raul_rocha_calendar_filters        = isset( $variables['raul_rocha_calendar_filters'] ) && is_array( $variables['raul_rocha_calendar_filters'] ) ? $variables['raul_rocha_calendar_filters'] : array();
		$raul_rocha_calendar_filter_options = isset( $variables['raul_rocha_calendar_filter_options'] ) && is_array( $variables['raul_rocha_calendar_filter_options'] ) ? $variables['raul_rocha_calendar_filter_options'] : array();

		ob_start();
		include $template_path;

		return (string) ob_get_clean();
	}

	/**
	 * Returns a normalized integer list from post meta.
	 *
	 * @return int[]
	 */
	private function get_id_list_meta( int $post_id, string $meta_key ): array {
		$value = get_post_meta( $post_id, $meta_key, true );

		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}
}
