<?php
/**
 * Booking Dashboard Export Manager
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Dashboard_Export' ) ) {

	class Zeventra_EB_Booking_Dashboard_Export {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'admin_post_zozo_dashboard_export',
				array(
					$this,
					'handle_admin_post_export',
				)
			);
		}

		/**
		 * Handle export via admin-post.php (preferred).
		 *
		 * @return void
		 */
		public function handle_admin_post_export() {

			$this->process_export_request();
		}

		/**
		 * Shared export request processor.
		 *
		 * @return void
		 */
		private function process_export_request() {

			$nonce = '';

			if ( isset( $_REQUEST['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}

			if ( ! $nonce || ! wp_verify_nonce( $nonce, 'zozo_export_bookings' ) ) {
				wp_die(
					esc_html__( 'Invalid export security token.', 'zeventra' ),
					esc_html__( 'Export failed', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die(
					esc_html__( 'You do not have sufficient permissions to export booking data.', 'zeventra' ),
					esc_html__( 'Export failed', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			$type = '';

			if ( isset( $_REQUEST['export_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$type = sanitize_key( wp_unslash( $_REQUEST['export_type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}

			switch ( $type ) {

				case 'bookings':
					$this->export_bookings_csv();
					break;

				case 'revenue':
					$this->export_revenue_csv();
					break;

				case 'checkins':
					$this->export_checkins_csv();
					break;

				default:
					wp_die(
						esc_html__( 'Unknown export type.', 'zeventra' ),
						esc_html__( 'Export failed', 'zeventra' ),
						array( 'response' => 400 )
					);
			}
		}

		/**
		 * Event ID from request (0 = all events).
		 *
		 * @return int
		 */
		private function get_request_event_id() {

			if ( ! isset( $_REQUEST['event_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return 0;
			}

			return absint( wp_unslash( $_REQUEST['event_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Send CSV download headers.
		 *
		 * @param string $file_name Filename.
		 * @return void
		 */
		private function send_csv_headers( $file_name ) {

			while ( ob_get_level() > 0 ) {
				ob_end_clean();
			}

			nocache_headers();

			header( 'Content-Type: text/csv; charset=utf-8' );
			header(
				'Content-Disposition: attachment; filename="' .
				sanitize_file_name( $file_name ) .
				'"'
			);
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );
		}

		/**
		 * Write one CSV row (PHP 8.4-safe escape default).
		 *
		 * @param resource $output Output stream.
		 * @param array    $row    Row values.
		 * @return void
		 */
		private function write_csv_row( $output, array $row ) {

			fputcsv( $output, $row, ',', '"', '\\' );
		}

		/**
		 * Export bookings.
		 *
		 * @return void
		 */
		private function export_bookings_csv() {

			$this->send_csv_headers(
				'bookings-report-' . gmdate( 'Y-m-d' ) . '.csv'
			);

			$output = fopen( 'php://output', 'w' );

			if ( false === $output ) {
				wp_die( esc_html__( 'Unable to open export stream.', 'zeventra' ) );
			}

			// UTF-8 BOM for Excel.
			fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

			$this->write_csv_row(
				$output,
				array(
					'Booking ID',
					'Reference',
					'Customer',
					'Email',
					'Event',
					'Tickets',
					'Amount',
					'Payment Status',
					'Booking Status',
					'Date',
				)
			);

			$event_id = $this->get_request_event_id();

			$args = array(
				'post_type'      => 'zozo_booking',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			);

			if ( $event_id ) {
				$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_zozo_event_id',
						'value' => $event_id,
					),
				);
			}

			$bookings = get_posts( $args );

			foreach ( $bookings as $booking ) {

				$booking_event_id = absint(
					get_post_meta(
						$booking->ID,
						'_zozo_event_id',
						true
					)
				);

				$this->write_csv_row(
					$output,
					array(
						$booking->ID,
						get_post_meta( $booking->ID, '_zozo_booking_reference', true ),
						get_post_meta( $booking->ID, '_zozo_customer_name', true ),
						get_post_meta( $booking->ID, '_zozo_customer_email', true ),
						zozo_eb_get_plain_post_title( $booking_event_id ),
						get_post_meta( $booking->ID, '_zozo_ticket_qty', true ),
						get_post_meta( $booking->ID, '_zozo_payment_amount', true ),
						get_post_meta( $booking->ID, '_zozo_payment_status', true ),
						$booking->post_status,
						$booking->post_date,
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $output );
			exit;
		}

		/**
		 * Export revenue (paid bookings only).
		 *
		 * @return void
		 */
		private function export_revenue_csv() {

			$this->send_csv_headers(
				'revenue-report-' . gmdate( 'Y-m-d' ) . '.csv'
			);

			$output = fopen( 'php://output', 'w' );

			if ( false === $output ) {
				wp_die( esc_html__( 'Unable to open export stream.', 'zeventra' ) );
			}

			fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

			$this->write_csv_row(
				$output,
				array(
					'Booking ID',
					'Reference',
					'Amount',
					'Currency',
					'Transaction ID',
					'Paid Date',
				)
			);

			$event_id = $this->get_request_event_id();

			$meta_query = array(
				array(
					'key'   => '_zozo_payment_status',
					'value' => 'paid',
				),
			);

			if ( $event_id ) {
				$meta_query[] = array(
					'key'   => '_zozo_event_id',
					'value' => $event_id,
				);
			}

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
					'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);

			foreach ( $bookings as $booking_id ) {

				$this->write_csv_row(
					$output,
					array(
						$booking_id,
						get_post_meta( $booking_id, '_zozo_booking_reference', true ),
						get_post_meta( $booking_id, '_zozo_payment_amount', true ),
						get_post_meta( $booking_id, '_zozo_payment_currency', true ),
						get_post_meta( $booking_id, '_zozo_transaction_id', true ),
						get_post_meta( $booking_id, '_zozo_paid_date', true ),
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $output );
			exit;
		}

		/**
		 * Export check-ins.
		 *
		 * @return void
		 */
		private function export_checkins_csv() {

			$this->send_csv_headers(
				'checkin-report-' . gmdate( 'Y-m-d' ) . '.csv'
			);

			$output = fopen( 'php://output', 'w' );

			if ( false === $output ) {
				wp_die( esc_html__( 'Unable to open export stream.', 'zeventra' ) );
			}

			fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

			$this->write_csv_row(
				$output,
				array(
					'Booking ID',
					'Reference',
					'Customer',
					'Event',
					'Check-In Date',
				)
			);

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => 'any',
					'posts_per_page' => -1,
				)
			);

			foreach ( $bookings as $booking ) {

				$booking_event_id = absint(
					get_post_meta(
						$booking->ID,
						'_zozo_event_id',
						true
					)
				);

				$this->write_csv_row(
					$output,
					array(
						$booking->ID,
						get_post_meta( $booking->ID, '_zozo_booking_reference', true ),
						get_post_meta( $booking->ID, '_zozo_customer_name', true ),
						zozo_eb_get_plain_post_title( $booking_event_id ),
						get_post_meta( $booking->ID, '_zozo_checked_in_at', true ),
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $output );
			exit;
		}

		/**
		 * Export button URL (admin-post download).
		 *
		 * @param string $type     Export type: bookings|revenue|checkins.
		 * @param int    $event_id Event ID (0 = all).
		 * @return string
		 */
		public static function get_export_url( $type, $event_id = 0 ) {

			$url = add_query_arg(
				array(
					'action'      => 'zozo_dashboard_export',
					'export_type' => sanitize_key( $type ),
					'event_id'    => absint( $event_id ),
				),
				admin_url( 'admin-post.php' )
			);

			return wp_nonce_url(
				$url,
				'zozo_export_bookings'
			);
		}
	}

	new Zeventra_EB_Booking_Dashboard_Export();
}
