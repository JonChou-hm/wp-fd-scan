<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Event_Payment_Page' ) ) {

	class Zeventra_EB_Event_Payment_Page {

		public function __construct() {

			add_shortcode(
				'zozo_event_payment',
				array(
					$this,
					'render_payment_page',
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

			if ( ! $this->should_enqueue_booking_assets() ) {
				return;
			}

			if ( class_exists( '\Zeventra\Assets' ) ) {
				\Zeventra\Assets::get_instance()->request_booking_assets();
				return;
			}

			if ( class_exists( '\Zeventra\Helper' ) ) {
				\Zeventra\Helper::enqueue_brand_styles( 'zozo-ec-base-styles' );
			}

			if ( ! wp_style_is( 'zozo-ec-fontawesome', 'enqueued' ) && ! wp_style_is( 'zozo-font-awesome-el', 'enqueued' ) ) {
				wp_enqueue_style(
					'zozo-ec-fontawesome',
					ZEVENTRA_PLUGIN_URL . 'libraries/fontawesome/css/all.min.css',
					array(),
					'7.0.1'
				);
			}
		}

		/**
		 * Whether booking frontend assets are needed on this request.
		 *
		 * @return bool
		 */
		private function should_enqueue_booking_assets() {

			if ( class_exists( '\Zeventra\Assets' ) ) {
				return \Zeventra\Assets::get_instance()->needs_booking_assets();
			}

			if ( is_singular( 'zozo_event' ) ) {
				return true;
			}

			global $post;

			if (
				$post instanceof WP_Post
				&& function_exists( 'zozo_page_contains_shortcode' )
				&& zozo_page_contains_shortcode( $post, 'zozo_event_payment' )
			) {
				return true;
			}

			return (bool) apply_filters( 'zozo_eb_force_load_booking_assets', false );
		}

		public function render_payment_page() {

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only public payment page parameters.
			$booking_id = isset( $_GET['booking_id'] )
				? absint( wp_unslash( $_GET['booking_id'] ) )
				: 0;
			$token = isset( $_GET['token'] )
				? sanitize_text_field( wp_unslash( $_GET['token'] ) )
				: '';
			// phpcs:enable

			$denied = '<div class="zozo-payment-page-container"><div class="zozo-payment-page"><p>' . esc_html__( 'Invalid or expired booking access link.', 'zeventra' ) . '</p></div></div>';

			if ( ! $booking_id ) {
				return '<div class="zozo-payment-page-container"><div class="zozo-payment-page"><p>' . esc_html__( 'No booking found.', 'zeventra' ) . '</p></div></div>';
			}

			if ( 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return $denied;
			}

			$stored_token = (string) get_post_meta( $booking_id, '_zozo_booking_access_token', true );

			if ( '' === $stored_token || '' === $token || ! hash_equals( $stored_token, $token ) ) {
				return $denied;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {

				return sprintf(
					'<div class="zozo-payment-page-container"><div class="zozo-payment-page zozo-payment-already-paid"><h3>%1$s</h3><p>%2$s</p></div></div>',
					esc_html__(
						'Booking already confirmed',
						'zeventra'
					),
					esc_html__(
						'This booking has already been paid. No further payment is required.',
						'zeventra'
					)
				);
			}

			/*
			|--------------------------------------------------------------------------
			| Free bookings never use the payment page.
			|--------------------------------------------------------------------------
			*/
			if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
				$payment_status = Zeventra_EB_Booking_Payment::get_status( $booking_id );
				$amount         = Zeventra_EB_Booking_Payment::get_authoritative_amount( $booking_id );

				if ( 'free' === $payment_status || $amount <= 0 ) {
					if (
						$amount <= 0 &&
						! in_array( $payment_status, array( 'free', 'paid' ), true )
					) {
						Zeventra_EB_Booking_Payment::confirm_free_booking( $booking_id );
					}

					$success_url = Zeventra_EB_Booking_Payment::get_payment_success_url(
						$booking_id,
						$token
					);

					if ( ! headers_sent() ) {
						wp_safe_redirect( $success_url );
						exit;
					}

					return sprintf(
						'<div class="zozo-payment-page-container"><div class="zozo-payment-page zozo-payment-free"><h3>%1$s</h3><p><a href="%2$s">%3$s</a></p></div></div>',
						esc_html__(
							'This booking does not require payment.',
							'zeventra'
						),
						esc_url( $success_url ),
						esc_html__(
							'View booking confirmation',
							'zeventra'
						)
					);
				}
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

			$booking_date = get_post_meta(
				$booking_id,
				'_zozo_booking_selected_date',
				true
			);

			$quantity = absint(
				get_post_meta(
					$booking_id,
					'_zozo_ticket_qty',
					true
				)
			);

			$ticket_price = (float) get_post_meta(
				$booking_id,
				'_zozo_ticket_price',
				true
			);

			$total_amount = (float) get_post_meta(
				$booking_id,
				'_zozo_total_amount',
				true
			);

			if ( ! $total_amount ) {

				$total_amount = (float) get_post_meta(
					$booking_id,
					'_zozo_payment_amount',
					true
				);
			}

			$currency = get_post_meta(
				$booking_id,
				'_zozo_payment_currency',
				true
			);

			if ( empty( $currency ) ) {
				$currency = 'USD';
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

			$opts = get_option(
				'zozo_eventcalendar',
				array()
			);

			$enable_stripe = class_exists( 'Zeventra_EB_Booking_Functions' )
				? Zeventra_EB_Booking_Functions::is_payment_gateway_available( 'stripe' )
				: ( ! empty( $opts['enable_stripe'] ) && ! empty( $opts['stripe_secret_key'] ) && ! empty( $opts['stripe_publishable_key'] ) );

			$enable_manual = class_exists( 'Zeventra_EB_Booking_Functions' )
				? Zeventra_EB_Booking_Functions::is_payment_gateway_available( 'manual' )
				: ! empty( $opts['enable_manual_payment'] );

			$enable_paypal = class_exists( 'Zeventra_EB_Booking_Functions' )
				? Zeventra_EB_Booking_Functions::is_payment_gateway_available( 'paypal' )
				: (
					! empty( $opts['enable_paypal'] ) &&
					! empty( $opts['paypal_client_id'] ) &&
					! empty( $opts['paypal_client_secret'] )
				);

			$has_payment_method = (
				$enable_stripe ||
				$enable_manual ||
				$enable_paypal
			);
			
			$original_amount = (float) get_post_meta(
				$booking_id,
				'_zozo_original_amount',
				true
			);

			if ( $original_amount <= 0 ) {
				$original_amount = $ticket_price * $quantity;
			}

			$discount_amount = (float) get_post_meta(
				$booking_id,
				'_zozo_discount_amount',
				true
			);

			$coupon_code = get_post_meta(
				$booking_id,
				'_zozo_coupon_code',
				true
			);

			if ( $total_amount <= 0 ) {
				$total_amount = $original_amount - $discount_amount;
			}

			$payment_error_message = '';

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only error flag after gateway redirect.
			if (
				isset( $_GET['zozo_payment_error'] ) &&
				class_exists( 'Zeventra_EB_Booking_Payment' )
			) {
				$payment_error_message = Zeventra_EB_Booking_Payment::consume_payment_error_notice(
					$booking_id
				);

				if ( '' === $payment_error_message ) {
					$payment_error_message = __(
						'Payment could not be started. Please try again or choose another payment method.',
						'zeventra'
					);
				}
			}
			// phpcs:enable
							

			ob_start();
			?>
            <div class="zozo-payment-page-container">
				<div class="zozo-payment-page">

					<?php if ( '' !== $payment_error_message ) : ?>
						<div class="zozo-payment-error-notice" role="alert">
							<p><?php echo esc_html( $payment_error_message ); ?></p>
						</div>
					<?php endif; ?>

					<h3>
						<?php esc_html_e(
							'Payment Summary',
							'zeventra'
						); ?>
					</h3>

					<div class="zozo-payment-details">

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

						<?php if ( ! empty( $booking_date ) ) : ?>

							<p>
								<strong>

									<?php esc_html_e(
										'Event Date:',
										'zeventra'
									); ?>

								</strong>

								<?php
								echo esc_html(
									date_i18n(
										'F j, Y',
										strtotime(
											$booking_date
										)
									)
								);
								?>

							</p>

						<?php endif; ?>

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
									'Ticket Price:',
									'zeventra'
								); ?>
							</strong>

							<?php
							echo esc_html(
								$symbol .
								number_format_i18n(
									$ticket_price,
									2
								)
							);
							?>
						</p>

						<p>
							<strong>
								<?php esc_html_e(
									'Quantity:',
									'zeventra'
								); ?>
							</strong>

							<?php echo esc_html( $quantity ); ?>
						</p>

						<p>
							<strong>
								<?php esc_html_e(
									'Subtotal:',
									'zeventra'
								); ?>
							</strong>

							<span>
								<?php
								echo esc_html(
									$symbol .
									number_format_i18n(
										$original_amount,
										2
									)
								);
								?>
							</span>
						</p>

						<?php if ( $discount_amount > 0 ) : ?>

						<p>

							<strong>

								<?php esc_html_e(
									'Coupon:',
									'zeventra'
								); ?>

								<?php if ( ! empty( $coupon_code ) ) : ?>

									<small>
										(<?php echo esc_html( $coupon_code ); ?>)
									</small>

								<?php endif; ?>

							</strong>

							<span style="color:#10b981;">

								-

								<?php
								echo esc_html(
									$symbol .
									number_format_i18n(
										$discount_amount,
										2
									)
								);
								?>

							</span>

						</p>

						<?php endif; ?>

						<p class="zozo-payment-total">

							<strong>

								<?php esc_html_e(
									'Total Payable:',
									'zeventra'
								); ?>

							</strong>

							<span>

								<?php
								echo esc_html(
									$symbol .
									number_format_i18n(
										$total_amount,
										2
									)
								);
								?>

							</span>

						</p>

					</div>

					<div class="zozo-payment-actions">

						<?php if ( ! $has_payment_method ) : ?>

							<div class="zozo-booking-notice">
								<i class="fa-solid fa-triangle-exclamation"></i>
								<?php
								esc_html_e(
									'No payment method is currently available for this event. Please contact the administrator or try again later.',
									'zeventra'
								);
								?>
							</div>

						<?php else : ?>

						<form method="post">

							<?php
							wp_nonce_field(
								'zozo_process_gateway',
								'zozo_process_gateway_nonce'
							);
							?>

							<input
								type="hidden"
								name="booking_id"
								value="<?php echo esc_attr( $booking_id ); ?>"
							>
							<input
								type="hidden"
								name="booking_token"
								value="<?php echo esc_attr( $token ); ?>"
							>

							<h4>
								<?php esc_html_e(
									'Choose Payment Method',
									'zeventra'
								); ?>
							</h4>

							<?php
							$checked = false;

							if ( $enable_stripe ) : ?>
							<div class="zozo-payment-method">

								<input
									type="radio"
									id="stripe"
									name="payment_gateway"
									value="stripe"
									<?php checked( false, $checked ); ?>
								>

								<label for="stripe">
									<i class="far fa-credit-card"></i>
									<span>Stripe</span>
								</label>

							</div>

							<?php $checked = true; ?>
						<?php endif; ?>

						<?php if ( $enable_paypal ) : ?>
							<div class="zozo-payment-method">

								<input
									type="radio"
									id="paypal"
									name="payment_gateway"
									value="paypal"
									<?php checked( false, $checked ); ?>
								>

								<label for="paypal">
									<i class="fab fa-paypal"></i>
									<span>PayPal</span>
								</label>

							</div>

							<?php $checked = true; ?>
						<?php endif; ?>

						<?php if ( $enable_manual ) : ?>
							<div class="zozo-payment-method">

								<input
									type="radio"
									id="manual"
									name="payment_gateway"
									value="manual"
									<?php checked( false, $checked ); ?>
								>

								<label for="manual">
									<i class="fas fa-money-bill-wave"></i>
									<span>Manual Payment</span>
								</label>

							</div>
						<?php endif; ?>

							<br>

							<button
								type="submit"
								name="zozo_start_payment"
								class="zozo-pay-now-btn"
							>
								<?php esc_html_e(
									'Proceed To Payment',
									'zeventra'
								); ?>
							</button>

						</form>

						<?php endif; ?>

					</div>
					

				</div>
			</div>
			<?php

			return ob_get_clean();
		}
	}

	new Zeventra_EB_Event_Payment_Page();
}
