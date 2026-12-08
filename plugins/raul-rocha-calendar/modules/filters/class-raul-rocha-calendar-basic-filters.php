<?php
/**
 * Basic front-end filters.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitizes, renders options for, and applies basic event filters.
 */
class RaulRochaCalendar_Basic_Filters {
	public const FIELD_CALENDAR = 'rrcal_filter_calendar';
	public const FIELD_KEYWORD  = 'rrcal_keyword';
	public const FIELD_CATEGORY = 'rrcal_category';
	public const FIELD_TYPE     = 'rrcal_type';
	public const FIELD_PERIOD   = 'rrcal_period';

	/**
	 * Returns active filters from the current request.
	 *
	 * @param int                  $calendar_id Calendar ID.
	 * @param array<string, mixed> $settings Calendar settings.
	 * @return array<string, mixed>
	 */
	public function get_active_filters( int $calendar_id, array $settings ): array {
		$filters          = $this->get_default_filters();
		$request          = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only calendar filters.
		$request_calendar = absint( $request[ self::FIELD_CALENDAR ] ?? 0 );

		if ( $request_calendar > 0 && $request_calendar !== $calendar_id ) {
			return $filters;
		}

		$filters['keyword'] = sanitize_text_field( (string) ( $request[ self::FIELD_KEYWORD ] ?? '' ) );

		$category_id            = absint( $request[ self::FIELD_CATEGORY ] ?? 0 );
		$filters['category_id'] = $this->sanitize_category_filter( $category_id, $settings );

		$type            = sanitize_key( (string) ( $request[ self::FIELD_TYPE ] ?? '' ) );
		$filters['type'] = raul_rocha_calendar_sanitize_select( $type, raul_rocha_calendar_get_event_types(), '' );

		$period            = sanitize_key( (string) ( $request[ self::FIELD_PERIOD ] ?? '' ) );
		$filters['period'] = raul_rocha_calendar_sanitize_select( $period, $this->get_period_options(), '' );

		return $filters;
	}

	/**
	 * Returns data needed by the filters template.
	 *
	 * @param array<string, mixed> $settings Calendar settings.
	 * @return array<string, mixed>
	 */
	public function get_filter_options( array $settings ): array {
		return array(
			'field_names'          => $this->get_field_names(),
			'categories'           => $this->get_category_terms( $settings ),
			'types'                => raul_rocha_calendar_get_event_types(),
			'periods'              => $this->get_period_options(),
			'preserved_query_args' => $this->get_preserved_query_args(),
		);
	}

	/**
	 * Applies active filters to event query args.
	 *
	 * @param array<string, mixed> $query_args Existing query args.
	 * @param array<string, mixed> $filters Active filters.
	 * @param array<string, mixed> $settings Calendar settings.
	 * @return array<string, mixed>
	 */
	public function apply_to_query_args( array $query_args, array $filters, array $settings ): array {
		if ( ! empty( $filters['keyword'] ) ) {
			$query_args['keyword'] = (string) $filters['keyword'];
		}

		$category_id = absint( $filters['category_id'] ?? 0 );

		if ( $category_id > 0 ) {
			$configured_categories      = array_values( array_filter( array_map( 'absint', (array) ( $settings['category_ids'] ?? array() ) ) ) );
			$query_args['category_ids'] = empty( $configured_categories ) || in_array( $category_id, $configured_categories, true ) ? array( $category_id ) : array( 0 );
		}

		if ( ! empty( $filters['type'] ) ) {
			$query_args['event_type'] = (string) $filters['type'];
		}

		$date_range = $this->get_period_date_range( (string) ( $filters['period'] ?? '' ) );

		if ( '' !== $date_range['date_from'] ) {
			$query_args['date_from'] = $date_range['date_from'];
		}

		if ( '' !== $date_range['date_to'] ) {
			$query_args['date_to'] = $date_range['date_to'];
		}

		return $query_args;
	}

	/**
	 * Returns filter field names.
	 *
	 * @return array<string, string>
	 */
	public function get_field_names(): array {
		return array(
			'calendar' => self::FIELD_CALENDAR,
			'keyword'  => self::FIELD_KEYWORD,
			'category' => self::FIELD_CATEGORY,
			'type'     => self::FIELD_TYPE,
			'period'   => self::FIELD_PERIOD,
		);
	}

