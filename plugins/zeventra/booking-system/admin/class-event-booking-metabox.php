<?php
/**
 * Event Booking Metabox
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Event_Booking_Metabox' ) ) {

	class Zeventra_EB_Event_Booking_Metabox {

		/**
		 * Constructor.
		 *
		 * @param bool $register_hooks Whether to register save hooks (false for render-only).
		 */
		public function __construct( $register_hooks = true ) {

			if ( ! $register_hooks ) {
				return;
			}

			add_action(
				'save_post_zozo_event',
				array( $this, 'save_metabox' )
			);
		}

		/**
		 * Render booking and/or ticket fields for the settings metabox.
		 *
		 * @param WP_Post $post    Post object.
		 * @param string  $section `booking`, `ticket`, or `all`.
		 * @return void
		 */
		public static function render_fields( $post, $section = 'all' ) {
			$renderer = new self( false );
			$renderer->render_metabox( $post, $section );
		}

		/**
		 * Render booking/ticket settings fields using framework field layout.
		 *
		 * @param WP_Post $post    Post object.
		 * @param string  $section `booking`, `ticket`, or `all`.
		 * @return void
		 */
		public function render_metabox( $post, $section = 'all' ) {

			$section = in_array( $section, array( 'booking', 'ticket', 'all' ), true )
				? $section
				: 'all';

			$enable_booking = get_post_meta( $post->ID, '_zozo_enable_booking', true );

			$booking_method = get_post_meta( $post->ID, '_zozo_booking_method', true );
			if ( ! in_array( $booking_method, array( 'native_booking', 'external_link' ), true ) ) {
				$booking_method = 'native_booking';
			}

			$external_booking_link = get_post_meta( $post->ID, '_zozo_external_booking_link', true );
			if ( empty( $external_booking_link ) ) {
				$external_booking_link = '#';
			}

			$capacity      = get_post_meta( $post->ID, '_zozo_event_capacity', true );
			$booking_start = get_post_meta( $post->ID, '_zozo_booking_start', true );
			$booking_end   = get_post_meta( $post->ID, '_zozo_booking_end', true );
			$status        = get_post_meta( $post->ID, '_zozo_booking_status', true );
			$max_tickets   = get_post_meta( $post->ID, '_zozo_max_tickets', true );
			$ticket_price  = get_post_meta( $post->ID, '_zozo_ticket_price', true );
			$currency      = get_post_meta( $post->ID, '_zozo_currency', true );
			if ( empty( $currency ) ) {
				$currency = 'USD';
			}

			$ticket_enable_qr   = get_post_meta( $post->ID, '_zozo_ticket_enable_qr', true );
			$ticket_qr_action   = get_post_meta( $post->ID, '_zozo_ticket_qr_action', true );
			$ticket_qr_url      = get_post_meta( $post->ID, '_zozo_ticket_qr_url', true );
			$ticket_qr_text     = get_post_meta( $post->ID, '_zozo_ticket_qr_text', true );
			$ticket_qr_html     = get_post_meta( $post->ID, '_zozo_ticket_qr_html', true );
			$ticket_qr_file     = get_post_meta( $post->ID, '_zozo_ticket_qr_file', true );
			$ticket_enable_info = get_post_meta( $post->ID, '_zozo_ticket_enable_additional_info', true );
			$ticket_info_heading = get_post_meta( $post->ID, '_zozo_ticket_additional_heading', true );
			$ticket_info_content = get_post_meta( $post->ID, '_zozo_ticket_additional_content', true );

			if ( 'booking' === $section || 'all' === $section ) {
				wp_nonce_field( 'zozo_event_booking_nonce', 'zozo_event_booking_nonce' );
				?>
				<div id="zozo-event-booking-settings" class="zozo-event-booking-settings zozo-event-booking-panel">

					<?php
					$this->render_toggle_field(
						array(
							'id'          => 'zozo_enable_booking',
							'title'       => __( 'Enable Booking', 'zeventra' ),
							'description' => __( 'Allow visitors to book tickets for this event.', 'zeventra' ),
							'checked'     => ( '1' === (string) $enable_booking ),
							'wrap_id'     => 'zozo-enable-booking-field',
							'core'        => 'enable',
						)
					);
					?>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-event-booking-type">
						<label class="customize-control-title" for="zozo_booking_method"><?php esc_html_e( 'Booking Type', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Choose between the built-in booking form and an external booking page.', 'zeventra' ); ?></span>
						<select name="zozo_booking_method" id="zozo_booking_method">
							<option value="native_booking" <?php selected( $booking_method, 'native_booking' ); ?>><?php esc_html_e( 'Built-in booking form', 'zeventra' ); ?></option>
							<option value="external_link" <?php selected( $booking_method, 'external_link' ); ?>><?php esc_html_e( 'External booking page', 'zeventra' ); ?></option>
						</select>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-external-booking-link">
						<label class="customize-control-title" for="zozo_external_booking_link"><?php esc_html_e( 'External Booking Link', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Enter the URL of the external booking page.', 'zeventra' ); ?></span>
						<input
							type="url"
							class="regular-text"
							name="zozo_external_booking_link"
							id="zozo_external_booking_link"
							value="<?php echo esc_attr( $external_booking_link ); ?>"
							placeholder="<?php echo esc_attr__( 'https://', 'zeventra' ); ?>"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-paid-fields-price">
						<label class="customize-control-title" for="zozo_ticket_price"><?php esc_html_e( 'Ticket Price', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Enter 0 for a free ticket or a positive amount for a paid ticket.', 'zeventra' ); ?></span>
						<input
							type="number"
							min="0"
							step="0.01"
							id="zozo_ticket_price"
							name="zozo_ticket_price"
							value="<?php echo esc_attr( $ticket_price ); ?>"
							placeholder="0"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-paid-fields-currency">
						<label class="customize-control-title" for="zozo_currency"><?php esc_html_e( 'Currency', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Required for paid tickets. Not needed for free tickets.', 'zeventra' ); ?></span>
						<select id="zozo_currency" name="zozo_currency">
							<option value=""><?php esc_html_e( 'Select currency', 'zeventra' ); ?></option>
							<option value="USD" <?php selected( $currency, 'USD' ); ?>>USD ($)</option>
							<option value="EUR" <?php selected( $currency, 'EUR' ); ?>>EUR (€)</option>
							<option value="GBP" <?php selected( $currency, 'GBP' ); ?>>GBP (£)</option>
							<option value="INR" <?php selected( $currency, 'INR' ); ?>>INR (₹)</option>
							<option value="AUD" <?php selected( $currency, 'AUD' ); ?>>AUD (A$)</option>
							<option value="CAD" <?php selected( $currency, 'CAD' ); ?>>CAD (C$)</option>
						</select>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-event-capacity-field">
						<label class="customize-control-title" for="zozo_event_capacity"><?php esc_html_e( 'Event Capacity', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Maximum attendees for this event. For recurring events, capacity is shared across all occurrence dates (not per date).', 'zeventra' ); ?></span>
						<input
							type="number"
							min="0"
							id="zozo_event_capacity"
							name="zozo_event_capacity"
							value="<?php echo esc_attr( $capacity ); ?>"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-max-tickets-field">
						<label class="customize-control-title" for="zozo_max_tickets"><?php esc_html_e( 'Maximum Tickets Per Booking', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Limit how many tickets one person can book at a time.', 'zeventra' ); ?></span>
						<input
							type="number"
							min="1"
							id="zozo_max_tickets"
							name="zozo_max_tickets"
							value="<?php echo esc_attr( $max_tickets ); ?>"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-booking-start-field">
						<label class="customize-control-title" for="zozo_booking_start"><?php esc_html_e( 'Booking Open Date', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Choose when ticket bookings become available.', 'zeventra' ); ?></span>
						<input
							type="datetime-local"
							id="zozo_booking_start"
							name="zozo_booking_start"
							value="<?php echo esc_attr( $booking_start ); ?>"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-booking-end-field">
						<label class="customize-control-title" for="zozo_booking_end"><?php esc_html_e( 'Booking Close Date', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Choose when ticket bookings stop.', 'zeventra' ); ?></span>
						<input
							type="datetime-local"
							id="zozo_booking_end"
							name="zozo_booking_end"
							value="<?php echo esc_attr( $booking_end ); ?>"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field" id="zozo-booking-status-field">
						<label class="customize-control-title" for="zozo_booking_status"><?php esc_html_e( 'Booking Status', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Set whether bookings are open, closed, or sold out.', 'zeventra' ); ?></span>
						<select id="zozo_booking_status" name="zozo_booking_status">
							<option value="open" <?php selected( $status, 'open' ); ?>><?php esc_html_e( 'Open', 'zeventra' ); ?></option>
							<option value="closed" <?php selected( $status, 'closed' ); ?>><?php esc_html_e( 'Closed', 'zeventra' ); ?></option>
							<option value="sold_out" <?php selected( $status, 'sold_out' ); ?>><?php esc_html_e( 'Sold Out', 'zeventra' ); ?></option>
						</select>
					</div>

				</div>
				<?php
			}

			if ( 'ticket' === $section || 'all' === $section ) {
				?>
				<div id="zozo-event-ticket-settings" class="zozo-event-ticket-settings zozo-event-booking-panel">

					<?php
					$this->render_toggle_field(
						array(
							'id'          => 'zozo_ticket_enable_qr',
							'title'       => __( 'Enable QR Code', 'zeventra' ),
							'description' => __( 'Show QR codes on attendee tickets and allow public attendee check-in. Staff scanner and booking-level tickets are not turned off by this switch.', 'zeventra' ),
							'checked'     => ( '1' === (string) $ticket_enable_qr ),
							'wrap_id'     => 'zozo-ticket-enable-qr-field',
						)
					);
					?>

					<div class="eventbuilder-control zozo-booking-field zozo-ticket-qr-fields zozo-ticket-qr-action">
						<label class="customize-control-title" for="zozo_ticket_qr_action"><?php esc_html_e( 'After Check-In', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Optional response shown after a successful public attendee QR check-in. Leave the related field empty to use the default check-in success page.', 'zeventra' ); ?></span>
						<select id="zozo_ticket_qr_action" name="zozo_ticket_qr_action">
							<option value="url" <?php selected( $ticket_qr_action, 'url' ); ?>><?php esc_html_e( 'Open URL', 'zeventra' ); ?></option>
							<option value="text" <?php selected( $ticket_qr_action, 'text' ); ?>><?php esc_html_e( 'Show Text', 'zeventra' ); ?></option>
							<option value="html" <?php selected( $ticket_qr_action, 'html' ); ?>><?php esc_html_e( 'Show HTML', 'zeventra' ); ?></option>
							<option value="file" <?php selected( $ticket_qr_action, 'file' ); ?>><?php esc_html_e( 'Download File', 'zeventra' ); ?></option>
						</select>
					</div>

					<div class="eventbuilder-control zozo-booking-field zozo-ticket-qr-fields zozo-ticket-qr-url">
						<label class="customize-control-title" for="zozo_ticket_qr_url"><?php esc_html_e( 'Check-In Redirect URL', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'URL opened after a successful public attendee check-in.', 'zeventra' ); ?></span>
						<input
							type="url"
							class="regular-text"
							id="zozo_ticket_qr_url"
							name="zozo_ticket_qr_url"
							value="<?php echo esc_attr( $ticket_qr_url ); ?>"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field zozo-ticket-qr-fields zozo-ticket-qr-text">
						<label class="customize-control-title" for="zozo_ticket_qr_text"><?php esc_html_e( 'Check-In Text', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Text shown after a successful public attendee check-in.', 'zeventra' ); ?></span>
						<textarea
							class="large-text"
							rows="5"
							id="zozo_ticket_qr_text"
							name="zozo_ticket_qr_text"><?php echo esc_textarea( $ticket_qr_text ); ?></textarea>
					</div>

					<div class="eventbuilder-control zozo-booking-field zozo-ticket-qr-fields zozo-ticket-qr-html">
						<label class="customize-control-title" for="zozo_ticket_qr_html"><?php esc_html_e( 'Check-In HTML', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'HTML content shown after a successful public attendee check-in.', 'zeventra' ); ?></span>
						<?php
						wp_editor(
							$ticket_qr_html,
							'zozo_ticket_qr_html',
							array(
								'textarea_name' => 'zozo_ticket_qr_html',
								'textarea_rows' => 8,
							)
						);
						?>
					</div>

					<div class="eventbuilder-control zozo-booking-field zozo-ticket-qr-fields zozo-ticket-qr-file">
						<label class="customize-control-title" for="zozo_ticket_qr_file"><?php esc_html_e( 'Check-In File', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'File offered for download after a successful public attendee check-in.', 'zeventra' ); ?></span>
						<input
							type="text"
							class="regular-text"
							id="zozo_ticket_qr_file"
							name="zozo_ticket_qr_file"
							value="<?php echo esc_attr( $ticket_qr_file ); ?>"
							readonly
						/>
						<button type="button" class="button zozo-upload-qr-file"><?php esc_html_e( 'Upload File', 'zeventra' ); ?></button>
						<button type="button" class="button zozo-remove-qr-file"><?php esc_html_e( 'Remove', 'zeventra' ); ?></button>
						<?php if ( ! empty( $ticket_qr_file ) ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( $ticket_qr_file ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Download File', 'zeventra' ); ?>
							</a>
						<?php endif; ?>
					</div>

					<?php
					$this->render_toggle_field(
						array(
							'id'          => 'zozo_ticket_enable_additional_info',
							'title'       => __( 'Enable Ticket Notes', 'zeventra' ),
							'description' => __( 'Print optional notes on attendee ticket PDFs. This does not add fields to the booking form.', 'zeventra' ),
							'checked'     => ( '1' === (string) $ticket_enable_info ),
							'wrap_id'     => 'zozo-ticket-enable-info-field',
						)
					);
					?>

					<div class="eventbuilder-control zozo-booking-field zozo-ticket-info-fields">
						<label class="customize-control-title" for="zozo_ticket_additional_heading"><?php esc_html_e( 'Ticket Notes Heading', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Heading shown above the notes block on the attendee ticket PDF.', 'zeventra' ); ?></span>
						<input
							type="text"
							class="regular-text"
							id="zozo_ticket_additional_heading"
							name="zozo_ticket_additional_heading"
							value="<?php echo esc_attr( $ticket_info_heading ); ?>"
						/>
					</div>

					<div class="eventbuilder-control zozo-booking-field zozo-ticket-info-fields">
						<label class="customize-control-title" for="zozo_ticket_additional_content"><?php esc_html_e( 'Ticket Notes Content', 'zeventra' ); ?></label>
						<span class="description customize-control-description"><?php esc_html_e( 'Notes or instructions printed on the attendee ticket PDF (for example entry rules or venue tips).', 'zeventra' ); ?></span>
						<?php
						wp_editor(
							$ticket_info_content,
							'zozo_ticket_additional_content',
							array(
								'textarea_name' => 'zozo_ticket_additional_content',
								'textarea_rows' => 8,
							)
						);
						?>
					</div>

				</div>
				<?php
			}
		}

		/**
		 * Render a framework-style on/off switch that posts like a checkbox.
		 *
		 * @param array $args Field args.
		 * @return void
		 */
		private function render_toggle_field( $args ) {
			$id      = isset( $args['id'] ) ? (string) $args['id'] : '';
			$title   = isset( $args['title'] ) ? (string) $args['title'] : '';
			$desc    = isset( $args['description'] ) ? (string) $args['description'] : '';
			$checked = ! empty( $args['checked'] );
			$wrap_id = isset( $args['wrap_id'] ) ? (string) $args['wrap_id'] : '';
			$core    = isset( $args['core'] ) ? (string) $args['core'] : '';

			?>
			<div
				class="eventbuilder-control zozo-booking-field"
				<?php echo '' !== $wrap_id ? 'id="' . esc_attr( $wrap_id ) . '"' : ''; ?>
				<?php echo '' !== $core ? 'data-booking-core="' . esc_attr( $core ) . '"' : ''; ?>
			>
				<div class="checkbox_switch">
					<?php if ( '' !== $title ) : ?>
						<label class="customize-control-title" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
					<?php endif; ?>
					<?php if ( '' !== $desc ) : ?>
						<span class="description customize-control-description"><?php echo esc_html( $desc ); ?></span>
					<?php endif; ?>
					<div class="eventbuilder-switch">
						<input
							type="checkbox"
							class="onoffswitch-checkbox"
							id="<?php echo esc_attr( $id ); ?>"
							name="<?php echo esc_attr( $id ); ?>"
							value="1"
							<?php checked( $checked ); ?>
						/>
						<span class="slider round"></span>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Save metabox.
		 *
		 * @param int $post_id Post ID.
		 *
		 * @return void
		 */
		public function save_metabox( $post_id ) {

			if (
				! isset( $_POST['zozo_event_booking_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field(
						wp_unslash(
							$_POST['zozo_event_booking_nonce']
						)
					),
					'zozo_event_booking_nonce'
				)
			) {
				return;
			}

			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
				return;
			}

			if ( 'zozo_event' !== get_post_type( $post_id ) ) {
				return;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			update_post_meta(
				$post_id,
				'_zozo_enable_booking',
				isset( $_POST['zozo_enable_booking'] ) ? '1' : '0'
			);

			$booking_method = isset( $_POST['zozo_booking_method'] )
				? sanitize_key( wp_unslash( $_POST['zozo_booking_method'] ) )
				: 'native_booking';

			if ( ! in_array( $booking_method, array( 'native_booking', 'external_link' ), true ) ) {
				$booking_method = 'native_booking';
			}

			update_post_meta(
				$post_id,
				'_zozo_booking_method',
				$booking_method
			);

			$external_booking_link = isset( $_POST['zozo_external_booking_link'] )
				? esc_url_raw( wp_unslash( $_POST['zozo_external_booking_link'] ) )
				: '';

			update_post_meta(
				$post_id,
				'_zozo_external_booking_link',
				$external_booking_link
			);

			update_post_meta(
				$post_id,
				'_zozo_event_capacity',
				isset( $_POST['zozo_event_capacity'] )
					? absint( wp_unslash( $_POST['zozo_event_capacity'] ) )
					: 0
			);

			$ticket_price = isset( $_POST['zozo_ticket_price'] )
				? floatval( wp_unslash( $_POST['zozo_ticket_price'] ) )
				: 0.0;

			if ( $ticket_price < 0 ) {
				$ticket_price = 0.0;
			}

			update_post_meta(
				$post_id,
				'_zozo_ticket_price',
				$ticket_price
			);

			$currency = isset( $_POST['zozo_currency'] )
				? sanitize_text_field( wp_unslash( $_POST['zozo_currency'] ) )
				: '';

			if ( $ticket_price > 0 && '' === $currency ) {
				$currency = 'USD';
			}

			update_post_meta(
				$post_id,
				'_zozo_currency',
				$currency
			);

			$max_tickets = isset( $_POST['zozo_max_tickets'] )
				? sanitize_text_field( wp_unslash( $_POST['zozo_max_tickets'] ) )
				: '';

			if ( '' !== $max_tickets ) {

				update_post_meta(
					$post_id,
					'_zozo_max_tickets',
					absint( $max_tickets )
				);

			} else {

				delete_post_meta(
					$post_id,
					'_zozo_max_tickets'
				);

			}

			update_post_meta(
				$post_id,
				'_zozo_booking_start',
				isset( $_POST['zozo_booking_start'] )
					? sanitize_text_field(
						wp_unslash(
							$_POST['zozo_booking_start']
						)
					)
					: ''
			);

			update_post_meta(
				$post_id,
				'_zozo_booking_end',
				isset( $_POST['zozo_booking_end'] )
					? sanitize_text_field(
						wp_unslash(
							$_POST['zozo_booking_end']
						)
					)
					: ''
			);

			update_post_meta(
				$post_id,
				'_zozo_booking_status',
				isset( $_POST['zozo_booking_status'] )
					? sanitize_key(
						wp_unslash(
							$_POST['zozo_booking_status']
						)
					)
					: 'open'
			);

			// Waitlist UI removed (no runtime consumer). Do not overwrite
			// existing _zozo_enable_waitlist meta when the field is absent.

			update_post_meta(
				$post_id,
				'_zozo_ticket_enable_qr',
				isset( $_POST['zozo_ticket_enable_qr'] ) ? '1' : '0'
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_qr_action',
				sanitize_text_field(
					wp_unslash( $_POST['zozo_ticket_qr_action'] ?? 'url' )
				)
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_qr_url',
				esc_url_raw(
					wp_unslash( $_POST['zozo_ticket_qr_url'] ?? '' )
				)
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_qr_text',
				sanitize_textarea_field(
					wp_unslash( $_POST['zozo_ticket_qr_text'] ?? '' )
				)
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_qr_html',
				wp_kses_post(
					wp_unslash( $_POST['zozo_ticket_qr_html'] ?? '' )
				)
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_qr_file',
				esc_url_raw(
					wp_unslash( $_POST['zozo_ticket_qr_file'] ?? '' )
				)
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_enable_additional_info',
				isset( $_POST['zozo_ticket_enable_additional_info'] ) ? '1' : '0'
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_additional_heading',
				sanitize_text_field(
					wp_unslash( $_POST['zozo_ticket_additional_heading'] ?? '' )
				)
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_additional_content',
				wp_kses_post(
					wp_unslash( $_POST['zozo_ticket_additional_content'] ?? '' )
				)
			);
		}
	}

	new Zeventra_EB_Event_Booking_Metabox();
}
