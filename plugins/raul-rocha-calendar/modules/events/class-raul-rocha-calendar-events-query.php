<?php
/**
 * Event query service.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queries event posts for future renderers.
 */
class RaulRochaCalendar_Events_Query {
	/**
	 * Returns event posts.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return WP_Post[]
	 */
	public function get_events( array $args = array() ): array {
		$defaults = array(
			'limit'        => 10,
			'include_past' => false,
			'category_ids' => array(),
			'tag_ids'      => array(),
			'date_from'    => '',
			'date_to'      => '',
			'keyword'      => '',
			'event_type'   => '',
			'order'        => 'ASC',
			'post_status'  => 'publish',
		);

		$args       = wp_parse_args( $args, $defaults );
		$limit      = (int) $args['limit'];
		$order      = 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC';
		$date_from  = raul_rocha_calendar_sanitize_date( (string) $args['date_from'] );
		$date_to    = raul_rocha_calendar_sanitize_date( (string) $args['date_to'] );
		$keyword    = sanitize_text_field( (string) $args['keyword'] );
		$event_type = raul_rocha_calendar_sanitize_select( sanitize_key( (string) $args['event_type'] ), raul_rocha_calendar_get_event_types(), '' );

		$query_args = array(
			'post_type'           => RaulRochaCalendar_Events_CPT::POST_TYPE,
			'post_status'         => sanitize_key( (string) $args['post_status'] ),
			'posts_per_page'      => $limit > 0 ? $limit : -1,
			'ignore_sticky_posts' => true,
			'meta_key'            => '_raul_rocha_calendar_start_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Event dates use WordPress post meta by design.
			'orderby'             => 'meta_value',
			'meta_type'           => 'DATE',
			'order'               => $order,
			'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Calendar date filters require RaulRochaCalendar post meta.
				array(
					'key'     => '_raul_rocha_calendar_start_date',
					'compare' => 'EXISTS',
				),
			),
		);

		if ( '' !== $keyword ) {
			$query_args['s'] = $keyword;
		}

		if ( ! (bool) $args['include_past'] ) {
			$query_args['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => '_raul_rocha_calendar_start_date',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'key'     => '_raul_rocha_calendar_end_date',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '>=',
					'type'    => 'DATE',
				),
			);
		}

		if ( '' !== $event_type ) {
			$query_args['meta_query'][] = array(
				'key'     => '_raul_rocha_calendar_event_type',
				'value'   => $event_type,
				'compare' => '=',
			);
		}

		if ( '' !== $date_from ) {
			$query_args['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => '_raul_rocha_calendar_start_date',
					'value'   => $date_from,
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'key'     => '_raul_rocha_calendar_end_date',
					'value'   => $date_from,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			);
		}

		if ( '' !== $date_to ) {
			$query_args['meta_query'][] = array(
				'key'     => '_raul_rocha_calendar_start_date',
				'value'   => $date_to,
				'compare' => '<=',
				'type'    => 'DATE',
			);
		}

		$tax_query = $this->build_tax_query( (array) $args['category_ids'], (array) $args['tag_ids'] );

		if ( ! empty( $tax_query ) ) {
			$query_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- User-selected event taxonomy filters.
		}

		/**
		 * Filters the final WordPress query arguments for RaulRochaCalendar events.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $query_args WordPress query arguments.
		 * @param array<string, mixed> $args       Normalized RaulRochaCalendar arguments.
		 */
		$query_args = (array) apply_filters( 'raul_rocha_calendar_event_query_args', $query_args, $args );

		$query = new WP_Query( $query_args );

		return $query->posts;
	}

	/**
	 * Returns normalized event arrays.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_normalized_events( array $args = array() ): array {
		$view_model = new RaulRochaCalendar_Events_View_Model();
		$events     = array();

		foreach ( $this->get_events( $args ) as $event ) {
			$events[] = $view_model->normalize( $event );
		}

		return $events;
	}

	/**
	 * Builds taxonomy query from selected filters.
	 *
	 * @param int[] $category_ids Category term IDs.
	 * @param int[] $tag_ids Tag term IDs.
	 * @return array<int|string, mixed>
	 */
	private function build_tax_query( array $category_ids, array $tag_ids ): array {
		$tax_query    = array();
		$category_ids = array_filter( array_map( 'absint', $category_ids ) );
		$tag_ids      = array_filter( array_map( 'absint', $tag_ids ) );

		if ( ! empty( $category_ids ) ) {
			$tax_query[] = array(
				'taxonomy' => RaulRochaCalendar_Events_CPT::TAX_CATEGORY,
				'field'    => 'term_id',
				'terms'    => $category_ids,
			);
		}

		if ( ! empty( $tag_ids ) ) {
			$tax_query[] = array(
				'taxonomy' => RaulRochaCalendar_Events_CPT::TAX_TAG,
				'field'    => 'term_id',
				'terms'    => $tag_ids,
			);
		}

		if ( count( $tax_query ) > 1 ) {
			$tax_query['relation'] = 'AND';
		}

		return $tax_query;
	}
}