	/**
	 * Returns default filters.
	 *
	 * @return array<string, mixed>
	 */
	private function get_default_filters(): array {
		return array(
			'keyword'     => '',
			'category_id' => 0,
			'type'        => '',
			'period'      => '',
		);
	}

	/**
	 * Returns allowed period filters.
	 *
	 * @return array<string, string>
	 */
	private function get_period_options(): array {
		return array(
			''           => __( 'Any period', 'raul-rocha-calendar' ),
			'today'      => __( 'Today', 'raul-rocha-calendar' ),
			'this_week'  => __( 'This week', 'raul-rocha-calendar' ),
			'this_month' => __( 'This month', 'raul-rocha-calendar' ),
			'upcoming'   => __( 'Upcoming', 'raul-rocha-calendar' ),
		);
	}

	/**
	 * Sanitizes a category filter against available terms and calendar settings.
	 *
	 * @param int                  $category_id Raw category ID.
	 * @param array<string, mixed> $settings Calendar settings.
	 */
	private function sanitize_category_filter( int $category_id, array $settings ): int {
		if ( $category_id <= 0 || ! term_exists( $category_id, RaulRochaCalendar_Events_CPT::TAX_CATEGORY ) ) {
			return 0;
		}

		$configured_categories = array_values( array_filter( array_map( 'absint', (array) ( $settings['category_ids'] ?? array() ) ) ) );

		if ( ! empty( $configured_categories ) && ! in_array( $category_id, $configured_categories, true ) ) {
			return 0;
		}

		return $category_id;
	}

	/**
	 * Returns categories available in the filter.
	 *
	 * @param array<string, mixed> $settings Calendar settings.
	 * @return WP_Term[]
	 */
	private function get_category_terms( array $settings ): array {
		$category_ids = array_values( array_filter( array_map( 'absint', (array) ( $settings['category_ids'] ?? array() ) ) ) );
		$args         = array(
			'taxonomy'   => RaulRochaCalendar_Events_CPT::TAX_CATEGORY,
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( ! empty( $category_ids ) ) {
			$args['include'] = $category_ids;
		}

		$terms = get_terms( $args );

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		return $terms;
	}

	/**
	 * Returns non-RaulRochaCalendar query args to preserve in the GET form.
	 *
	 * @return array<string, string>
	 */
	private function get_preserved_query_args(): array {
		$request     = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only calendar filters.
		$field_names = array_values( $this->get_field_names() );
		$preserved   = array();

		foreach ( $request as $key => $value ) {
			$key = sanitize_key( (string) $key );

			if ( '' === $key || in_array( $key, $field_names, true ) || is_array( $value ) ) {
				continue;
			}

			$preserved[ $key ] = sanitize_text_field( (string) $value );
		}

		return $preserved;
	}

	/**
	 * Returns date bounds for a period filter.
	 *
	 * @return array{date_from: string, date_to: string}
	 */
	private function get_period_date_range( string $period ): array {
		$now   = current_datetime();
		$today = $now->format( 'Y-m-d' );

		if ( 'today' === $period ) {
			return array(
				'date_from' => $today,
				'date_to'   => $today,
			);
		}

		if ( 'this_week' === $period ) {
			$day_of_week      = (int) $now->format( 'w' );
			$start_of_week    = (int) get_option( 'start_of_week', 0 );
			$days_since_start = ( $day_of_week - $start_of_week + 7 ) % 7;
			$week_start       = $now->setTime( 0, 0 )->modify( '-' . $days_since_start . ' days' );
			$week_end         = $week_start->modify( '+6 days' );

			return array(
				'date_from' => $week_start->format( 'Y-m-d' ),
				'date_to'   => $week_end->format( 'Y-m-d' ),
			);
		}

		if ( 'this_month' === $period ) {
			return array(
				'date_from' => $now->format( 'Y-m-01' ),
				'date_to'   => $now->format( 'Y-m-t' ),
			);
		}

		if ( 'upcoming' === $period ) {
			return array(
				'date_from' => $today,
				'date_to'   => '',
			);
		}

		return array(
			'date_from' => '',
			'date_to'   => '',
		);
	}
}
