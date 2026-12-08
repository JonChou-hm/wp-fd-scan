<?php
/**
 * Payment Success Page
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Payment_Success_Page' ) ) {

	class Zeventra_EB_Payment_Success_Page {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_shortcode(
				'zozo_payment_success',
				array(
					$this,
					'render_success_page',
				)
			);

			add_action(
				'wp_enqueue_scripts',
				array(
					$this,
					'enqueue_assets',
				)
			);
			
		}
		public function enqueue_assets() {

			if ( class_exists( '\Zeventra\Assets' ) ) {
				$assets = \Zeventra\Assets::get_instance();
				if ( $assets->content_has_shortcode( 'zozo_payment_success' ) || $assets->needs_booking_assets() ) {
					$assets->request_booking_assets();
				}
				return;
			}

			global $post;

			if (
				! ( $post instanceof WP_Post )
				|| ! function_exists( 'zozo_page_contains_shortcode' )
				|| ! zozo_page_contains_shortcode( $post, 'zozo_payment_success' )
			) {
				return;
			}

			if ( class_exists( '\Zeventra\Helper' ) ) {
				\Zeventra\Helper::enqueue_brand_styles( 'zozo-ec-base-styles' );
			}
		}
		/**
		 * Wrap success-page state markup in the shared outer container.
		 *
		 * @param string $inner_html Inner HTML for the current state.
		 * @return string
		 */
		private function wrap_success_state( $inner_html ) {
			return '<div class="zozo-payment-success-wrap"><div class="zozo-payment-success-inner">' . $inner_html . '</div></div>';
		}

		/**
		 * Render success page.
		 *
		 * @return string
		 */
		public function render_success_page() {

			$booking_raw = filter_input( INPUT_GET, 'booking_id' );
			$booking_id  = ( null !== $booking_raw && false !== $booking_raw )
				? absint( $booking_raw )
				: 0;

			/*
			 * Access-token query precedence:
			 * 1) zozo_booking_token — refresh / PDF-style links
			 * 2) booking_token — PayPal return (PayPal also appends token=ORDER_ID)
			 * 3) token — Stripe / manual success URLs (only when booking_token absent)
			 */
			$booking_token = '';
			$prefixed_raw  = filter_input( INPUT_GET, 'zozo_booking_token' );
			if ( null !== $prefixed_raw && false !== $prefixed_raw && '' !== (string) $prefixed_raw ) {
				$booking_token = sanitize_text_field( (string) $prefixed_raw );
			} else {
				$access_raw = filter_input( INPUT_GET, 'booking_token' );
				if ( null !== $access_raw && false !== $access_raw && '' !== (string) $access_raw ) {
					$booking_token = sanitize_text_field( (string) $access_raw );
				} else {
					$token_raw = filter_input( INPUT_GET, 'token' );
					if ( null !== $token_raw && false !== $token_raw ) {
						$booking_token = sanitize_text_field( (string) $token_raw );
					}
				}
			}

			$invalid_access = $this->wrap_success_state(
				sprintf(
					'<div class="zozo-payment-success-error">%s</div>',
					esc_html__(
						'Invalid or expired booking access link.',
						'zeventra'
					)
				)
			);

			if (
				! $booking_id ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				return $invalid_access;
			}

			$stored_token = (string) get_post_meta(
				$booking_id,
				'_zozo_booking_access_token',
				true
			);

			if (
				'' === $stored_token ||
				'' === $booking_token ||
				! hash_equals( $stored_token, $booking_token )
			) {
				return $invalid_access;
			}

			if (
				! class_exists(
					'Zeventra_EB_Booking_Payment'
				)
			) {

				return $this->wrap_success_state(
					sprintf(
						'<div class="zozo-payment-success-error">%s</div>',
						esc_html__(
							'Payment system unavailable.',
							'zeventra'
						)
					)
				);
			}

			$post_status    = get_post_status( $booking_id );
			$payment_status = Zeventra_EB_Booking_Payment::get_status( $booking_id );
			$payment_method = (string) get_post_meta(
				$booking_id,
				'_zozo_payment_method',
				true
			);

			if (
				in_array( $post_status, array( 'cancelled' ), true ) ||
				in_array( $payment_status, array( 'failed', 'cancelled' ), true )
			) {

				return $this->wrap_success_state(
					sprintf(
						'<div class="zozo-payment-success-error">%s</div>',
						esc_html__(
							'This booking is cancelled or was not completed.',
							'zeventra'
						)
					)
				);
			}

			if (
				'refunded' === $post_status ||
				'refunded' === $payment_status ||
				(
					class_exists( 'Zeventra_EB_Booking_Payment' ) &&
					! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
				)
			) {
				return $this->render_refunded_state( $booking_id );
			}

			if (
				! Zeventra_EB_Booking_Payment::is_paid(
					$booking_id
				) &&
				'free' !== $payment_status &&
				'partially_refunded' !== $payment_status
			) {

				$is_manual_pending = (
					'manual' === $payment_method &&
					in_array( $payment_status, array( 'pending', 'unpaid' ), true )
				);

				if ( $is_manual_pending ) {

					return $this->wrap_success_state(
						sprintf(
							'<div class="zozo-payment-success-pending zozo-payment-success-manual-pending"><div class="zozo-info-icon"><i class="fa-solid fa-clock-rotate-left"></i></div><h2>%s</h2><p>%s</p></div>',
							esc_html__(
								'Booking received',
								'zeventra'
							),
							esc_html__(
								'Your booking has been submitted successfully. Payment is pending confirmation. You will receive confirmation once your payment is approved.',
								'zeventra'
							)
						)
					);
				}

				$refresh_url = add_query_arg(
					array(
						'booking_id'         => $booking_id,
						'zozo_booking_token' => $booking_token,
					),
					get_permalink()
				);

				return $this->wrap_success_state(
					sprintf(
						'<div class="zozo-payment-success-pending zozo-payment-success-processing"><div class="zozo-info-icon"><i class="fa-solid fa-clock-rotate-left"></i></div><h2>%s</h2><p>%s</p><p><a class="zozo-back-event-btn" href="%s">%s</a></p></div>',
						esc_html__(
							'Payment is being processed',
							'zeventra'
						),
						esc_html__(
							'Your payment is waiting for confirmation. This is not a payment confirmation yet. Refresh this page in a few moments to see your booking once it is confirmed.',
							'zeventra'
						),
						esc_url( $refresh_url ),
						esc_html__(
							'Refresh status',
							'zeventra'
						)
					)
				);
			}

			$event_id = absint(
				get_post_meta(
					$booking_id,
					'_zozo_event_id',
					true
				)
			);

			$event_title = zozo_eb_get_plain_post_title( $event_id );

			$customer_name = get_post_meta(
				$booking_id,
				'_zozo_customer_name',
				true
			);

			$customer_email = get_post_meta(
				$booking_id,
				'_zozo_customer_email',
				true
			);

			$transaction_id = get_post_meta(
				$booking_id,
				'_zozo_transaction_id',
				true
			);

			$payment_method = get_post_meta(
				$booking_id,
				'_zozo_payment_method',
				true
			);

			$booking_ticket = '';
			if ( class_exists( 'Zeventra_EB_Booking_Ticket_PDF' ) ) {
				$booking_ticket = Zeventra_EB_Booking_Ticket_PDF::get_pdf_url( $booking_id );
			}

			$attendees = get_posts(
				array(
					'post_type'      => 'zozo_attendee',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'meta_query'     => array(
						array(
							'key'   => '_zozo_booking_id',
							'value' => $booking_id,
						),
					),
				)
			);

			ob_start();
			?>

			<div class="zozo-payment-success-wrap">

				<div class="zozo-payment-success-inner">
						
					<div class="zozo-payment-success-header">

						<div class="zozo-success-icon">
							<i class="fa-solid fa-circle-check"></i>
						</div>

						<h2>
							<?php
							esc_html_e(
								'Payment Successful',
								'zeventra'
							);
							?>
						</h2>

						<p>
							<?php
							esc_html_e(
								'Your booking has been confirmed.',
								'zeventra'
							);
							?>
						</p>

					</div>

					<div class="zozo-payment-success-details">

						<p>
							<strong>
								<?php esc_html_e(
									'Booking ID:',
									'zeventra'
								); ?>
							</strong>
							#<?php echo esc_html( $booking_id ); ?>
						</p>

						<p>
							<strong>
								<?php esc_html_e(
									'Event:',
									'zeventra'
								); ?>
							</strong>
							<?php echo esc_html( $event_title ); ?>
						</p>

						<p>
							<strong>
								<?php esc_html_e(
									'Customer:',
									'zeventra'
								); ?>
							</strong>
							<?php echo esc_html( $customer_name ); ?>
						</p>

						<p>
							<strong>
								<?php esc_html_e(
									'Email:',
									'zeventra'
								); ?>
							</strong>
							<?php echo esc_html( $customer_email ); ?>
						</p>

						<p>
							<strong>
								<?php esc_html_e(
									'Payment Method:',
									'zeventra'
								); ?>
							</strong>
							<?php echo esc_html( ucfirst( $payment_method ) ); ?>
						</p>

						<p>
							<strong>
								<?php esc_html_e(
									'Transaction ID:',
									'zeventra'
								); ?>
							</strong>
							<?php echo esc_html( $transaction_id ); ?>
						</p>

					</div>

					<div class="zozo-payment-success-actions">

						<?php if ( ! empty( $booking_ticket ) ) : ?>

							<a
								class="zozo-download-ticket-btn"
								href="<?php echo esc_url( $booking_ticket ); ?>"
								target="_blank"
							>
								<i class="fa-solid fa-file-arrow-down"></i>
								<?php
								esc_html_e(
									'Download Booking Ticket',
									'zeventra'
								);
								?>
							</a>

						<?php endif; ?>

					</div>

					<?php if ( ! empty( $attendees ) ) : ?>

						<div class="zozo-attendee-ticket-list">

							<h3>
								<?php
								esc_html_e(
									'Attendee Tickets',
									'zeventra'
								);
								?>
							</h3>

							<ul>

								<?php
								foreach ( $attendees as $attendee ) :

									$pdf_url = '';
									if ( class_exists( 'Zeventra_EB_Attendee_Ticket_PDF' ) ) {
										$pdf_url = Zeventra_EB_Attendee_Ticket_PDF::get_pdf_url( $attendee->ID );
									}

									$name = get_post_meta(
										$attendee->ID,
										'_zozo_attendee_name',
										true
									);

									if ( empty( $pdf_url ) ) {
										continue;
									}
									?>

									<li>

										<a
											href="<?php echo esc_url( $pdf_url ); ?>"
											target="_blank"
										>
											<?php
											echo esc_html(
												$name
											);
											?>
										</a>

									</li>

								<?php endforeach; ?>

							</ul>

						</div>

					<?php endif; ?>

					<?php if ( $event_id ) : ?>

						<div class="zozo-payment-success-footer">

							<a
								class="zozo-back-event-btn"
								href="<?php echo esc_url(
									get_permalink(
										$event_id
									)
								); ?>"
							>
								<?php
								esc_html_e(
									'Back To Event',
									'zeventra'
								);
								?>
							</a>

						</div>

					<?php endif; ?>
					
				</div>
			</div>

			<?php

			return ob_get_clean();
		}

		/**
		 * Render refunded booking state (no downloads / no success messaging).
		 *
		 * @param int $booking_id Booking ID.
		 * @return string
		 */
		private function render_refunded_state( $booking_id ) {

			$booking_id = absint( $booking_id );

			// Ensure legacy fully refunded bookings also lose download/QR access.
			if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
				Zeventra_EB_Booking_Payment::invalidate_booking_tickets( $booking_id );
			}

			$event_id = absint(
				get_post_meta( $booking_id, '_zozo_event_id', true )
			);

			$event_title = $event_id ? zozo_eb_get_plain_post_title( $event_id ) : '';

			$customer_name = (string) get_post_meta(
				$booking_id,
				'_zozo_customer_name',
				true
			);

			$refund_amount = class_exists( 'Zeventra_EB_Booking_Payment' )
				? Zeventra_EB_Booking_Payment::get_refunded_amount( $booking_id )
				: (float) get_post_meta( $booking_id, '_zozo_refund_amount', true );

			$transaction_id = (string) get_post_meta(
				$booking_id,
				'_zozo_transaction_id',
				true
			);

			ob_start();
			?>
			<div class="zozo-payment-success-refunded">
				<div class="zozo-payment-success-header">
					<div class="zozo-success-icon">
						<i class="fa-solid fa-rotate-left"></i>
					</div>
					<h2><?php esc_html_e( 'Booking Refunded', 'zeventra' ); ?></h2>
					<p>
						<?php
						esc_html_e(
							'This booking has been fully refunded. The ticket is no longer valid and cannot be used for check-in.',
							'zeventra'
						);
						?>
					</p>
				</div>

				<div class="zozo-payment-success-details">
					<p>
						<strong><?php esc_html_e( 'Booking ID:', 'zeventra' ); ?></strong>
						#<?php echo esc_html( (string) $booking_id ); ?>
					</p>
					<?php if ( '' !== $event_title ) : ?>
						<p>
							<strong><?php esc_html_e( 'Event:', 'zeventra' ); ?></strong>
							<?php echo esc_html( $event_title ); ?>
						</p>
					<?php endif; ?>
					<?php if ( '' !== $customer_name ) : ?>
						<p>
							<strong><?php esc_html_e( 'Customer:', 'zeventra' ); ?></strong>
							<?php echo esc_html( $customer_name ); ?>
						</p>
					<?php endif; ?>
					<?php if ( $refund_amount > 0 ) : ?>
						<p>
							<strong><?php esc_html_e( 'Refund Amount:', 'zeventra' ); ?></strong>
							<?php echo esc_html( number_format_i18n( $refund_amount, 2 ) ); ?>
						</p>
					<?php endif; ?>
					<?php if ( '' !== $transaction_id ) : ?>
						<p>
							<strong><?php esc_html_e( 'Transaction ID:', 'zeventra' ); ?></strong>
							<?php echo esc_html( $transaction_id ); ?>
						</p>
					<?php endif; ?>
					<p>
						<strong><?php esc_html_e( 'Status:', 'zeventra' ); ?></strong>
						<?php esc_html_e( 'Refunded', 'zeventra' ); ?>
					</p>
				</div>

				<?php if ( $event_id ) : ?>
					<div class="zozo-payment-success-footer">
						<a
							class="zozo-back-event-btn"
							href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"
						>
							<?php esc_html_e( 'Back To Event', 'zeventra' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>
			<?php

			return $this->wrap_success_state( ob_get_clean() );
		}
	}

	new Zeventra_EB_Payment_Success_Page();
}
