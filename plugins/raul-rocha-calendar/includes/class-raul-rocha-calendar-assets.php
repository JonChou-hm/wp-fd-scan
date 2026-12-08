<?php
/**
 * Asset loading.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and conditionally enqueues RaulRochaCalendar styles.
 */
class RaulRochaCalendar_Assets {
	private const PUBLIC_STYLE   = 'raul_rocha_calendar-public';
	private const ADMIN_STYLE    = 'raul_rocha_calendar-admin';
	private const RTL_STYLE      = 'raul_rocha_calendar-rtl';
	private const FILTERS_SCRIPT = 'raul_rocha_calendar-filters-js';
	private const ADMIN_SCRIPT   = 'raul_rocha_calendar-admin-js';

	/**
	 * Registers front-end styles.
	 */
	public function register_public_assets(): void {
		wp_register_style(
			self::PUBLIC_STYLE,
			RAUL_ROCHA_CALENDAR_URL . 'assets/css/public.css',
			array(),
			RAUL_ROCHA_CALENDAR_VERSION
		);

		wp_register_style(
			self::RTL_STYLE,
			RAUL_ROCHA_CALENDAR_URL . 'assets/css/rtl.css',
			array( self::PUBLIC_STYLE ),
			RAUL_ROCHA_CALENDAR_VERSION
		);

		wp_register_script(
			self::FILTERS_SCRIPT,
			RAUL_ROCHA_CALENDAR_URL . 'assets/js/filters.js',
			array(),
			RAUL_ROCHA_CALENDAR_VERSION,
			true
		);
	}

	/**
	 * Registers admin styles.
	 */
	public function register_admin_assets(): void {
		wp_register_style(
			self::ADMIN_STYLE,
			RAUL_ROCHA_CALENDAR_URL . 'assets/css/admin.css',
			array(),
			RAUL_ROCHA_CALENDAR_VERSION
		);

		wp_register_script(
			self::ADMIN_SCRIPT,
			RAUL_ROCHA_CALENDAR_URL . 'assets/js/admin.js',
			array(),
			RAUL_ROCHA_CALENDAR_VERSION,
			true
		);
	}

	/**
	 * Enqueues front-end styles only when RaulRochaCalendar output is present.
	 */
	public function enqueue_public_assets(): void {
		if ( ! $this->should_load_public_styles() ) {
			return;
		}

		wp_enqueue_style( self::PUBLIC_STYLE );

		if ( is_rtl() ) {
			wp_enqueue_style( self::RTL_STYLE );
		}

		if ( $this->should_load_filter_script() ) {
			wp_enqueue_script( self::FILTERS_SCRIPT );
			wp_localize_script(
				self::FILTERS_SCRIPT,
				'raulRochaCalendarFilters',
				array(
					'submitting' => __( 'Filtering...', 'raul-rocha-calendar' ),
				)
			);
		}
	}

	/**
	 * Enqueues admin styles only on RaulRochaCalendar admin screens.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		unset( $hook_suffix );

		if ( ! $this->is_raul_rocha_calendar_admin_screen() ) {
			return;
		}

		wp_enqueue_style( self::ADMIN_STYLE );
		wp_enqueue_script( self::ADMIN_SCRIPT );
		wp_localize_script(
			self::ADMIN_SCRIPT,
			'raulRochaCalendarAdmin',
			array(
				'copyShortcode' => __( 'Copy shortcode', 'raul-rocha-calendar' ),
				'copied'        => __( 'Copied', 'raul-rocha-calendar' ),
				'copyFailed'    => __( 'Copy failed', 'raul-rocha-calendar' ),
			)
		);
	}

	/**
	 * Determines whether public styles are needed.
	 */
	private function should_load_public_styles(): bool {
		if ( is_singular( RaulRochaCalendar_Events_CPT::POST_TYPE ) ) {
			return true;
		}

		$post = $this->get_current_singular_post();

		return $post instanceof WP_Post && has_shortcode( $post->post_content, 'raul_rocha_calendar' );
	}

	/**
	 * Determines whether the filter enhancement script is needed.
	 */
	private function should_load_filter_script(): bool {
		foreach ( $this->get_current_shortcode_calendar_settings() as $settings ) {
			if ( ! empty( $settings['show_filters'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the current singular post when available.
	 */
	private function get_current_singular_post(): ?WP_Post {
		if ( ! is_singular() ) {
			return null;
		}

		$post = get_post();

		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * Returns RaulRochaCalendar calendar settings referenced by the current post shortcodes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_current_shortcode_calendar_settings(): array {
		$post = $this->get_current_singular_post();

		if ( ! $post instanceof WP_Post || ! has_shortcode( $post->post_content, 'raul_rocha_calendar' ) ) {
			return array();
		}

		$calendar_ids = $this->get_shortcode_calendar_ids( $post->post_content );

		if ( empty( $calendar_ids ) ) {
			return array();
		}

		$renderer = new RaulRochaCalendar_Calendar_Renderer();
		$settings = array();

		foreach ( $calendar_ids as $calendar_id ) {
			$calendar = get_post( $calendar_id );

			if ( ! $calendar instanceof WP_Post || RaulRochaCalendar_Calendars_CPT::POST_TYPE !== $calendar->post_type || 'publish' !== $calendar->post_status ) {
				continue;
			}

			$calendar_settings = $renderer->get_calendar_settings( $calendar_id );

			if ( ! empty( $calendar_settings ) ) {
				$settings[] = $calendar_settings;
			}
		}

		return $settings;
	}

	/**
	 * Extracts calendar IDs from RaulRochaCalendar shortcodes.
	 *
	 * @return int[]
	 */
	private function get_shortcode_calendar_ids( string $content ): array {
		if ( ! preg_match_all( '/\[raul_rocha_calendar\b([^\]]*)\]/', $content, $matches ) ) {
			return array();
		}

		$ids = array();

		foreach ( $matches[1] as $attribute_text ) {
			$attributes = shortcode_parse_atts( $attribute_text );

			if ( ! is_array( $attributes ) ) {
				continue;
			}

			$calendar_id = absint( $attributes['id'] ?? 0 );

			if ( $calendar_id > 0 ) {
				$ids[] = $calendar_id;
			}
		}

		if ( empty( $ids ) ) {
			return array();
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Determines whether the current admin screen belongs to RaulRochaCalendar.
	 */
	private function is_raul_rocha_calendar_admin_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen instanceof WP_Screen ) {
			return false;
		}

		$post_types = array(
			RaulRochaCalendar_Events_CPT::POST_TYPE,
			RaulRochaCalendar_Venues_CPT::POST_TYPE,
			RaulRochaCalendar_Organizers_CPT::POST_TYPE,
			RaulRochaCalendar_Calendars_CPT::POST_TYPE,
		);

		if ( in_array( $screen->post_type, $post_types, true ) ) {
			return true;
		}

		$taxonomies = array(
			RaulRochaCalendar_Events_CPT::TAX_CATEGORY,
			RaulRochaCalendar_Events_CPT::TAX_TAG,
		);

		return in_array( $screen->taxonomy, $taxonomies, true );
	}
}
