<?php
/**
 * Frontend Booking Form
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Event_Booking_Form' ) ) {

	class Zeventra_EB_Event_Booking_Form {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_shortcode(
				'zozo_event_booking_form',
				array( $this, 'render_booking_form' )
			);

			add_action(
				'init',
				array( $this, 'process_booking_submission' )
			);

			add_action(
				'wp_enqueue_scripts',
				array(
					$this,
					'enqueue_assets',
				)
			);

			/* Coupon AJAX */
			add_action(
				'wp_ajax_zozo_apply_coupon',
				array(
					$this,
					'ajax_apply_coupon',
				)
			);

			add_action(
				'wp_ajax_nopriv_zozo_apply_coupon',
				array(
					$this,
					'ajax_apply_coupon',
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

			wp_enqueue_script(
				'zozo-coupon',
				ZEVENTRA_PLUGIN_URL . 'booking-system/assets/js/booking-frontend.js',
				array( 'jquery' ),
				ZEVENTRA_VERSION,
				true
			);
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
				&& zozo_page_contains_shortcode( $post, 'zozo_event_booking_form' )
			) {
				return true;
			}

			return (bool) apply_filters( 'zozo_eb_force_load_booking_assets', false );
		}

		public function ajax_apply_coupon() {

			check_ajax_referer(
				'zozo_coupon_nonce',
				'nonce'
			);

			$coupon = isset( $_POST['coupon'] )
				? sanitize_text_field(
					wp_unslash( $_POST['coupon'] )
				)
				: '';

			$event_id = isset( $_POST['event_id'] )
				? absint(
					wp_unslash( $_POST['event_id'] )
				)
				: 0;

			$quantity = isset( $_POST['quantity'] )
				? absint(
					wp_unslash( $_POST['quantity'] )
				)
				: 0;

			if ( $quantity < 1 ) {
				$quantity = 1;
			}

			/*
			 * Ignore client-provided total — recompute from event price × qty.
			 */
			if ( ! class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Unable to validate coupon.', 'zeventra' ),
					)
				);
			}

			$totals = Zeventra_EB_Booking_Functions::calculate_booking_totals(
				$event_id,
				$quantity,
				$coupon
			);

			if ( ! empty( $totals['coupon_error'] ) || empty( $totals['coupon_id'] ) ) {
				wp_send_json_error(
					array(
						'message' => ! empty( $totals['coupon_error'] )
							? $totals['coupon_error']
							: __( 'Invalid coupon code.', 'zeventra' ),
					)
				);
			}

			$event_currency = ! empty( $totals['currency'] )
				? $totals['currency']
				: get_post_meta( $event_id, '_zozo_currency', true );

			$symbols = array(
				'USD' => '$',
				'EUR' => '€',
				'GBP' => '£',
				'INR' => '₹',
				'AUD' => 'A$',
				'CAD' => 'C$',
			);

			$symbol = isset( $symbols[ $event_currency ] )
				? $symbols[ $event_currency ]
				: '$';

			wp_send_json_success(
				array(
					'message'  => __( 'Coupon applied successfully.', 'zeventra' ),

					'subtotal' => $symbol .
						number_format_i18n(
							(float) $totals['original_amount'],
							2
						),

					'discount' => $symbol .
						number_format_i18n(
							(float) $totals['discount_amount'],
							2
						),

					'total' => $symbol .
						number_format_i18n(
							(float) $totals['total_amount'],
							2
						),

					'code' => $totals['coupon_code'],
				)
			);

		}

		/**
		 * Render booking form.
		 *
		 * Usage:
		 * [zozo_event_booking_form]
		 *
		 * @param array $atts Shortcode attributes.
		 *
		 * @return string
		 */
		public function render_booking_form( $atts ) {

			global $post;

			if ( ! $post ) {
				return '';
			}

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only public booking form parameters.
			$event_id = isset( $_GET['event_id'] )
				? absint( wp_unslash( $_GET['event_id'] ) )
				: 0;
			// phpcs:enable


			if ( ! $event_id ) {

				return $this->wrap_booking_notice(
					'<div class="zozo-booking-notice"><i class="fa-solid fa-triangle-exclamation"></i>' .
					esc_html__( 'No event selected.', 'zeventra' ) .
					'</div>'
				);
			}

			if (
				! class_exists( 'Zeventra_EB_Booking_Functions' ) ||
				! Zeventra_EB_Booking_Functions::is_booking_enabled( $event_id )
			) {
				return '';
			}

			$booking_status = get_post_meta(
				$event_id,
				'_zozo_booking_status',
				true
			);

			if ( 'open' !== $booking_status ) {

				return $this->wrap_booking_notice(
					sprintf(
						'<div class="zozo-booking-notice"><i class="fa-solid fa-triangle-exclamation"></i>%s</div>',
						esc_html__( 'Bookings are currently closed.', 'zeventra' )
					)
				);
			}

			$booking_window_state = Zeventra_EB_Booking_Functions::get_booking_window_state( $event_id );

			if ( 'open' !== $booking_window_state ) {
				$window_message = Zeventra_EB_Booking_Functions::get_booking_window_message( $booking_window_state );

				if ( '' === $window_message ) {
					$window_message = __( 'Booking is not available for this event.', 'zeventra' );
				}

				return $this->wrap_booking_notice(
					sprintf(
						'<div class="zozo-booking-notice"><i class="fa-solid fa-triangle-exclamation"></i>%s</div>',
						esc_html( $window_message )
					)
				);
			}

			if ( Zeventra_EB_Booking_Functions::is_event_sold_out( $event_id ) ) {

				return $this->wrap_booking_notice(
					sprintf(
						'<div class="zozo-booking-notice"><i class="fa-solid fa-triangle-exclamation"></i>%s</div>',
						esc_html__( 'Sold Out', 'zeventra' )
					)
				);
			}

			if ( ! is_user_logged_in() ) {

				$this->prepare_booking_login_assets( $event_id );

				return '<div id="zozo-booking-form-shortcode-root" class="zozo-booking-form-shortcode-root" data-event-id="' . esc_attr( (string) $event_id ) . '">' .
					$this->wrap_booking_notice(
						sprintf(
							'<div class="zozo-booking-notice"><i class="fa-solid fa-triangle-exclamation"></i>%1$s <button type="button" class="zozo-booking-open-login" data-zozo-login-context="booking" data-event-id="%2$s" data-zozo-booking-refresh="page">%3$s</button></div>',
							esc_html__(
								'You must be logged in to book this event.',
								'zeventra'
							),
							esc_attr( (string) $event_id ),
							esc_html__( 'Log in', 'zeventra' )
						)
					) .
				'</div>';
			}

			$available = Zeventra_EB_Booking_Functions::get_available_seats( $event_id );

				$max_tickets = Zeventra_EB_Booking_Functions::get_max_bookable_quantity( $event_id );

			$currency = get_post_meta(
				$event_id,
				'_zozo_currency',
				true
			);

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

			ob_start();

			?>

			<div class="zozo-booking-form-wrapper container">


						<?php
						$price = class_exists( 'Zeventra_EB_Booking_Functions' )
							? Zeventra_EB_Booking_Functions::get_event_ticket_price( $event_id )
							: (float) get_post_meta( $event_id, '_zozo_ticket_price', true );
						$booking_type = class_exists( 'Zeventra_EB_Booking_Functions' )
							? Zeventra_EB_Booking_Functions::derive_booking_type_from_price( $price )
							: ( $price > 0 ? 'paid' : 'free' );
						// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only public booking quantity parameter.
						$qty = isset( $_GET['qty'] )
							? absint( wp_unslash( $_GET['qty'] ) )
							: 1;
						// phpcs:enable

						if ( $qty < 1 ) {
							$qty = 1;
						}

						if ( $max_tickets > 0 && $qty > $max_tickets ) {
							$qty = $max_tickets;
						}

						$total_amount = $price * $qty;

						$payment_required = Zeventra_EB_Booking_Functions::is_payment_required(
							$booking_type,
							$total_amount
						);
						$has_payment_method = Zeventra_EB_Booking_Functions::has_available_payment_method();
						$block_paid_booking = ( $payment_required && ! $has_payment_method );
						?>

						<?php

							$event_dates = function_exists( 'zozo_eb_get_bookable_occurrence_dates' )
								? zozo_eb_get_bookable_occurrence_dates( $event_id )
								: array();

							if ( empty( $event_dates ) && ! function_exists( 'zozo_eb_get_bookable_occurrence_dates' ) ) {
								$start_date = get_post_meta(
									$event_id,
									'_zozo_start_date',
									true
								);

								$end_date = get_post_meta(
									$event_id,
									'_zozo_end_date',
									true
								);

								if (
									! empty( $start_date ) &&
									! empty( $end_date )
								) {

									$today = strtotime( current_time( 'Y-m-d' ) );

									$current = strtotime( $start_date );
									$end     = strtotime( $end_date );

									while ( $current <= $end ) {

										if ( $current >= $today ) {

											$event_dates[] = gmdate(
												'Y-m-d',
												$current
											);

										}

										$current = strtotime(
											'+1 day',
											$current
										);
									}
								}
							}

							if ( empty( $event_dates ) ) {
							?>

							<div class="zozo-event-ended">

								<?php
								if ( function_exists( 'zozo_eb_the_event_ended_notice' ) ) {
									zozo_eb_the_event_ended_notice( $event_id, 'booking' );
								} else {
									?>
								<h3>
									<?php esc_html_e(
										'Event Ended',
										'zeventra'
									); ?>
								</h3>

								<p>
									<?php esc_html_e(
										'This event has already finished. Booking is closed.',
										'zeventra'
									); ?>
								</p>
									<?php
								}
								?>

							</div>

							<?php

							return;
						}

							?>
			<div class="zozo-booking-stats">
				<h6><?php esc_html_e( 'Complete Your Booking', 'zeventra' ); ?></h6>
				<p>
					<?php esc_html_e( 'Available Seats:', 'zeventra' ); ?>
					<?php echo esc_html( ( PHP_INT_MAX === $available ) ? __( 'Unlimited', 'zeventra' ) : (string) $available ); ?>
				</p>
			</div>
				<div class="zozo-booking-layout row">
					<div class="col-12 col-lg-8">
						<div class="zozo-booking-main">

								<form
									method="post"
									class="zozo-event-booking-form"
								>
									<?php
									wp_nonce_field(
										'zozo_event_booking_submit',
										'zozo_event_booking_nonce'
									);
									?>

									<input
										type="hidden"
										name="zozo_event_id"
										value="<?php echo esc_attr( $event_id ); ?>"
									>

									<input
										type="hidden"
										name="zozo_booking_quantity"
										value="<?php echo esc_attr( $qty ); ?>"
									>

									<div class="zozo-booking-section">

										<h4>
											<i class="fa-solid fa-user"></i>
											<?php esc_html_e(
												'Purchaser Information',
												'zeventra'
											); ?>
										</h4>

										<p>

											<label>
												<?php esc_html_e(
													'Full Name',
													'zeventra'
												); ?>
											</label>

											<input
												type="text"
												name="zozo_booking_name"
												placeholder="<?php esc_attr_e(
													'Enter your full name',
													'zeventra'
												); ?>"
												required
											>

										</p>

										<p>

											<label>
												<?php esc_html_e(
													'Email Address',
													'zeventra'
												); ?>
											</label>

											<input
												type="email"
												name="zozo_booking_email"
												placeholder="<?php esc_attr_e(
													'john@example.com',
													'zeventra'
												); ?>"
												required
											>

										</p>

										<p>

											<label>
												<?php esc_html_e(
													'Phone Number',
													'zeventra'
												); ?>
											</label>

											<input
												type="tel"
												class="zozo-phone-field"
												id="zozo_booking_phone"
												name="zozo_booking_phone"
												placeholder="<?php esc_attr_e(
													'+91 9043904093',
													'zeventra'
												); ?>"
												autocomplete="tel"
												required
											>

										</p>

										<p class="drop-down-date">

											<label>

												<?php esc_html_e(
													'Select Event Date',
													'zeventra'
												); ?>

											</label>

											<select
												name="zozo_event_booking_date"
												required
											>

												<option value="">
													<?php esc_html_e(
														'Choose Date',
														'zeventra'
													); ?>
												</option>

												<?php foreach ( $event_dates as $date ) : ?>

													<option
														value="<?php echo esc_attr( $date ); ?>"
													>

														<?php
														echo esc_html(
															date_i18n(
																'F j, Y',
																strtotime(
																	$date
																)
															)
														);
														?>

													</option>

												<?php endforeach; ?>

											</select>

										</p>

									</div>

									

									<div class="zozo-attendees-wrapper">

										<h4>
											<i class="fa-solid fa-users"></i>
											<?php
											echo esc_html__( 'Attendee Details', 'zeventra' ) . ' - ' . absint( $qty ) . ' ' . esc_html__( 'Ticket(s)', 'zeventra' );
											?>

										</h4>

										<?php
										for (
											$i = 0;
											$i < absint( $qty );
											$i++
										) :
										?>

											<div class="zozo-attendee-card">

												<div class="zozo-attendee-header">

													<div>

														<h5>
															<?php
															echo esc_html__( 'Attendee', 'zeventra' ) . ' ' . esc_html( absint( $i + 1 ) );
															?>
														</h5>

														<small>

															<?php esc_html_e(
																'Click to enter attendee details',
																'zeventra'
															); ?>

														</small>

													</div>

													<span class="zozo-attendee-toggle">

														<i class="fas fa-chevron-down"></i>

													</span>

												</div>

												<div class="zozo-attendee-body">

													<p>

														<label><?php esc_html_e( 'Name', 'zeventra' ); ?></label>

														<input
															type="text"
															name="zozo_attendees[<?php echo esc_attr( $i ); ?>][name]"
															placeholder="<?php esc_attr_e(
																'Attendee full name',
																'zeventra'
															); ?>"
															required
														>

													</p>

													<p>

														<label><?php esc_html_e( 'Email', 'zeventra' ); ?></label>

														<input
															type="email"
															name="zozo_attendees[<?php echo esc_attr( $i ); ?>][email]"
															placeholder="<?php esc_attr_e(
																'attendee@example.com',
																'zeventra'
															); ?>"
															required
														>

													</p>

													<p>

														<label><?php esc_html_e( 'Phone', 'zeventra' ); ?></label>

														<input
															type="tel"
															class="zozo-phone-field"
															name="zozo_attendees[<?php echo esc_attr( $i ); ?>][phone]"
															placeholder="<?php esc_attr_e(
																'+91 9043904093',
																'zeventra'
															); ?>"
															autocomplete="tel"
														>

													</p>

													<p>

													<label>
														<?php esc_html_e(
															'Gender',
															'zeventra'
														); ?>
													</label>

													<select
														name="zozo_attendees[<?php echo esc_attr( $i ); ?>][gender]"
														required
													>

														<option value="">
															<?php esc_html_e(
																'Select Gender',
																'zeventra'
															); ?>
														</option>

														<option value="male">
															<?php esc_html_e(
																'Male',
																'zeventra'
															); ?>
														</option>

														<option value="female">
															<?php esc_html_e(
																'Female',
																'zeventra'
															); ?>
														</option>

														<option value="other">
															<?php esc_html_e(
																'Other',
																'zeventra'
															); ?>
														</option>

													</select>

												</p>

												<p>

													<label>
														<?php esc_html_e(
															'Age',
															'zeventra'
														); ?>
													</label>

													<input
														type="number"
														name="zozo_attendees[<?php echo esc_attr( $i ); ?>][age]"
														min="1"
														max="120"
														placeholder="<?php esc_attr_e(
															'Enter Age',
															'zeventra'
														); ?>"
														required
													>

												</p>

												</div>

											</div>

										<?php endfor; ?>

									</div>

						</div>		
					</div>
					<div class="col-12 col-lg-4">
						<?php if ( isset( $event_id ) && ! empty( $event_id ) ) : 
							$event_start_date = get_post_meta( $event_id, 'zozo_event_start_date', true );
							?>
							<div class="booking-event-info">
								<img src="<?php echo esc_url( get_the_post_thumbnail_url( $event_id, 'full' ) ); ?>" alt="<?php echo esc_attr( zozo_eb_get_plain_post_title( $event_id ) ); ?>">
								<div class="booking-event-info-content">
									<span class="start-date"><?php echo esc_html( date_i18n( 'M j, Y', strtotime( $event_start_date ) ) ); ?></span>
									<h4><?php echo esc_html( zozo_eb_get_plain_post_title( $event_id ) ); ?></h4>
								</div>
							</div>
						<?php endif; ?>
						<aside class="zozo-booking-sidebar">

								<?php if ( $payment_required ) : ?>

									<div class="zozo-payment-summary">

										<h4>
											<?php esc_html_e( 'Payment Summary', 'zeventra' ); ?>
										</h4>

										<p>
											<span><?php esc_html_e( 'Ticket Price', 'zeventra' ); ?></span>

											<strong>
												<?php
												echo esc_html(
													$symbol .
													number_format_i18n(
														$price,
														2
													)
												);
												?>
											</strong>
										</p>

										<p>
											<span><?php esc_html_e( 'Tickets', 'zeventra' ); ?></span>

											<strong><?php echo esc_html( $qty ); ?></strong>
										</p>

										<p>
											<span><?php esc_html_e( 'Subtotal', 'zeventra' ); ?></span>

											<strong class="zozo-subtotal-value">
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
										</p>

										<p class="zozo-discount-row" style="display:none;">

											<span>

												<?php esc_html_e( 'Coupon Discount', 'zeventra' ); ?>

											</span>

											<strong class="zozo-discount-value">

												-<?php echo esc_html( $symbol ); ?>0.00

											</strong>

										</p>

									</div>

									<div class="zozo-coupon-wrapper">

										<p>
											<?php esc_html_e(
												'Have a coupon code?',
												'zeventra'
											); ?>
										</p>

										<div class="zozo-coupon-box">
											<input
												type="text"
												id="zozo_coupon_code"
												name="zozo_coupon_code"
												placeholder="<?php esc_attr_e(
													'Enter coupon code',
													'zeventra'
												); ?>"
											>

											<button
												type="button"
												id="zozo-apply-coupon"
												class="zozo-apply-coupon-btn"
											>
												<?php esc_html_e(
													'Apply',
													'zeventra'
												); ?>
											</button>

										</div>

										<div
											id="zozo-coupon-message"
											class="zozo-coupon-message"
										></div>

									</div>

									<div class="zozo-total-row">
										<span><?php esc_html_e( 'Total', 'zeventra' ); ?></span>
										<strong class="zozo-total-value">
											<?php echo esc_html( $symbol . number_format_i18n( $total_amount, 2 ) ); ?>
										</strong>
									</div>

								<?php else : ?>

									<div class="zozo-payment-summary zozo-free-booking-summary">

										<h4>
											<?php esc_html_e( 'Booking Summary', 'zeventra' ); ?>
										</h4>

										<p>
											<span><?php esc_html_e( 'Ticket Price', 'zeventra' ); ?></span>
											<strong><?php esc_html_e( 'Free', 'zeventra' ); ?></strong>
										</p>

										<p>
											<span><?php esc_html_e( 'Tickets', 'zeventra' ); ?></span>
											<strong><?php echo esc_html( (string) $qty ); ?></strong>
										</p>

									</div>

								<?php endif; ?>

								<?php if ( $block_paid_booking ) : ?>
									<div class="zozo-booking-notice"><i class="fa-solid fa-triangle-exclamation"></i>
										<?php
										esc_html_e(
											'No payment method is currently available for this event. Please contact the administrator or try again later.',
											'zeventra'
										);
										?>
									</div>
								<?php else : ?>
									<div class="zozo-booking-submit">

										<button
											type="submit"
											name="zozo_submit_booking"
										>
											<?php
											echo esc_html(
												$payment_required
													? __( 'Book Now', 'zeventra' )
													: __( 'Complete Booking', 'zeventra' )
											);
											?>
										</button>

									</div>
								<?php endif; ?>

							</form>
						</aside>
					</div>
				</div>
			</div>	

			<?php

			$localize = array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'zozo_coupon_nonce' ),
				'event_id' => $event_id,
				'quantity' => $qty,
			);

			if ( class_exists( '\Zeventra\Assets' ) ) {
				\Zeventra\Assets::get_instance()->request_booking_assets( $localize );
			} else {
				wp_enqueue_script(
					'zozo-coupon',
					ZEVENTRA_PLUGIN_URL . 'booking-system/assets/js/booking-frontend.js',
					array( 'jquery' ),
					ZEVENTRA_VERSION,
					true
				);

				wp_localize_script(
					'zozo-coupon',
					'zozo_coupon',
					$localize
				);
			}

			return ob_get_clean();
		}

		/**
		 * Wrap booking-form notice states in the shared outer container.
		 *
		 * @param string $inner_html Notice markup.
		 * @return string
		 */
		private function wrap_booking_notice( $inner_html ) {
			return '<div class="zozo-booking-form-wrapper container">' . $inner_html . '</div>';
		}

		/**
		 * Ensure frontend login modal + AJAX login assets for logged-out booking form.
		 *
		 * @param int $event_id Event ID.
		 * @return void
		 */
		private function prepare_booking_login_assets( $event_id ) {
			$event_id = absint( $event_id );

			if ( class_exists( '\Zeventra\Assets' ) ) {
				$assets = \Zeventra\Assets::get_instance();
				$assets->request_frontend_assets();
				$assets->request_booking_assets(
					array(
						'ajax_url' => admin_url( 'admin-ajax.php' ),
						'nonce'    => wp_create_nonce( 'zozo_coupon_nonce' ),
						'event_id' => $event_id,
						'quantity' => 1,
					)
				);
			}

			if ( class_exists( '\Zeventra\Frontend\Shortcodes' ) ) {
				add_action(
					'wp_footer',
					array( '\Zeventra\Frontend\Shortcodes', 'login_modal' ),
					20
				);
			}
		}

		/**
		 * Process booking form.
		 *
		 * @return void
		 */
		public function process_booking_submission() {
			

			if (
				! isset( $_POST['zozo_submit_booking'] )
			) {
				return;
			}

			if (
				! isset(
					$_POST['zozo_event_booking_nonce']
				)
			) {
				return;
			}

			if (
				! wp_verify_nonce(
					sanitize_text_field(
						wp_unslash(
							$_POST['zozo_event_booking_nonce']
						)
					),
					'zozo_event_booking_submit'
				)
			) {
				return;
			}

			if ( ! is_user_logged_in() ) {
				wp_die(
					esc_html__(
						'You must be logged in to book this event.',
						'zeventra'
					)
				);
			}

			$event_id = isset( $_POST['zozo_event_id'] )
			? absint( wp_unslash( $_POST['zozo_event_id'] ) )
			: 0;

			$name = isset( $_POST['zozo_booking_name'] )
			? sanitize_text_field(
				wp_unslash( $_POST['zozo_booking_name'] )
			)
			: '';

			$email = isset( $_POST['zozo_booking_email'] )
			? sanitize_email(
				wp_unslash( $_POST['zozo_booking_email'] )
			)
			: '';

			if ( empty( $email ) || ! is_email( $email ) ) {
				wp_die(
					esc_html__(
						'Please provide a valid email address.',
						'zeventra'
					)
				);
			}

			$phone = isset( $_POST['zozo_booking_phone'] )
				? Zeventra_EB_Booking_Functions::sanitize_phone(
					sanitize_text_field( wp_unslash( $_POST['zozo_booking_phone'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_text_field then sanitize_phone().
				)
				: '';

			if (
				'' === $phone ||
				! Zeventra_EB_Booking_Functions::is_valid_phone( $phone )
			) {
				wp_die(
					esc_html__(
						'Please provide a valid phone number.',
						'zeventra'
					)
				);
			}

			$quantity = isset( $_POST['zozo_booking_quantity'] )
			? absint( wp_unslash( $_POST['zozo_booking_quantity'] ) )
			: 0;

			

			$booking_date = isset(
				$_POST['zozo_event_booking_date']
			)
			? sanitize_text_field(
				wp_unslash(
					$_POST['zozo_event_booking_date']
				)
			)
			: '';

			$today = current_time( 'Y-m-d' );

			if ( function_exists( 'zozo_eb_is_event_ended' ) && zozo_eb_is_event_ended( $event_id ) ) {
				wp_die(
					esc_html__(
						'This event has already ended. Booking is closed.',
						'zeventra'
					)
				);
			}

			$bookable_dates = function_exists( 'zozo_eb_get_bookable_occurrence_dates' )
				? zozo_eb_get_bookable_occurrence_dates( $event_id )
				: array();

			if (
				empty( $booking_date ) ||
				strtotime( $booking_date ) < strtotime( $today ) ||
				( ! empty( $bookable_dates ) && ! in_array( $booking_date, $bookable_dates, true ) )
			) {

				wp_die(
					esc_html__(
						'The selected event date is no longer available.',
						'zeventra'
					)
				);

			}

			$coupon_code = isset( $_POST['zozo_coupon_code'] )
				? sanitize_text_field( wp_unslash( $_POST['zozo_coupon_code'] ) )
				: '';

			/*
			 * Authoritative totals — never trust client price/total/discount.
			 * Free events (ticket price 0) ignore coupons for payment routing.
			 */
			$totals = class_exists( 'Zeventra_EB_Booking_Functions' )
				? Zeventra_EB_Booking_Functions::calculate_booking_totals(
					$event_id,
					$quantity,
					$coupon_code
				)
				: array(
					'ticket_price'    => (float) get_post_meta( $event_id, '_zozo_ticket_price', true ),
					'quantity'        => $quantity,
					'original_amount' => 0,
					'discount_amount' => 0,
					'total_amount'    => 0,
					'currency'        => 'USD',
					'coupon_id'       => 0,
					'coupon_code'     => '',
					'coupon_error'    => '',
				);

			if ( '' !== $coupon_code && ! empty( $totals['coupon_error'] ) ) {
				wp_die( esc_html( $totals['coupon_error'] ) );
			}

			$ticket_price    = (float) $totals['ticket_price'];
			$total_amount    = (float) $totals['total_amount'];
			$discount_amount = (float) $totals['discount_amount'];
			$coupon_id       = absint( $totals['coupon_id'] );
			$coupon_code     = (string) $totals['coupon_code'];
			$currency        = (string) $totals['currency'];
			$original_amount = (float) $totals['original_amount'];

			if (
				empty( $name ) ||
				empty( $email ) ||
				$quantity <= 0
			) {
				return;
			}

			$booking_type = class_exists( 'Zeventra_EB_Booking_Functions' )
				? Zeventra_EB_Booking_Functions::derive_booking_type_from_price( $ticket_price )
				: ( $ticket_price > 0 ? 'paid' : 'free' );

			$payment_required = class_exists( 'Zeventra_EB_Booking_Functions' )
				? Zeventra_EB_Booking_Functions::is_payment_required( $booking_type, $total_amount )
				: ( $total_amount > 0 );

			/*
			|--------------------------------------------------------------------------
			| Paid bookings require at least one actually available gateway.
			| Must run before create_booking() / capacity consumption.
			| Free bookings never require a payment method.
			|--------------------------------------------------------------------------
			*/
			if (
				$payment_required &&
				class_exists( 'Zeventra_EB_Booking_Functions' ) &&
				! Zeventra_EB_Booking_Functions::has_available_payment_method()
			) {
				wp_die(
					esc_html__(
						'No payment method is currently available for this event. Please contact the administrator or try again later.',
						'zeventra'
					)
				);
			}

			/*
			|--------------------------------------------------------------------------
			| Server-side capacity / max tickets validation
			| Reuses existing Zeventra_EB_Booking_Functions helpers.
			|--------------------------------------------------------------------------
			*/
			if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {

				$booking_window_state = Zeventra_EB_Booking_Functions::get_booking_window_state( $event_id );
				$window_message       = Zeventra_EB_Booking_Functions::get_booking_window_message( $booking_window_state );

				if ( '' !== $window_message ) {
					wp_die( esc_html( $window_message ) );
				}

				if ( ! Zeventra_EB_Booking_Functions::can_book_event( $event_id ) ) {
					wp_die(
						esc_html__(
							'Booking is not available for this event.',
							'zeventra'
						)
					);
				}

				$max_tickets = Zeventra_EB_Booking_Functions::get_max_bookable_quantity( $event_id );

				if ( $max_tickets < 1 ) {
					wp_die(
						esc_html__(
							'Sold Out',
							'zeventra'
						)
					);
				}

				// Soft lock to reduce concurrent stampedes; create_booking()
				// enforces the final MySQL advisory capacity lock + re-check.
				$lock_key  = 'zozo_eb_book_lock_' . $event_id;
				$lock_wait = 0;
				while ( get_transient( $lock_key ) && $lock_wait < 10 ) {
					usleep( 200000 );
					++$lock_wait;
				}
				set_transient( $lock_key, 1, 20 );

				Zeventra_EB_Booking_Functions::clear_booking_count_cache( $event_id );

				if (
					$quantity > $max_tickets ||
					! Zeventra_EB_Booking_Functions::has_available_capacity(
						$event_id,
						$quantity
					)
				) {
					delete_transient( $lock_key );
					wp_die(
						esc_html__(
							'Requested tickets exceed the available capacity.',
							'zeventra'
						)
					);
				}
			}

			$post_status = $payment_required
				? 'pending_payment'
				: 'confirmed';

			$booking_id = Zeventra_EB_Booking_CPT::create_booking(
				array(
					'event_id'    => $event_id,
					'name'        => $name,
					'email'       => $email,
					'phone'       => $phone,
					'quantity'    => $quantity,
					'post_status' => $post_status,
					'coupon_code' => $coupon_code,
				)
			);

			if ( isset( $lock_key ) ) {
				delete_transient( $lock_key );
			}

			if ( is_wp_error( $booking_id ) ) {
				$error_message = $booking_id->get_error_message();
				if ( '' === $error_message ) {
					$error_message = __(
						'Unable to create booking. Please try again.',
						'zeventra'
					);
				}
				wp_die( esc_html( $error_message ) );
			}

			if ( ! $booking_id ) {
				wp_die(
					esc_html__(
						'Unable to create booking. Please try again.',
						'zeventra'
					)
				);
			}

			if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
				Zeventra_EB_Booking_Functions::clear_booking_count_cache( $event_id );
			}

			$access_token = wp_generate_password( 32, false, false );
			update_post_meta(
				$booking_id,
				'_zozo_booking_access_token',
				$access_token
			);

			update_post_meta(
				$booking_id,
				'_zozo_booking_selected_date',
				$booking_date
			);

			$attendees = isset( $_POST['zozo_attendees'] )
			? map_deep(
				wp_unslash( $_POST['zozo_attendees'] ),
				'sanitize_text_field'
			)
			: array();

			do_action(
				'zozo_booking_attendees_create',
				$booking_id,
				$event_id,
				$quantity,
				$attendees
			);

			$currency = get_post_meta(
				$event_id,
				'_zozo_currency',
				true
			);

			if ( empty( $currency ) ) {
				$currency = ! empty( $totals['currency'] )
					? (string) $totals['currency']
					: 'USD';
			}

			update_post_meta(
				$booking_id,
				'_zozo_currency',
				$currency
			);

			/*
			 * Re-assert amount meta from authoritative totals (create_booking
			 * already wrote these; keep form path consistent).
			 */
			update_post_meta(
				$booking_id,
				'_zozo_ticket_price',
				$ticket_price
			);

			update_post_meta(
				$booking_id,
				'_zozo_total_amount',
				$total_amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_booking_total',
				$total_amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_original_amount',
				$original_amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_coupon_id',
				$coupon_id
			);

			update_post_meta(
				$booking_id,
				'_zozo_coupon_code',
				$coupon_code
			);

			update_post_meta(
				$booking_id,
				'_zozo_discount_amount',
				$discount_amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_payment_status',
				'unpaid'
			);

			if ( ! $payment_required ) {

				update_post_meta(
					$booking_id,
					'_zozo_payment_status',
					'free'
				);

				wp_update_post(
					array(
						'ID'          => $booking_id,
						'post_status' => 'confirmed',
					)
				);

				if ( $coupon_id && class_exists( 'Zeventra_EB_Booking_Coupon' ) ) {
					Zeventra_EB_Booking_Coupon::mark_used( $coupon_id );
				}

				/**
				 * Free / zero-total bookings must fire the same confirmation hook
				 * as paid bookings (emails, PDF, QR).
				 */
				do_action( 'zozo_booking_created', $booking_id );

				$success_url = class_exists( 'Zeventra_EB_Booking_Payment' )
					? Zeventra_EB_Booking_Payment::get_payment_success_url(
						$booking_id,
						$access_token
					)
					: add_query_arg(
						array(
							'booking' => 'success',
							'id'      => $booking_id,
						),
						get_permalink( $event_id )
					);

				wp_safe_redirect( $success_url );
				exit;
			}

			/*
			|--------------------------------------------------------------------------
			| Paid Event
			|--------------------------------------------------------------------------
			*/

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' )
			) {

				if ( empty( $currency ) ) {
					$currency = 'USD';
				}

				Zeventra_EB_Booking_Payment::create_payment(
					$booking_id,
					$total_amount,
					$currency,
					'manual'
				);
			}

			/*
			|--------------------------------------------------------------------------
			| Redirect To Payment Page
			|--------------------------------------------------------------------------
			*/

			$payment_page_id = class_exists( 'Zeventra_EB_Booking_Pages' )
				? Zeventra_EB_Booking_Pages::get_payment_page_id()
				: 0;

			if ( $payment_page_id && class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
				wp_safe_redirect(
					Zeventra_EB_Booking_Payment::get_payment_page_url(
						$booking_id,
						$access_token
					)
				);
				exit;
			}
			/*
			|--------------------------------------------------------------------------
			| Fallback
			|--------------------------------------------------------------------------
			*/

			wp_safe_redirect(
				get_permalink( $event_id )
			);

			exit;
		}

		/**
		 * Check booking window.
		 *
		 * @param int $event_id Event ID.
		 *
		 * @return bool
		 */
		private function is_booking_window_open( $event_id ) {
			if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
				return Zeventra_EB_Booking_Functions::is_booking_window_open( $event_id );
			}

			return true;
		}
	}

	new Zeventra_EB_Event_Booking_Form();
}
