<?php
/**
 * Booking Analytics Dashboard
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Dashboard' ) ) {

	class Zeventra_EB_Booking_Dashboard {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'admin_menu',
				array(
					$this,
					'register_menu',
				),
				99
			);

			add_action(
				'admin_enqueue_scripts',
				array(
					$this,
					'enqueue_assets',
				)
			);
		}

		/**
		 * Register dashboard menu.
		 *
		 * @return void
		 */
		public function register_menu() {

			add_submenu_page(
				'edit.php?post_type=zozo_booking',
				__( 'Booking Dashboard', 'zeventra' ),
				__( 'Dashboard', 'zeventra' ),
				'manage_options',
				'zozo-booking-dashboard',
				array(
					$this,
					'render_dashboard',
				)
			);
		}

		/**
		 * Load assets.
		 *
		 * @param string $hook Hook.
		 *
		 * @return void
		 */
		public function enqueue_assets(
			$hook
		) {

			if (
				false === strpos(
					$hook,
					'zozo-booking-dashboard'
				)
			) {
				return;
			}

			wp_enqueue_script(
				'chart-js',
				ZEVENTRA_PLUGIN_URL .
				'booking-system/assets/js/chart.js',
				array(),
				'4.4.1',
				true
			);

			wp_enqueue_script(
				'zozo-booking-dashboard',
				ZEVENTRA_PLUGIN_URL .
				'booking-system/admin/dashboard/assets/dashboard.js',
				array(
					'chart-js',
				),
				ZEVENTRA_VERSION,
				true
			);

			wp_enqueue_style(
				'zozo-booking-dashboard',
				ZEVENTRA_PLUGIN_URL .
				'booking-system/admin/dashboard/assets/dashboard.css',
				array(),
				ZEVENTRA_VERSION
			);

			wp_localize_script(
				'zozo-booking-dashboard',
				'zozoDashboard',
				array(
					'monthlyRevenue' =>
						Zeventra_EB_Booking_Dashboard_Stats::get_monthly_revenue(),

					'monthlyBookings' =>
						Zeventra_EB_Booking_Dashboard_Stats::get_monthly_bookings(),
				)
			);
		}

		/**
		 * Dashboard page.
		 *
		 * @return void
		 */
		public function render_dashboard() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'zeventra' ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin dashboard filter parameters.
			$event_id = isset( $_GET['event_id'] )
				? absint( wp_unslash( $_GET['event_id'] ) )
				: 0;

			$total_revenue =
				Zeventra_EB_Booking_Dashboard_Stats::get_total_revenue($event_id);

			$total_bookings =
				Zeventra_EB_Booking_Dashboard_Stats::get_total_bookings($event_id);

			$total_paid =
				Zeventra_EB_Booking_Dashboard_Stats::get_paid_bookings($event_id);

			$refunded =
				Zeventra_EB_Booking_Dashboard_Stats::get_refunded_bookings($event_id);

			$paged = isset( $_GET['paged'] )
			? max( 1, absint( wp_unslash( $_GET['paged'] ) ) )
			: 1;

			$cleanup_notice = isset( $_GET['zozo_cleanup'] )
				? sanitize_key( wp_unslash( $_GET['zozo_cleanup'] ) )
				: '';
			$cleanup_deleted = isset( $_GET['deleted'] )
				? absint( wp_unslash( $_GET['deleted'] ) )
				: 0;
			$cleanup_reason = isset( $_GET['zozo_cleanup_reason'] )
				? sanitize_key( wp_unslash( $_GET['zozo_cleanup_reason'] ) )
				: '';
			// phpcs:enable
			
			if ( 'done' === $cleanup_notice ) :
				$cleanup_notice_class = 'notice-success';
				if ( $cleanup_deleted > 0 ) {
					$cleanup_message = sprintf(
						/* translators: %d: number of deleted bookings. */
						_n(
							'Booking cleanup completed successfully. %d booking deleted.',
							'Booking cleanup completed successfully. %d bookings deleted.',
							$cleanup_deleted,
							'zeventra'
						),
						$cleanup_deleted
					);
				} elseif ( 'no_old' === $cleanup_reason ) {
					$cleanup_message = __(
						'Booking cleanup finished. No bookings are older than the configured cutoff.',
						'zeventra'
					);
				} elseif ( 'no_statuses' === $cleanup_reason ) {
					$cleanup_message = __(
						'Booking cleanup finished. No booking statuses are enabled under Payment Settings → Booking Cleanup, so nothing was deleted.',
						'zeventra'
					);
					$cleanup_notice_class = 'notice-warning';
				} elseif ( 'none_matched' === $cleanup_reason ) {
					$cleanup_message = __(
						'Booking cleanup finished. Older bookings were found, but none matched an enabled cleanup status.',
						'zeventra'
					);
					$cleanup_notice_class = 'notice-warning';
				} elseif ( 'failed' === $cleanup_reason ) {
					$cleanup_message = __(
						'Booking cleanup could not delete one or more eligible bookings. No successful deletions were recorded.',
						'zeventra'
					);
					$cleanup_notice_class = 'notice-error';
				} else {
					$cleanup_message = __(
						'Booking cleanup finished. No bookings were deleted.',
						'zeventra'
					);
				}
				?>
				<div class="notice <?php echo esc_attr( $cleanup_notice_class ); ?> is-dismissible">
					<p>
						<?php echo esc_html( $cleanup_message ); ?>
					</p>
				</div>
			<?php endif; ?>
			<div class="wrap zozo-admin-wrap">
				<div class="zozo-eventbuilder-settings-wrap">
					<div class="zozo-eventbuilder-header-bar">
						<div class="zozo-eventbuilder-header-left">
							<span style="width: 10px; height: 10px; border-radius: 50%; display: inline-block; margin-right: 10px;"></span>
							<h6 class="title">
								<?php esc_html_e( 'Booking Analytics Dashboard', 'zeventra' ); ?>
							</h6>
						</div>
						<div class="zozo-eventbuilder-header-right">
							<div class="nav-quick-options">
								<a class="button button-primary" href="<?php echo esc_url( Zeventra_EB_Booking_Dashboard_Export::get_export_url( 'bookings', $event_id ) ); ?>">
									<?php esc_html_e( 'Export Bookings Report', 'zeventra' ); ?>
								</a>
								<a class="button" href="<?php echo esc_url( Zeventra_EB_Booking_Dashboard_Export::get_export_url( 'revenue', $event_id ) ); ?>">
									<?php esc_html_e( 'Export Revenue', 'zeventra' ); ?>
								</a>
								<button
									type="button"
									class="button button-danger"
									id="zozo-open-cleanup-modal"
								>
									<?php esc_html_e( 'Run Cleanup Now', 'zeventra' ); ?>
								</button>
							</div>
						</div>
					</div>
					<div class="zozo-kpi-grid">
						<div class="zozo-card revenue">
							<h4>
								<?php esc_html_e( 'Total Revenue', 'zeventra' ); ?>
							</h4>
							<div class="value">
								<?php
								echo esc_html(
									Zeventra_EB_Booking_Functions::format_price(
										$total_revenue
									)
								);
								?>
							</div>
						</div>
						<div class="zozo-card bookings">
							<h4>
								<?php esc_html_e(
									'Total Bookings',
									'zeventra'
								); ?>
							</h4>
							<div class="value">
								<?php echo esc_html(
									number_format_i18n(
										$total_bookings
									)
								); ?>
							</div>
						</div>
						<div class="zozo-card checkins">
							<h4>
								<?php esc_html_e(
									'Refunded',
									'zeventra'
								); ?>
							</h4>
							<div class="value">
								<?php echo esc_html(
									$refunded
								); ?>
							</div>
						</div>
						<div class="zozo-card paid">
							<h4>
								<?php esc_html_e(
									'Paid Bookings',
									'zeventra'
								); ?>
							</h4>
							<div class="value">
								<?php echo esc_html(
									number_format_i18n(
										$total_paid
									)
								); ?>
							</div>
						</div>
					</div>
					<div class="zozo-panel">
						<h6>
							<?php esc_html_e(
								'Recent Bookings',
								'zeventra'
							); ?>
						</h6>
						<table class="zozo-table">
							<thead>
								<tr>
									<th>
										<?php esc_html_e(
											'Reference',
											'zeventra'
										); ?>
									</th>
									<th>
										<?php esc_html_e(
											'Customer',
											'zeventra'
										); ?>
									</th>
									<th>
										<?php esc_html_e(
											'Event',
											'zeventra'
										); ?>
									</th>
									<th>
										<?php esc_html_e(
											'Amount',
											'zeventra'
										); ?>
									</th>
									<th>
										<?php esc_html_e(
											'Status',
											'zeventra'
										); ?>
									</th>
								</tr>
							</thead>
							<tbody>
							<?php
								$result = Zeventra_EB_Booking_Dashboard_Stats::get_dashboard_bookings(
										array(
											'per_page' => 10,
											'paged'    => $paged,
											'event_id' => $event_id,
										)
									);

								$recent = $result['bookings'];
								foreach ( $recent as $booking ) :
							?>
								<tr>
									<td>
										<?php
											echo esc_html(
												get_post_meta(
													$booking->ID,
													'_zozo_booking_reference',
													true
												)
											);
										?>
									</td>
									<td>
										<?php
											echo esc_html(
												get_post_meta(
													$booking->ID,
													'_zozo_customer_name',
													true
												)
											);
										?>
									</td>
									<td>
										<?php
											echo esc_html(
												Zeventra_EB_Booking_Dashboard_Stats::get_event_display_title(
													get_post_meta(
														$booking->ID,
														'_zozo_event_id',
														true
													)
												)
											);
										?>
									</td>
									<td>
										<?php
										$dash_original = class_exists( 'Zeventra_EB_Booking_Payment' )
											? Zeventra_EB_Booking_Payment::get_original_payment_amount( $booking->ID )
											: (float) get_post_meta( $booking->ID, '_zozo_payment_amount', true );
										$dash_refunded = class_exists( 'Zeventra_EB_Booking_Payment' )
											? Zeventra_EB_Booking_Payment::get_refunded_amount( $booking->ID )
											: (float) get_post_meta( $booking->ID, '_zozo_refund_amount', true );
										$dash_net = class_exists( 'Zeventra_EB_Booking_Payment' )
											? Zeventra_EB_Booking_Payment::get_net_paid_amount( $booking->ID )
											: max( 0, $dash_original - $dash_refunded );
										$dash_status = (string) get_post_meta(
											$booking->ID,
											'_zozo_payment_status',
											true
										);

										echo esc_html( number_format_i18n( $dash_original, 2 ) );

										if (
											$dash_refunded > 0 ||
											in_array( $dash_status, array( 'refunded', 'partially_refunded' ), true )
										) {
											echo '<br><small>' . esc_html(
												sprintf(
													/* translators: 1: refunded amount, 2: net paid amount */
													__( 'Refunded: %1$s | Net: %2$s', 'zeventra' ),
													number_format_i18n( $dash_refunded, 2 ),
													number_format_i18n( $dash_net, 2 )
												)
											) . '</small>';
										}
										?>
									</td>
									<td>
										<span class="zozo-status">
											<?php
											echo esc_html(
												class_exists( 'Zeventra_EB_Booking_Payment' )
													? Zeventra_EB_Booking_Payment::get_payment_status_label( $dash_status )
													: $dash_status
											);
											?>
										</span>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<div class="zozo-pagination">
							<?php
							$pagination_html = paginate_links(
								array(
									'base'      => esc_url_raw( add_query_arg( 'paged', '%#%' ) ),
									'current'   => absint( $paged ),
									'total'     => absint( $result['pages'] ),
									'prev_text' => '<span class="dashicons dashicons-arrow-left-alt2"></span>',
									'next_text' => '<span class="dashicons dashicons-arrow-right-alt2"></span>',
								)
							);

							/*
							 * paginate_links() returns null/void when total pages is 0 or 1.
							 * Passing that to wp_kses_post() triggers PHP 8.1+ deprecations.
							 */
							if ( is_string( $pagination_html ) && '' !== $pagination_html ) {
								echo wp_kses_post( $pagination_html );
							}
							?>
						</div>
					</div>
					<div class="zozo-row">
						<div class="zozo-panel">
							<h6>
								<?php esc_html_e(
									'Revenue Analytics',
									'zeventra'
								); ?>
							</h2>
							<div class="zozo-chart">
								<canvas id="zozoRevenueChart"></canvas>
							</div>
						</div>
						<div class="zozo-panel">
							<h6>
								<?php esc_html_e(
									'Booking Overview',
									'zeventra'
								); ?>
							</h6>
							<table class="zozo-table">
								<tr>
									<td>
										<?php esc_html_e(
											'Paid Bookings',
											'zeventra'
										); ?>
									</td>
									<td>
										<strong>
											<?php echo esc_html(
												$total_paid
											); ?>
										</strong>
									</td>
								</tr>
								<tr>
									<td>
										<?php esc_html_e(
											'Refunded',
											'zeventra'
										); ?>
									</td>
									<td>
										<strong>
											<?php echo esc_html(
												$refunded
											); ?>
										</strong>
									</td>
								</tr>
								<tr>
									<td>
										<?php esc_html_e(
											'Revenue',
											'zeventra'
										); ?>
									</td>
									<td>
										<strong>
											<?php echo esc_html(
												number_format_i18n(
													$total_revenue,
													2
												)
											); ?>
										</strong>
									</td>
								</tr>
							</table>
						</div>
					</div>
					<div class="zozo-panel">
						<h6>
							<?php esc_html_e(
								'Monthly Booking Trends',
								'zeventra'
							); ?>
						</h6>
						<div class="zozo-chart">
							<canvas id="zozoBookingsChart"></canvas>
						</div>
					</div>
					<div class="zozo-row">
						<div class="zozo-panel">
							<h6>
								<?php esc_html_e(
									'Top Events Ranking',
									'zeventra'
								); ?>
							</h6>
							<table class="zozo-table">
								<thead>
									<tr>
										<th>
											<?php esc_html_e(
												'Event',
												'zeventra'
											); ?>
										</th>
										<th>
											<?php esc_html_e(
												'Bookings',
												'zeventra'
											); ?>
										</th>
									</tr>
								</thead>
								<tbody>
								<?php
								$top_events =
									Zeventra_EB_Booking_Dashboard_Stats::get_top_events();
								foreach (
									$top_events as $event
								) :
								?>
									<tr>
										<td>
											<?php
											echo esc_html(
												isset( $event['title'] )
													? $event['title']
													: Zeventra_EB_Booking_Dashboard_Stats::get_event_display_title(
														$event['event_id']
													)
											);
											?>
										</td>
										<td>
											<?php
											echo esc_html(
												$event['bookings']
											);
											?>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<div class="zozo-panel">
							<h6>
								<?php esc_html_e(
									'Upcoming Events',
									'zeventra'
								); ?>
							</h6>
							<table class="zozo-table">
								<tbody>
								<?php
								$events =
									Zeventra_EB_Booking_Dashboard_Stats::get_upcoming_events();
								foreach (
									$events as $event
								) :
								?>
									<tr>
										<td>
											<strong>
												<?php
												echo esc_html(
													$event->post_title
												);
												?>
											</strong>
											<br>
											<small>
												<?php
												echo esc_html(
													get_post_meta(
														$event->ID,
														'_zozo_start_date',
														true
													)
												);
												?>
											</small>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
					<div class="zozo-panel">
						<h6>
							<?php esc_html_e(
								'Capacity vs Booked',
								'zeventra'
							); ?>
						</h6>
						<?php
						$capacity = Zeventra_EB_Booking_Dashboard_Stats::get_capacity_stats();
						foreach (
							$capacity as $item
						) :
						?>
							<div class="zozo-capacity-row">
								<div class="zozo-capacity-title">
									<strong>
										<?php
										echo esc_html(
											$item['title']
										);
										?>
									</strong>
									<span>
										<?php
										echo esc_html(
											$item['booked']
										);
										?>
										/
										<?php
										echo esc_html(
											$item['capacity']
										);
										?>
									</span>
								</div>
								<div class="zozo-progress">
									<div
										class="zozo-progress-bar"
										style="width:
										<?php
										echo esc_attr(
											min(
												100,
												$item['percent']
											)
										);
										?>%;">
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<!-- Booking Cleanup Confirmation Modal -->
			<div
				id="zozo-cleanup-modal"
				class="zozo-cleanup-modal"
				aria-hidden="true"
			>
				<div
					class="zozo-cleanup-modal-overlay"
					data-close-cleanup-modal="1"
				></div>

				<div
					class="zozo-cleanup-modal-dialog"
					role="dialog"
					aria-modal="true"
					aria-labelledby="zozo-cleanup-modal-title"
				>

					<div class="zozo-cleanup-modal-header">

						<h2 id="zozo-cleanup-modal-title">
							<?php esc_html_e(
								'Clean Up Booking Data',
								'zeventra'
							); ?>
						</h2>

						<button
							type="button"
							class="zozo-cleanup-modal-close"
							aria-label="<?php esc_attr_e(
								'Close',
								'zeventra'
							); ?>"
						>
							&times;
						</button>

					</div>

					<div class="zozo-cleanup-modal-body">

					    <div class="zozo-cleanup-warning">

							<strong>
								<?php esc_html_e(
									'Warning: This action cannot be undone.',
									'zeventra'
								); ?>
							</strong>

							<p>
								<?php esc_html_e(
									'Cleanup will permanently delete eligible booking records that have passed the configured cleanup period, along with their related ticket files, QR files, attendee records and uploaded files.',
									'zeventra'
								); ?>
							</p>

							<p>
								<?php esc_html_e(
									'Events themselves will not be deleted.',
									'zeventra'
								); ?>
							</p>

							<p>
								<?php esc_html_e(
									'Please make sure you have a backup of your website, database, bookings and related files before continuing.',
									'zeventra'
								); ?>
							</p>

						</div>

						<div class="zozo-cleanup-confirmations">

							<label class="zozo-cleanup-confirmation">

								<input
									type="checkbox"
									id="zozo-cleanup-confirm-backup"
									name="zozo_cleanup_backup_confirmed"
									value="1"
									form="zozo-cleanup-form"
								>

								<span>
									<?php esc_html_e(
										'I have backed up my website, database, bookings and related files.',
										'zeventra'
									); ?>
								</span>

							</label>

							<label class="zozo-cleanup-confirmation">

								<input
									type="checkbox"
									id="zozo-cleanup-confirm-delete"
									name="zozo_cleanup_confirmed"
									value="1"
									form="zozo-cleanup-form"
								>

								<span>
									<?php esc_html_e(
										'I understand that the selected booking data and related files will be permanently deleted and cannot be restored from this action.',
										'zeventra'
									); ?>
								</span>

							</label>

						</div>

						<form
							method="post"
							action="<?php echo esc_url(
								admin_url(
									'admin-post.php?action=zozo_run_booking_cleanup'
								)
							); ?>"
							id="zozo-cleanup-form"
						>

							<?php
							wp_nonce_field(
								'zozo_booking_cleanup'
							);
							?>

							<div class="zozo-cleanup-modal-actions">

								<button
									type="button"
									class="button"
									id="zozo-cancel-cleanup"
								>
									<?php esc_html_e(
										'Cancel',
										'zeventra'
									); ?>
								</button>

								<button
									type="submit"
									class="button button-danger"
									id="zozo-confirm-cleanup"
									disabled
								>
									<?php esc_html_e(
										'Delete Permanently',
										'zeventra'
									); ?>
								</button>

							</div>

						</form>

					</div>

				</div>
			</div>
			<?php
		}
	}

	new Zeventra_EB_Booking_Dashboard();
}
