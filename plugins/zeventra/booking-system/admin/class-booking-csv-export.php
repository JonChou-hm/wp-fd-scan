<?php
/**
 * Booking CSV Export
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_CSV_Export' ) ) {

	class Zeventra_EB_Booking_CSV_Export {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'admin_menu',
				array(
					$this,
					'register_export_page',
				)
			);

			add_action(
				'admin_post_zozo_export_bookings',
				array(
					$this,
					'export_bookings_csv',
				)
			);

			add_action(
				'admin_post_zozo_export_attendees',
				array(
					$this,
					'export_attendees_csv',
				)
			);

			add_action(
				'admin_post_zozo_export_revenue',
				array(
					$this,
					'export_revenue_csv',
				)
			);
		}

		/**
		 * Register submenu.
		 *
		 * @return void
		 */
		public function register_export_page() {

			add_submenu_page(
				'edit.php?post_type=zozo_booking',
				esc_html__( 'CSV Export', 'zeventra' ),
				esc_html__( 'CSV Export', 'zeventra' ),
				'manage_options',
				'zozo-booking-export',
				array(
					$this,
					'render_export_page',
				)
			);
		}

		/**
		 * Export page.
		 *
		 * @return void
		 */
		public function render_export_page() {

			?>

			<div class="wrap">

				<h1>
					<?php esc_html_e(
						'Booking Export Tools',
						'zeventra'
					); ?>
				</h1>

				<hr>

				<h2>
					<?php esc_html_e(
						'Bookings',
						'zeventra'
					); ?>
				</h2>

				<p>

					<a
						class="button button-primary"
						href="<?php echo esc_url(
							wp_nonce_url(
								admin_url(
									'admin-post.php?action=zozo_export_bookings'
								),
								'zozo_export_bookings'
							)
						); ?>"
					>

						<?php esc_html_e(
							'Export All Bookings',
							'zeventra'
						); ?>

					</a>

				</p>

				<h2>
					<?php esc_html_e(
						'Attendees',
						'zeventra'
					); ?>
				</h2>

				<p>

					<a
						class="button button-secondary"
						href="<?php echo esc_url(
							wp_nonce_url(
								admin_url(
									'admin-post.php?action=zozo_export_attendees'
								),
								'zozo_export_attendees'
							)
						); ?>"
					>

						<?php esc_html_e(
							'Export Attendees',
							'zeventra'
						); ?>

					</a>

				</p>

				<h2>
					<?php esc_html_e(
						'Revenue Report',
						'zeventra'
					); ?>
				</h2>

				<p>

					<a
						class="button button-secondary"
						href="<?php echo esc_url(
							wp_nonce_url(
								admin_url(
									'admin-post.php?action=zozo_export_revenue'
								),
								'zozo_export_revenue'
							)
						); ?>"
					>

						<?php esc_html_e(
							'Export Revenue Report',
							'zeventra'
						); ?>

					</a>

				</p>

			</div>

			<?php
		}

		/**
		 * CSV headers.
		 *
		 * @param string $filename Filename.
		 *
		 * @return resource
		 */
		private function open_csv( $filename ) {

			nocache_headers();

			header( 'Content-Type: text/csv; charset=utf-8' );
			header(
				'Content-Disposition: attachment; filename="' .
				sanitize_file_name( $filename ) .
				'"'
			);

			$output = fopen(
				'php://output',
				'w'
			);

			fprintf(
				$output,
				chr( 0xEF ) .
				chr( 0xBB ) .
				chr( 0xBF )
			);

			return $output;
		}

		/**
		 * Write one CSV row (PHP 8.4+ safe explicit escape parameter).
		 *
		 * @param resource $output Output stream.
		 * @param array    $row    Row values.
		 * @return void
		 */
		private function write_csv_row( $output, array $row ) {

			fputcsv( $output, $row, ',', '"', '\\' );
		}

		/**
		 * Export all bookings.
		 *
		 * @return void
		 */
		public function export_bookings_csv() {

			check_admin_referer(
				'zozo_export_bookings'
			);

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die(
					esc_html__(
						'Permission denied.',
						'zeventra'
					)
				);
			}

			$output = $this->open_csv(
				'bookings.csv'
			);

			$this->write_csv_row(
				$output,
				array(
					'Booking ID',
					'Reference',
					'Event',
					'Customer',
					'Email',
					'Phone',
					'Tickets',
					'Status',
					'Date',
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

				$this->write_csv_row(
					$output,
					array(
						$booking->ID,
						get_post_meta(
							$booking->ID,
							'_zozo_booking_reference',
							true
						),
						zozo_eb_get_plain_post_title(
							absint(
								get_post_meta(
									$booking->ID,
									'_zozo_event_id',
									true
								)
							)
						),
						get_post_meta(
							$booking->ID,
							'_zozo_customer_name',
							true
						),
						get_post_meta(
							$booking->ID,
							'_zozo_customer_email',
							true
						),
						get_post_meta(
							$booking->ID,
							'_zozo_customer_phone',
							true
						),
						get_post_meta(
							$booking->ID,
							'_zozo_ticket_qty',
							true
						),
						get_post_status(
							$booking->ID
						),
						$booking->post_date,
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://output stream.
			fclose( $output );

			exit;
		}

		/**
		 * Export attendees.
		 *
		 * @return void
		 */
		public function export_attendees_csv() {

			check_admin_referer(
				'zozo_export_attendees'
			);

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die(
					esc_html__(
						'Permission denied.',
						'zeventra'
					)
				);
			}

			$output = $this->open_csv(
				'attendees.csv'
			);

			$this->write_csv_row(
				$output,
				array(
					'Name',
					'Email',
					'Phone',
					'Event',
				)
			);

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => array(
						'confirmed',
					),
					'posts_per_page' => -1,
				)
			);

			foreach ( $bookings as $booking ) {

				$this->write_csv_row(
					$output,
					array(
						get_post_meta(
							$booking->ID,
							'_zozo_customer_name',
							true
						),
						get_post_meta(
							$booking->ID,
							'_zozo_customer_email',
							true
						),
						get_post_meta(
							$booking->ID,
							'_zozo_customer_phone',
							true
						),
						zozo_eb_get_plain_post_title(
							absint(
								get_post_meta(
									$booking->ID,
									'_zozo_event_id',
									true
								)
							)
						),
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://output stream.
			fclose( $output );

			exit;
		}

		/**
		 * Revenue report.
		 *
		 * @return void
		 */
		public function export_revenue_csv() {

			check_admin_referer(
				'zozo_export_revenue'
			);

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die(
					esc_html__(
						'Permission denied.',
						'zeventra'
					)
				);
			}

			$output = $this->open_csv(
				'revenue-report.csv'
			);

			$this->write_csv_row(
				$output,
				array(
					'Booking ID',
					'Event',
					'Amount',
					'Payment Status',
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

				$this->write_csv_row(
					$output,
					array(
						$booking->ID,
						zozo_eb_get_plain_post_title(
							absint(
								get_post_meta(
									$booking->ID,
									'_zozo_event_id',
									true
								)
							)
						),
						get_post_meta(
							$booking->ID,
							'_zozo_payment_amount',
							true
						),
						get_post_meta(
							$booking->ID,
							'_zozo_payment_status',
							true
						),
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://output stream.
			fclose( $output );

			exit;
		}
	}

	new Zeventra_EB_Booking_CSV_Export();
}
