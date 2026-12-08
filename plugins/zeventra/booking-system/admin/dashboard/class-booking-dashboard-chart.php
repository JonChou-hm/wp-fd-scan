<?php
/**
 * Dashboard Chart Data
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Dashboard_Chart' ) ) {

	class Zeventra_EB_Booking_Dashboard_Chart {

		/**
		 * Revenue chart data.
		 *
		 * @return array
		 */
		public static function get_revenue_chart_data() {

			if (
				! class_exists(
					'Zeventra_EB_Booking_Dashboard_Stats'
				)
			) {
				return array(
					'labels' => array(),
					'data'   => array(),
				);
			}

			$monthly =
				Zeventra_EB_Booking_Dashboard_Stats::get_monthly_revenue();

			return array(
				'labels' => array_keys(
					$monthly
				),
				'data'   => array_values(
					$monthly
				),
			);
		}

		/**
		 * Booking trend chart.
		 *
		 * @return array
		 */
		public static function get_booking_trend_data() {

			if (
				! class_exists(
					'Zeventra_EB_Booking_Dashboard_Stats'
				)
			) {
				return array(
					'labels' => array(),
					'data'   => array(),
				);
			}

			$monthly =
				Zeventra_EB_Booking_Dashboard_Stats::get_monthly_bookings();

			return array(
				'labels' => array_keys(
					$monthly
				),
				'data'   => array_values(
					$monthly
				),
			);
		}

		/**
		 * Check-in chart.
		 *
		 * @return array
		 */
		public static function get_checkin_chart_data() {

			$total =
				Zeventra_EB_Booking_Dashboard_Stats::get_total_bookings();

			$checked =
				Zeventra_EB_Booking_Dashboard_Stats::get_total_checkins();

			$remaining =
				max(
					0,
					$total - $checked
				);

			return array(
				'labels' => array(
					__( 'Checked In', 'zeventra' ),
					__( 'Not Checked In', 'zeventra' ),
				),
				'data' => array(
					$checked,
					$remaining,
				),
			);
		}

		/**
		 * Top events chart.
		 *
		 * @return array
		 */
		public static function get_top_events_chart_data() {

			if (
				! class_exists(
					'Zeventra_EB_Booking_Dashboard_Stats'
				)
			) {
				return array(
					'labels' => array(),
					'data'   => array(),
				);
			}

			$events =
				Zeventra_EB_Booking_Dashboard_Stats::get_top_events(
					10
				);

			$labels = array();
			$data   = array();

			foreach ( $events as $event ) {

				$labels[] = isset( $event['title'] )
					? $event['title']
					: Zeventra_EB_Booking_Dashboard_Stats::get_event_display_title(
						$event['event_id']
					);

				$data[] =
					(int) $event['bookings'];
			}

			return array(
				'labels' => $labels,
				'data'   => $data,
			);
		}
	}

}
