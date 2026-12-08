<?php
/**
 * Booking Dashboard Statistics
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Dashboard_Stats' ) ) {

	class Zeventra_EB_Booking_Dashboard_Stats {

		/**
		 * Total revenue.
		 *
		 * @return float
		 */
		public static function get_total_revenue($event_id = 0) {

			$total = 0;

			$args = array(
				'post_type'      => 'zozo_booking',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			);

			if ( $event_id ) {

				$args['meta_query'] = array(
					array(
						'key'   => '_zozo_event_id',
						'value' => $event_id,
					),
				);

			}

			$bookings = get_posts( $args );

			foreach ( $bookings as $booking_id ) {

				$status = get_post_meta(
					$booking_id,
					'_zozo_payment_status',
					true
				);

				if ( ! in_array( $status, array( 'paid', 'partially_refunded' ), true ) ) {
					continue;
				}

				$amount = class_exists( 'Zeventra_EB_Booking_Payment' )
					? Zeventra_EB_Booking_Payment::get_revenue_amount( $booking_id )
					: (float) get_post_meta(
						$booking_id,
						'_zozo_payment_amount',
						true
					);

				if ( $amount <= 0 ) {
					continue;
				}

				$booking_currency = get_post_meta(
					$booking_id,
					'_zozo_payment_currency',
					true
				);

				$zozo_global_opts = get_option(
					'zozo_eventcalendar',
					array()
				);

				$dashboard_currency = ! empty(
					$zozo_global_opts['dashboard_currency']
				)
					? $zozo_global_opts['dashboard_currency']
					: 'USD';

				$amount = Zeventra_EB_Booking_Functions::convert_amount(
					$amount,
					$booking_currency,
					$dashboard_currency
				);

				$total += $amount;
			}

			return (float) $total;
		}

		/**
		 * Total bookings.
		 *
		 * @return int
		 */
		public static function get_total_bookings($event_id = 0) {

			$args = array(
				'post_type'      => 'zozo_booking',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			);

			if ( $event_id ) {

				$args['meta_query'] = array(
					array(
						'key'   => '_zozo_event_id',
						'value' => $event_id,
					),
				);

			}

			return count( get_posts( $args ) );
		}

		/**
		 * Paid bookings.
		 *
		 * @return int
		 */
		public static function get_paid_bookings($event_id = 0) {

			$args = array(
				'post_type'      => 'zozo_booking',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => '_zozo_payment_status',
						'value' => 'paid',
					),
				),
			);

			if ( $event_id ) {

				$args['meta_query'][] = array(
					'key'   => '_zozo_event_id',
					'value' => $event_id,
				);

			}

			return count( get_posts( $args ) );
		}

		/**
		 * Refunded bookings.
		 *
		 * @return int
		 */
		public static function get_refunded_bookings( $event_id = 0) {

			$args = array(
				'post_type'      => 'zozo_booking',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => '_zozo_payment_status',
						'value' => 'refunded',
					),
				),
			);

			if ( $event_id ) {

				$args['meta_query'][] = array(
					'key'   => '_zozo_event_id',
					'value' => $event_id,
				);

			}

			return count( get_posts( $args ) );
		}

		/**
		 * Monthly revenue.
		 *
		 * @return array
		 */
		public static function get_monthly_revenue() {

			$data = array();

			for ( $i = 11; $i >= 0; $i-- ) {

				$month = gmdate(
					'Y-m',
					strtotime(
						'-' . $i . ' months'
					)
				);

				$data[ $month ] = 0;
			}

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'posts_per_page' => -1,
                    'post_status'    => 'any',
					'fields'         => 'ids',
				)
			);

			foreach ( $bookings as $booking_id ) {

				$status = get_post_meta(
					$booking_id,
					'_zozo_payment_status',
					true
				);

				if ( ! in_array( $status, array( 'paid', 'partially_refunded' ), true ) ) {
					continue;
				}

				$date = get_post_meta(
					$booking_id,
					'_zozo_paid_date',
					true
				);

				if ( empty( $date ) ) {
					continue;
				}

				$key = gmdate(
					'Y-m',
					strtotime( $date )
				);

				if ( isset( $data[ $key ] ) ) {

					$amount = class_exists( 'Zeventra_EB_Booking_Payment' )
						? Zeventra_EB_Booking_Payment::get_revenue_amount( $booking_id )
						: (float) get_post_meta(
							$booking_id,
							'_zozo_payment_amount',
							true
						);

					if ( $amount <= 0 ) {
						continue;
					}

					$booking_currency = get_post_meta(
						$booking_id,
						'_zozo_payment_currency',
						true
					);

					$zozo_global_opts = get_option(
						'zozo_eventcalendar',
						array()
					);

					$dashboard_currency = ! empty(
						$zozo_global_opts['dashboard_currency']
					)
						? $zozo_global_opts['dashboard_currency']
						: 'USD';

					$amount = Zeventra_EB_Booking_Functions::convert_amount(
						$amount,
						$booking_currency,
						$dashboard_currency
					);

					$data[ $key ] += $amount;
				}
			}

			return $data;
		}

		/**
		 * Monthly bookings.
		 *
		 * @return array
		 */
		public static function get_monthly_bookings() {

			$data = array();

			for ( $i = 11; $i >= 0; $i-- ) {

				$month = gmdate(
					'Y-m',
					strtotime(
						'-' . $i . ' months'
					)
				);

				$data[ $month ] = 0;
			}

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'posts_per_page' => -1,
                    'post_status'    => 'any',
				)
			);

			foreach ( $bookings as $booking ) {

				$key = gmdate(
					'Y-m',
					strtotime(
						$booking->post_date
					)
				);

				if ( isset( $data[ $key ] ) ) {

					++$data[ $key ];
				}
			}

			return $data;
		}

		/**
		 * Resolve a dashboard-safe event display title.
		 *
		 * Uses the event post title when the zozo_event still exists
		 * (any status, including trash). Falls back only when the event
		 * post cannot be loaded.
		 *
		 * @param int|string $event_id Event post ID.
		 * @return string
		 */
		public static function get_event_display_title( $event_id ) {

			$event_id = absint( $event_id );

			if ( ! $event_id ) {
				return __( 'Event unavailable', 'zeventra' );
			}

			$event = get_post( $event_id );

			if ( ! $event || 'zozo_event' !== $event->post_type ) {
				return __( 'Event unavailable', 'zeventra' );
			}

			$title = zozo_eb_get_plain_post_title( $event_id );

			if ( '' === trim( (string) $title ) ) {
				return __( 'Event unavailable', 'zeventra' );
			}

			return $title;
		}

		/**
		 * Top events.
		 *
		 * @param int $limit Limit.
		 *
		 * @return array
		 */
		public static function get_top_events( $limit = 10 ) {

			$limit     = absint( $limit );
			$cache_key = 'zozo_top_events_v2_' . $limit;

			$results = wp_cache_get( $cache_key, 'zozo-event-builder' );

			if ( false !== $results ) {
				return $results;
			}

			$booking_ids = get_posts(
				array(
					'post_type'              => 'zozo_booking',
					'post_status'            => 'any',
					'posts_per_page'         => -1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
				)
			);

			$counts = array();

			foreach ( $booking_ids as $booking_id ) {
				$event_id = absint(
					get_post_meta( $booking_id, '_zozo_event_id', true )
				);

				if ( ! $event_id ) {
					continue;
				}

				if ( ! isset( $counts[ $event_id ] ) ) {
					$counts[ $event_id ] = 0;
				}

				++$counts[ $event_id ];
			}

			arsort( $counts, SORT_NUMERIC );

			$results = array();
			$index   = 0;

			foreach ( $counts as $event_id => $bookings ) {
				if ( $index >= $limit ) {
					break;
				}

				$results[] = array(
					'event_id' => (int) $event_id,
					'title'    => self::get_event_display_title( $event_id ),
					'bookings' => (string) $bookings,
				);

				++$index;
			}

			wp_cache_set( $cache_key, $results, 'zozo-event-builder', HOUR_IN_SECONDS );

			return $results;
		}

		/**
		 * Capacity analytics.
		 *
		 * @return array
		 */
		public static function get_capacity_stats() {

            $events = get_posts(
                array(
                    'post_type'      => 'zozo_event',
                    'post_status'    => 'any',
                    'posts_per_page' => -1,
                    'orderby'        => 'title',
                    'order'          => 'ASC',
                )
            );

			$data = array();

			foreach ( $events as $event ) {

				$capacity = absint(
					get_post_meta(
						$event->ID,
						'_zozo_event_capacity',
						true
					)
				);

				$booked = function_exists(
					'zozo_get_booking_count'
				)
					? zozo_get_booking_count(
						$event->ID
					)
					: 0;

				$percent = 0;

				if ( $capacity > 0 ) {

					$percent = round(
						(
							$booked
							/
							$capacity
						) * 100,
						1
					);
				}

				$data[] = array(
					'event_id' => $event->ID,
					'title'    => $event->post_title,
					'capacity' => $capacity,
					'booked'   => $booked,
					'percent'  => $percent,
				);
			}

			return $data;
		}

		/**
		 * Recent bookings.
		 *
		 * @param int $limit Limit.
		 *
		 * @return array
		 */
		public static function get_recent_bookings(
			$limit = 10
		) {

			return get_posts(
				array(
					'post_type'      => 'zozo_booking',
                    'post_status'    => 'any',
					'posts_per_page' => $limit,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
		}

		/**
		 * Upcoming events.
		 *
		 * @param int $limit Limit.
		 *
		 * @return array
		 */
		public static function get_upcoming_events(
			$limit = 5
		) {

			return get_posts(
				array(
					'post_type'      => 'zozo_event',
					'posts_per_page' => $limit,
					'meta_key'       => '_zozo_start_date',
					'orderby'        => 'meta_value',
					'order'          => 'ASC',
				)
			);
		}

		/**
		 * Dashboard bookings with pagination and filters.
		 *
		 * @param array $args Query arguments.
		 *
		 * @return array
		 */
		public static function get_dashboard_bookings( $args = array() ) {

			$args = wp_parse_args(
				$args,
				array(
					'paged'      => 1,
					'per_page'   => 20,
					'event_id'   => 0,
					'status'     => '',
					'gateway'    => '',
					'search'     => '',
				)
			);

			$query_args = array(
				'post_type'      => 'zozo_booking',
				'post_status'    => 'any',
				'posts_per_page' => absint( $args['per_page'] ),
				'paged'          => absint( $args['paged'] ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			);

			$meta_query = array();

			// Event filter.
			if ( ! empty( $args['event_id'] ) ) {

				$meta_query[] = array(
					'key'   => '_zozo_event_id',
					'value' => absint( $args['event_id'] ),
				);

			}

			// Payment status filter.
			if ( ! empty( $args['status'] ) ) {

				$meta_query[] = array(
					'key'   => '_zozo_payment_status',
					'value' => sanitize_text_field( $args['status'] ),
				);

			}

			// Gateway filter.
			if ( ! empty( $args['gateway'] ) ) {

				$meta_query[] = array(
					'key'   => '_zozo_payment_method',
					'value' => sanitize_text_field( $args['gateway'] ),
				);

			}

			if ( ! empty( $meta_query ) ) {

				$query_args['meta_query'] = $meta_query;

			}

			// Search customer name.
			if ( ! empty( $args['search'] ) ) {

				$query_args['meta_query'][] = array(
					'key'     => '_zozo_customer_name',
					'value'   => sanitize_text_field( $args['search'] ),
					'compare' => 'LIKE',
				);

			}

			$query = new WP_Query( $query_args );

			return array(
				'bookings' => $query->posts,
				'total'    => $query->found_posts,
				'pages'    => $query->max_num_pages,
			);
		}
	}
}
