<?php
/**
 * Booking Admin Metabox
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Admin_Metabox' ) ) {

	class Zeventra_EB_Booking_Admin_Metabox {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'add_meta_boxes',
				array( $this, 'register_metabox' )
			);

			add_action(
				'save_post_zozo_booking',
				array( $this, 'save_metabox' )
			);

			add_filter(
				'display_post_states',
				array( $this, 'booking_post_states' ),
				10,
				2
			);

			add_action(
				'admin_post_zozo_booking_refund',
				array(
					$this,
					'process_refund'
				)
			);

			add_action(
				'admin_notices',
				array(
					$this,
					'render_refund_admin_notices',
				)
			);

			add_action(
				'wp_ajax_zozo_approve_booking',
				array(
					$this,
					'approve_booking'
				)
			);
		}

		/**
		 * Register metabox.
		 *
		 * @return void
		 */
		public function register_metabox() {

			add_meta_box(
				'zozo-booking-details',
				esc_html__( 'Booking Details', 'zeventra' ),
				array( $this, 'render_metabox' ),
				'zozo_booking',
				'normal',
				'high'
			);

			add_meta_box(
				'zozo-booking-ticket',
				esc_html__(
					'Ticket & QR Code',
					'zeventra'
				),
				array(
					$this,
					'render_ticket_metabox',
				),
				'zozo_booking',
				'side',
				'high'
			);
		}

		public function approve_booking() {

			check_ajax_referer(
				'zozo_booking_admin',
				'nonce'
			);

			$booking_id = isset( $_POST['booking_id'] )
				? absint( wp_unslash( $_POST['booking_id'] ) )
				: 0;

			if ( ! $booking_id ) {

				wp_send_json_error(
					array(
						'message' => 'Invalid booking.'
					)
				);

			}

			if ( ! current_user_can( 'manage_bookings' ) ) {

				wp_send_json_error(
					array(
						'message' => 'Permission denied.'
					)
				);

			}

			if ( ! Zeventra_EB_Booking_Payment::mark_paid(
				$booking_id,
				'MANUAL-' . time()
			) ) {

				wp_send_json_error(
					array(
						'message' => __(
							'Unable to confirm payment right now. Please try again.',
							'zeventra'
						),
					)
				);
			}

			update_post_meta(
				$booking_id,
				'_zozo_booking_status',
				'approved'
			);

			wp_send_json_success();

		}

		/**
		 * Render metabox.
		 *
		 * @param WP_Post $post Post object.
		 *
		 * @return void
		 */
		public function render_metabox( $post ) {

			wp_nonce_field(
				'zozo_booking_admin_nonce',
				'zozo_booking_admin_nonce'
			);

			$event_id = absint(
				get_post_meta(
					$post->ID,
					'_zozo_event_id',
					true
				)
			);

			$customer_name = get_post_meta(
				$post->ID,
				'_zozo_customer_name',
				true
			);

			$customer_email = get_post_meta(
				$post->ID,
				'_zozo_customer_email',
				true
			);

			$customer_phone = get_post_meta(
				$post->ID,
				'_zozo_customer_phone',
				true
			);

			$attendees = array();

			if ( class_exists( 'Zeventra_EB_Attendee_Fields' ) ) {

				$attendees = Zeventra_EB_Attendee_Fields::get_booking_attendees(
					$post->ID
				);

			}

			$ticket_qty = absint(
				get_post_meta(
					$post->ID,
					'_zozo_ticket_qty',
					true
				)
			);

			$payment_status = get_post_meta(
				$post->ID,
				'_zozo_payment_status',
				true
			);

			// Repair hybrid paid+full-refund rows when the booking screen is opened.
			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_fully_refund_locked( $post->ID )
			) {
				Zeventra_EB_Booking_Payment::maybe_restore_full_refund_state( $post->ID );
				$payment_status = Zeventra_EB_Booking_Payment::get_status( $post->ID );
			}

			$reference = get_post_meta(
				$post->ID,
				'_zozo_booking_reference',
				true
			);

			if ( empty( $reference ) ) {

				$reference = Zeventra_EB_Booking_Functions::generate_reference(
					$post->ID
				);
			}

			$status = get_post_status(
				$post->ID
			);

			// Re-read after possible full-refund restore above.
			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_fully_refund_locked( $post->ID )
			) {
				$status = get_post_status( $post->ID );
			}

			$booking_date = get_the_date(
				get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
				$post->ID
			);


			// Meta is stored as a string; PHP 8+ number_format()/number_format_i18n() require int|float.
			$total_amount = (float) get_post_meta(
				$post->ID,
				'_zozo_total_amount',
				true
			);

			$payment_method = get_post_meta(
				$post->ID,
				'_zozo_payment_method',
				true
			);

			$currency = get_post_meta(
				$post->ID,
				'_zozo_currency',
				true
			);

			if ( empty( $currency ) ) {

				$event_id = get_post_meta(
					$post->ID,
					'_zozo_event_id',
					true
				);

				$currency = get_post_meta(
					$event_id,
					'_zozo_currency',
					true
				);

			}

			$symbols = array(
				'USD' => '$',
				'EUR' => '€',
				'GBP' => '£',
				'INR' => '₹',
				'AUD' => 'A$',
				'CAD' => 'C$',
			);

			$symbol = isset( $symbols[ $currency ] )
				? $symbols[ $currency ]
				: '$';

			?>

			<table class="form-table">

				<tr>
					<th>
						<?php esc_html_e(
							'Booking ID',
							'zeventra'
						); ?>
					</th>

					<td>
						<strong>#<?php echo esc_html( $post->ID ); ?></strong>
					</td>
				</tr>

				<tr>
					<th>
						<?php esc_html_e(
							'Booking Reference',
							'zeventra'
						); ?>
					</th>

					<td>
						<input
							type="text"
							readonly
							class="regular-text"
							value="<?php echo esc_attr( $reference ); ?>"
						/>
					</td>
				</tr>

				<tr>
					<th>
						<?php esc_html_e(
							'Event',
							'zeventra'
						); ?>
					</th>

					<td>

						<?php

						if ( $event_id ) {

							$event_title = zozo_eb_get_plain_post_title( $event_id );
							$event_url   = get_edit_post_link( $event_id );

							if ( ! empty( $event_url ) ) {

								printf(
									'<a href="%s">%s</a>',
									esc_url( $event_url ),
									esc_html( $event_title )
								);

							} else {

								echo esc_html( $event_title );
							}
						}

						?>

					</td>
				</tr>

				<tr>
					<th><?php esc_html_e( 'Booked On', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $booking_date ); ?></td>
				</tr>

				<tr>
					<th><?php esc_html_e( 'Payment Method', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $payment_method ); ?></td>
				</tr>

				<?php
				$refunded_amount = class_exists( 'Zeventra_EB_Booking_Payment' )
					? Zeventra_EB_Booking_Payment::get_refunded_amount( $post->ID )
					: (float) get_post_meta( $post->ID, '_zozo_refund_amount', true );
				$net_paid_amount = class_exists( 'Zeventra_EB_Booking_Payment' )
					? Zeventra_EB_Booking_Payment::get_net_paid_amount( $post->ID )
					: max( 0, $total_amount - $refunded_amount );
				?>

				<tr>
					<th><?php esc_html_e( 'Total', 'zeventra' ); ?></th>
					<td>
						<strong>
							<?php
							echo esc_html(
								$symbol .
								number_format_i18n(
									$total_amount,
									2
								)
							);
							?>
						</strong>
					</td>
				</tr>

				<?php if ( $refunded_amount > 0 || in_array( $payment_status, array( 'refunded', 'partially_refunded' ), true ) ) : ?>
				<tr>
					<th><?php esc_html_e( 'Refunded', 'zeventra' ); ?></th>
					<td>
						<?php
						echo esc_html(
							$symbol .
							number_format_i18n(
								$refunded_amount,
								2
							)
						);
						?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Net Paid', 'zeventra' ); ?></th>
					<td>
						<strong>
							<?php
							echo esc_html(
								$symbol .
								number_format_i18n(
									$net_paid_amount,
									2
								)
							);
							?>
						</strong>
					</td>
				</tr>
				<?php endif; ?>

				<tr>
					<th>
						<?php esc_html_e(
							'Customer Name',
							'zeventra'
						); ?>
					</th>

					<td>

						<input
							type="text"
							name="zozo_customer_name"
							class="regular-text"
							value="<?php echo esc_attr( $customer_name ); ?>"
						/>

					</td>
				</tr>

				<tr>
					<th>
						<?php esc_html_e(
							'Customer Email',
							'zeventra'
						); ?>
					</th>

					<td>

						<input
							type="email"
							name="zozo_customer_email"
							class="regular-text"
							value="<?php echo esc_attr( $customer_email ); ?>"
						/>

					</td>
				</tr>

				<tr>
					<th>
						<?php esc_html_e(
							'Customer Phone',
							'zeventra'
						); ?>
					</th>

					<td>

						<input
							type="text"
							name="zozo_customer_phone"
							class="regular-text"
							value="<?php echo esc_attr( $customer_phone ); ?>"
						/>

					</td>
				</tr>

				<?php if ( ! empty( $attendees ) ) : ?>

					<tr>

						<th>

							<?php esc_html_e(
								'Attendee Details',
								'zeventra'
							); ?>

						</th>

						<td>

							<table class="widefat striped">

								<thead>

									<tr>

										<th>#</th>

										<th><?php esc_html_e( 'Name', 'zeventra' ); ?></th>

										<th><?php esc_html_e( 'Email', 'zeventra' ); ?></th>

										<th><?php esc_html_e( 'Phone', 'zeventra' ); ?></th>

										<th><?php esc_html_e( 'Gender', 'zeventra' ); ?></th>

										<th><?php esc_html_e( 'Age', 'zeventra' ); ?></th>

									</tr>

								</thead>

								<tbody>

								<?php foreach ( $attendees as $index => $attendee ) : ?>

								<tr>

									<td><?php echo esc_html( $index + 1 ); ?></td>

									<td>

										<?php
										echo esc_html(
											get_post_meta(
												$attendee->ID,
												'_zozo_attendee_name',
												true
											)
										);
										?>

									</td>

									<td>

										<?php
										echo esc_html(
											get_post_meta(
												$attendee->ID,
												'_zozo_attendee_email',
												true
											)
										);
										?>

									</td>

									<td>

										<?php
										echo esc_html(
											get_post_meta(
												$attendee->ID,
												'_zozo_attendee_phone',
												true
											)
										);
										?>

									</td>

									<td>
										<?php
										echo esc_html(
											get_post_meta(
												$attendee->ID,
												'_zozo_attendee_gender',
												true
											)
										);
										?>
									</td>

									<td>
										<?php
										echo esc_html(
											get_post_meta(
												$attendee->ID,
												'_zozo_attendee_age',
												true
											)
										);
										?>
									</td>

								</tr>

								<?php endforeach; ?>

								</tbody>

							</table>

						</td>

					</tr>

					<?php endif; ?>

				<tr>
					<th>
						<?php esc_html_e(
							'Ticket Quantity',
							'zeventra'
						); ?>
					</th>

					<td>

						<input
							type="number"
							min="1"
							name="zozo_ticket_qty"
							value="<?php echo esc_attr( $ticket_qty ); ?>"
						/>

					</td>
				</tr>

				<tr>
					<th>
						<?php esc_html_e(
							'Booking Status',
							'zeventra'
						); ?>
					</th>

					<td>

						<select
							name="zozo_booking_status"
						>

							<option
								value="pending"
								<?php selected( $status, 'pending' ); ?>
							>
								<?php esc_html_e( 'Pending', 'zeventra' ); ?>
							</option>

							<option
								value="confirmed"
								<?php selected( $status, 'confirmed' ); ?>
							>
								<?php esc_html_e( 'Confirmed', 'zeventra' ); ?>
							</option>

							<option
								value="cancelled"
								<?php selected( $status, 'cancelled' ); ?>
							>
								<?php esc_html_e( 'Cancelled', 'zeventra' ); ?>
							</option>

							<?php if ( 'refunded' === $status ) : ?>
								<option
									value="refunded"
									<?php selected( $status, 'refunded' ); ?>
								>
									<?php esc_html_e( 'Refunded', 'zeventra' ); ?>
								</option>
							<?php endif; ?>

						</select>

					</td>
				</tr>

				<tr>
					<th>
						<?php esc_html_e(
							'Payment Status',
							'zeventra'
						); ?>
					</th>

					<td>

						<?php
						$payment_status_is_partial = ( 'partially_refunded' === $payment_status );
						?>
						<select
							<?php
							// When gateway-synced partial: preserve via hidden; select is display-only.
							echo $payment_status_is_partial ? '' : 'name="zozo_payment_status"';
							?>
							<?php echo $payment_status_is_partial ? 'disabled="disabled"' : ''; ?>
						>

							<option
								value="unpaid"
								<?php selected( $payment_status, 'unpaid' ); ?>
							>
								<?php esc_html_e( 'Unpaid', 'zeventra' ); ?>
							</option>

							<option
								value="paid"
								<?php selected( $payment_status, 'paid' ); ?>
							>
								<?php esc_html_e( 'Paid', 'zeventra' ); ?>
							</option>

							<?php if ( $payment_status_is_partial ) : ?>
							<option
								value="partially_refunded"
								selected="selected"
							>
								<?php esc_html_e( 'Partially Refunded (gateway)', 'zeventra' ); ?>
							</option>
							<?php endif; ?>

							<option
								value="refunded"
								<?php selected( $payment_status, 'refunded' ); ?>
							>
								<?php esc_html_e( 'Refunded', 'zeventra' ); ?>
							</option>

						</select>
						<?php if ( $payment_status_is_partial ) : ?>
							<input
								type="hidden"
								name="zozo_payment_status"
								value="partially_refunded"
							/>
							<p class="description">
								<?php esc_html_e( 'Partial refunds are applied from Stripe/PayPal. Use Refund Remaining for a full remaining refund.', 'zeventra' ); ?>
							</p>
						<?php endif; ?>

					</td>
				</tr>

				<tr>

					<?php
					$gateway = get_post_meta(
						$post->ID,
						'_zozo_payment_method',
						true
					);

					$gateway_label = ucfirst( $gateway );

					if ( empty( $gateway_label ) ) {
						$gateway_label = esc_html__( 'Payment', 'zeventra' );
					}
					?>

					<th>
						<?php
						echo esc_html( $gateway_label ) . ' ' . esc_html__( 'Refund', 'zeventra' );
						?>
					</th>

					<td>

						<?php

						$gateway = get_post_meta(
							$post->ID,
							'_zozo_payment_method',
							true
						);

						$can_refund_gateway = (
							in_array( $gateway, array( 'stripe', 'paypal' ), true ) &&
							in_array( $payment_status, array( 'paid', 'partially_refunded' ), true )
						);

						$remaining_refundable = class_exists( 'Zeventra_EB_Booking_Payment' )
							? Zeventra_EB_Booking_Payment::get_net_paid_amount( $post->ID )
							: 0.0;

						if ( $can_refund_gateway && $remaining_refundable > 0.009 ) :
						?>

							<a
								class="button button-secondary"
								href="<?php echo esc_url(

									wp_nonce_url(

										admin_url(
											'admin-post.php?action=zozo_booking_refund&booking_id=' .
											$post->ID
										),

										'zozo_booking_refund_' . $post->ID

									)

								); ?>"

								onclick="return confirm(
									'Refund the remaining refundable amount for this payment?'
								);"

							>

								<?php
								echo esc_html(
									'partially_refunded' === $payment_status
										? __( 'Refund Remaining', 'zeventra' )
										: __( 'Refund Payment', 'zeventra' )
								);
								?>

							</a>

						<?php elseif (
							in_array( $gateway, array( 'stripe', 'paypal' ), true ) &&
							'refunded' === $payment_status
						) : ?>

							<span style="color:#777;">

								<?php esc_html_e(
									'Payment has already been fully refunded.',
									'zeventra'
								); ?>

							</span>

						<?php elseif (
							'razorpay' === $gateway &&
							in_array( $payment_status, array( 'paid', 'partially_refunded' ), true )
						) : ?>

							<span style="color:#777;">

								<?php esc_html_e(
									'Refunds for payments made through removed payment gateways must be processed through the original payment provider.',
									'zeventra'
								); ?>

							</span>

						<?php else : ?>

							<span style="color:#777;">

								<?php esc_html_e(
									'Refund unavailable.',
									'zeventra'
								); ?>

							</span>

						<?php endif; ?>

					</td>

				</tr>

			<?php

		}

		/**
		 * Ticket metabox.
		 *
		 * @param WP_Post $post Post.
		 *
		 * @return void
		 */
		public function render_ticket_metabox(
			$post
		) {

			$reference = get_post_meta(
				$post->ID,
				'_zozo_booking_reference',
				true
			);

			$payment_status = get_post_meta(
				$post->ID,
				'_zozo_payment_status',
				true
			);

			$qr_url =
				Zeventra_EB_Booking_QR::get_qr_image_url(
					$post->ID
				);

			$booking_status = get_post_meta(
				$post->ID,
				'_zozo_booking_status',
				true
			);

			?>

			<div class="zozo-booking-ticket-box">

				<p>

					<strong>
						<?php esc_html_e( 'Reference', 'zeventra' ); ?>
					</strong>

					<br>

					<?php echo esc_html( $reference ); ?>

				</p>

				<p>

					<strong>
						<?php esc_html_e( 'Booking Status', 'zeventra' ); ?>
					</strong>

					<br>

					<?php
					echo esc_html(
						ucfirst(
							empty( $booking_status ) ? 'pending' : $booking_status
						)
					);
					?>

				</p>

				<p>

					<strong>
						<?php esc_html_e( 'Payment', 'zeventra' ); ?>
					</strong>

					<br>

					<?php
					echo esc_html(
						ucfirst(
							$payment_status
						)
					);
					?>

				</p>

				<hr>

				<?php if ( 'pending' === $booking_status ) : ?>

					<p>

						<button
							type="button"
							class="button button-primary"
							id="zozo-approve-booking"
							data-booking="<?php echo esc_attr( $post->ID ); ?>">

							<?php esc_html_e(
								'Approve Booking',
								'zeventra'
							); ?>

						</button>

					</p>

					<p>

						<em>

							<?php esc_html_e(
								'Tickets will be generated and emailed after approval.',
								'zeventra'
							); ?>

						</em>

					</p>

				<?php else : ?>

					<p style="text-align:center;">

						<img
							src="<?php echo esc_url( $qr_url ); ?>"
							alt=""
							style="
								max-width:220px;
								width:100%;
								height:auto;
							"
						/>

					</p>

					<p>

						<a
							class="button button-primary"
							target="_blank"
							rel="noopener noreferrer"
							href="<?php echo esc_url(
								Zeventra_EB_Booking_Ticket_PDF::get_print_ticket_url(
									$post->ID,
									true
								)
							); ?>">

							<?php esc_html_e(
								'Download Ticket',
								'zeventra'
							); ?>

						</a>

					</p>

					<p>

						<a
							class="button"
							target="_blank"
							rel="noopener noreferrer"
							href="<?php echo esc_url(
								Zeventra_EB_Booking_Ticket_PDF::get_print_ticket_url(
									$post->ID
								)
							); ?>">

							<?php esc_html_e(
								'Print Ticket',
								'zeventra'
							); ?>

						</a>

					</p>

				<?php endif; ?>

			</div>

			<?php
		}

		/**
		 * Admin notices after refund attempts.
		 *
		 * @return void
		 */
		public function render_refund_admin_notices() {

			if ( ! is_admin() ) {
				return;
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( ! $screen || 'zozo_booking' !== $screen->post_type ) {
				return;
			}

			$booking_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( ! $booking_id || ! current_user_can( 'manage_bookings' ) ) {
				return;
			}

			if ( empty( $_GET['zozo_refund'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$error = '';
				if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
					$error = Zeventra_EB_Booking_Payment::consume_payment_error_notice( $booking_id );
				}
				if ( '' !== $error ) {
					printf(
						'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
						esc_html( $error )
					);
				}
				return;
			}

			$result = sanitize_key( wp_unslash( $_GET['zozo_refund'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			$refund_gateway = isset( $_GET['zozo_refund_gateway'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_key( wp_unslash( $_GET['zozo_refund_gateway'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: '';

			if ( 'success' === $result ) {
				$success_message = ( 'paypal' === $refund_gateway )
					? __(
						'PayPal refund completed. Booking refund details have been synchronized.',
						'zeventra'
					)
					: __(
						'Stripe refund submitted. Booking refund details have been synchronized.',
						'zeventra'
					);

				printf(
					'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
					esc_html( $success_message )
				);
				return;
			}

			if ( 'error' === $result ) {
				$message = '';
				if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
					$message = Zeventra_EB_Booking_Payment::consume_payment_error_notice( $booking_id );
				}
				if ( '' === $message ) {
					$message = ( 'paypal' === $refund_gateway )
						? __(
							'PayPal refund failed. The booking was not marked as refunded.',
							'zeventra'
						)
						: __(
							'Stripe refund failed. The booking was not marked as refunded.',
							'zeventra'
						);
				}
				printf(
					'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
					esc_html( $message )
				);
			}
		}

		public function process_refund() {

			if (
				empty( $_GET['booking_id'] )
			) {
				wp_die(
					esc_html__(
						'Invalid booking.',
						'zeventra'
					)
				);
			}

			$booking_id = absint(
				wp_unslash(
					$_GET['booking_id']
				)
			);

			check_admin_referer(
				'zozo_booking_refund_' . $booking_id
			);

			if ( ! current_user_can( 'manage_bookings' ) ) {
				wp_die(
					esc_html__(
						'Permission denied.',
						'zeventra'
					)
				);
			}

			$payment_method = sanitize_key(
				(string) get_post_meta(
					$booking_id,
					'_zozo_payment_method',
					true
				)
			);

			switch ( $payment_method ) {

				case 'stripe':
					$gateway = new Zeventra_EB_Stripe_Gateway();
					break;

				case 'paypal':
					$gateway = new Zeventra_EB_PayPal_Gateway();
					break;

				case 'razorpay':
					wp_die(
						esc_html__(
							'Refunds for payments made through removed payment gateways must be processed through the original payment provider.',
							'zeventra'
						)
					);

				default:
					wp_die(
						esc_html__(
							'Refund is not supported for this payment gateway.',
							'zeventra'
						)
					);
			}

			/*
			 * Admin refund always refunds the remaining balance (full remaining).
			 * Ignore any amount query/body params — there is no partial-amount UI.
			 */
			unset( $_GET['amount'], $_REQUEST['amount'], $_POST['amount'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- Values discarded; referer checked above.

			$result = $gateway->refund_payment(
				$booking_id,
				null
			);

			$redirect_args = array(
				'post'                => $booking_id,
				'action'              => 'edit',
				'zozo_refund_gateway' => $payment_method,
			);

			if ( $result ) {
				$redirect_args['zozo_refund'] = 'success';
			} else {
				$redirect_args['zozo_refund'] = 'error';
				$error = '';
				if ( 'paypal' === $payment_method && class_exists( 'Zeventra_EB_PayPal_Gateway' ) ) {
					$error = Zeventra_EB_PayPal_Gateway::get_last_error();
				} elseif ( class_exists( 'Zeventra_EB_Stripe_Gateway' ) ) {
					$error = Zeventra_EB_Stripe_Gateway::get_last_error();
				}
				if ( '' !== $error && class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
					Zeventra_EB_Booking_Payment::store_payment_error_notice(
						$booking_id,
						$error
					);
				}
			}

			wp_safe_redirect(

				add_query_arg(
					$redirect_args,
					admin_url(
						'post.php'
					)
				)

			);

			exit;
		}

		/**
		 * Save metabox.
		 *
		 * @param int $post_id Booking ID.
		 *
		 * @return void
		 */
		public function save_metabox( $post_id ) {

			if (
				! isset(
					$_POST['zozo_booking_admin_nonce']
				)
			) {
				return;
			}

			if (
				! wp_verify_nonce(
					sanitize_text_field(
						wp_unslash(
							$_POST['zozo_booking_admin_nonce']
						)
					),
					'zozo_booking_admin_nonce'
				)
			) {
				return;
			}

			if (
				defined( 'DOING_AUTOSAVE' ) &&
				DOING_AUTOSAVE
			) {
				return;
			}

			if ( ! current_user_can( 'manage_bookings' ) ) {
				return;
			}

			update_post_meta(
				$post_id,
				'_zozo_customer_name',
				isset( $_POST['zozo_customer_name'] )
					? sanitize_text_field(
						wp_unslash(
							$_POST['zozo_customer_name']
						)
					)
					: ''
			);

			update_post_meta(
				$post_id,
				'_zozo_customer_email',
				isset( $_POST['zozo_customer_email'] )
					? sanitize_email(
						wp_unslash(
							$_POST['zozo_customer_email']
						)
					)
					: ''
			);

			update_post_meta(
				$post_id,
				'_zozo_customer_phone',
				isset( $_POST['zozo_customer_phone'] )
					? sanitize_text_field(
						wp_unslash(
							$_POST['zozo_customer_phone']
						)
					)
					: ''
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_qty',
				isset( $_POST['zozo_ticket_qty'] )
					? absint(
						wp_unslash(
							$_POST['zozo_ticket_qty']
						)
					)
					: 1
			);

			$previous_payment_status = get_post_meta(
				$post_id,
				'_zozo_payment_status',
				true
			);

			$previous_post_status = get_post_status(
				$post_id
			);

			$new_payment_status = isset( $_POST['zozo_payment_status'] )
				? sanitize_key(
					wp_unslash(
						$_POST['zozo_payment_status']
					)
				)
				: 'unpaid';

			$previous_payment_status_key = sanitize_key( (string) $previous_payment_status );

			/*
			 * Block admin-driven transitions TO partially_refunded. That status
			 * is set only by verified gateway sync/webhooks. Forged POSTs that
			 * invent a partial status without money movement are rejected.
			 */
			if (
				'partially_refunded' === $new_payment_status &&
				'partially_refunded' !== $previous_payment_status_key
			) {
				$new_payment_status = $previous_payment_status_key
					? $previous_payment_status_key
					: 'unpaid';
				if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
					Zeventra_EB_Booking_Payment::store_payment_error_notice(
						$post_id,
						__(
							'Partial refunds are not available in the admin UI. Use the gateway refund button for a full remaining refund, or refund from Stripe/PayPal (webhook sync).',
							'zeventra'
						)
					);
				}
			}

			$fully_refund_locked = (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_fully_refund_locked( $post_id )
			);

			$refund_locked = (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_refund_locked( $post_id )
			);

			/*
			 * Fully refunded bookings must stay refunded. Never accept a direct
			 * paid/confirmed write from this metabox (dropdown may omit refunded).
			 */
			if ( $fully_refund_locked ) {
				Zeventra_EB_Booking_Payment::maybe_restore_full_refund_state( $post_id );
				$new_payment_status = 'refunded';
			} elseif ( $refund_locked && 'paid' === $new_payment_status ) {
				// Preserve partially_refunded (and any other locked status).
				$new_payment_status = sanitize_key( (string) $previous_payment_status );
			}

			$manual_full_refund = (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				'refunded' === $new_payment_status &&
				'refunded' !== sanitize_key( (string) $previous_payment_status ) &&
				! $fully_refund_locked
			);

			$payment_method_for_refund = sanitize_key(
				(string) get_post_meta( $post_id, '_zozo_payment_method', true )
			);

			/*
			 * Phase R1: PayPal (and legacy razorpay) money movement is not
			 * performed by the payment-status dropdown. A local-only
			 * Booking_Payment::refund() would fire zozo_booking_refunded /
			 * customer email and invalidate tickets without a verified
			 * gateway refund. Reject the transition until webhook sync or a
			 * future connected PayPal refund action succeeds.
			 */
			$block_unverified_gateway_refund = in_array(
				$payment_method_for_refund,
				array( 'paypal', 'razorpay' ),
				true
			);

			if ( $manual_full_refund && $block_unverified_gateway_refund ) {
				$new_payment_status = sanitize_key( (string) $previous_payment_status );
				update_post_meta(
					$post_id,
					'_zozo_payment_status',
					$new_payment_status
				);
				Zeventra_EB_Booking_Payment::store_payment_error_notice(
					$post_id,
					__(
						'PayPal refunds must be completed in PayPal (or via a verified PayPal refund). The booking was not marked as refunded and no refund email was sent.',
						'zeventra'
					)
				);
			} elseif ( $manual_full_refund ) {
				if ( Zeventra_EB_Booking_Payment::refund( $post_id ) ) {
					$new_payment_status  = 'refunded';
					$fully_refund_locked = true;
					$refund_locked       = true;
				} else {
					$new_payment_status = sanitize_key( (string) $previous_payment_status );
					update_post_meta(
						$post_id,
						'_zozo_payment_status',
						$new_payment_status
					);
				}
			} else {
				update_post_meta(
					$post_id,
					'_zozo_payment_status',
					$new_payment_status
				);
			}

		if ( isset( $_POST['zozo_booking_status'] ) ) {

			$new_status = sanitize_key(
				wp_unslash(
					$_POST['zozo_booking_status']
				)
			);

			if ( $fully_refund_locked ) {
				$new_status = 'refunded';
			}

			$current_status = get_post_status(
				$post_id
			);

			if ( $new_status !== $current_status ) {

				remove_action(
					'save_post_zozo_booking',
					array( $this, 'save_metabox' )
				);

				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => $new_status,
					)
				);

				add_action(
					'save_post_zozo_booking',
					array( $this, 'save_metabox' )
				);

				if (
					'cancelled' === $new_status &&
					'cancelled' !== $previous_post_status
				) {
					/**
					 * Fires when a booking is cancelled (admin metabox).
					 *
					 * @param int $post_id Booking ID.
					 */
					do_action( 'zozo_booking_cancelled', $post_id );
				}
			}
		}

			/*
			|--------------------------------------------------------------------------
			| Manual / admin approval sync
			| Reuse the same mark_paid() routine used by online gateways so booked
			| tickets, available seats, sidebar, popup and dashboard stay in sync.
			|--------------------------------------------------------------------------
			*/
			$should_sync = false;

			if (
				! $refund_locked &&
				'paid' === $new_payment_status &&
				'paid' !== $previous_payment_status &&
				'free' !== $previous_payment_status
			) {
				$should_sync = true;
			}

			if (
				! $refund_locked &&
				isset( $new_status ) &&
				'confirmed' === $new_status &&
				'confirmed' !== $previous_post_status
			) {
				$should_sync = true;
			}

			if (
				$should_sync &&
				! in_array( $previous_post_status, array( 'confirmed' ), true ) &&
				class_exists( 'Zeventra_EB_Booking_Payment' )
			) {

				$existing_txn = get_post_meta(
					$post_id,
					'_zozo_transaction_id',
					true
				);

				/*
				 * Payment status may already have been written from POST above.
				 * Restore the previous status so mark_paid() performs the paid
				 * transition under GET_LOCK instead of taking the already-paid path.
				 */
				if ( 'paid' === $new_payment_status ) {
					update_post_meta(
						$post_id,
						'_zozo_payment_status',
						$previous_payment_status
					);
				}

				if ( Zeventra_EB_Booking_Payment::mark_paid(
					$post_id,
					! empty( $existing_txn )
						? $existing_txn
						: 'MANUAL-' . time()
				) ) {

					update_post_meta(
						$post_id,
						'_zozo_booking_status',
						'approved'
					);
				}
			}

			$reference = get_post_meta(
				$post_id,
				'_zozo_booking_reference',
				true
			);

			if ( empty( $reference ) ) {

				update_post_meta(
					$post_id,
					'_zozo_booking_reference',
					Zeventra_EB_Booking_Functions::generate_reference(
						$post_id
					)
				);
			}
		}

		/**
		 * Display status labels.
		 *
		 * @param array   $states States.
		 * @param WP_Post $post Post.
		 *
		 * @return array
		 */
		public function booking_post_states(
			$states,
			$post
		) {

			if (
				'zozo_booking' !== $post->post_type
			) {
				return $states;
			}

			$status = get_post_status(
				$post->ID
			);

			switch ( $status ) {

				case 'confirmed':
					$states[] = esc_html__(
						'Confirmed',
						'zeventra'
					);
					break;

				case 'cancelled':
					$states[] = esc_html__(
						'Cancelled',
						'zeventra'
					);
					break;

				case 'refunded':
					$states[] = esc_html__(
						'Refunded',
						'zeventra'
					);
					break;
			}

			return $states;
		}
	}

	new Zeventra_EB_Booking_Admin_Metabox();
}
