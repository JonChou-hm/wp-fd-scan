<?php
/**
 * Booking Email Handler
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Email' ) ) {

	class Zeventra_EB_Booking_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'zozo_booking_created',
				array(
					$this,
					'send_booking_confirmation'
				),
				50,
				1
			);

			add_action(
				'zozo_booking_cancelled',
				array(
					$this,
					'send_booking_cancelled'
				),
				10,
				1
			);

			add_action(
				'zozo_booking_refunded',
				array(
					$this,
					'send_booking_refunded',
				),
				10,
				1
			);

			add_action(
				'zozo_booking_checkedin',
				array(
					$this,
					'send_checkin_email'
				),
				10,
				1
			);

			add_action(
				'zozo_attendee_checkedin',
				array(
					$this,
					'send_attendee_checkin_email'
				),
				10,
				2
			);

			add_action(
				'zozo_booking_created',
				array(
					$this,
					'send_attendee_tickets'
				),
				60,
				1
			);
		}

		/**
		 * Email headers.
		 *
		 * @return array
		 */
		private function get_headers() {

			return array(
				'Content-Type: text/html; charset=UTF-8',
			);
		}

		/**
		 * Site email.
		 *
		 * @return string
		 */
		private function get_from_email() {

			return sanitize_email(
				get_option(
					'admin_email'
				)
			);
		}

		/**
		 * Email wrapper.
		 *
		 * @param string $title Title.
		 * @param string $content Content.
		 *
		 * @return string
		 */
		private function email_template(
			$title,
			$content
		) {

			ob_start();
			?>

			<div style="max-width:600px;margin:0 auto;font-family:Arial,sans-serif;">

				<div style="background:#2271b1;padding:20px;color:#fff;">

					<h2 style="margin:0;text-align:center">
						<?php echo esc_html( $title ); ?>
					</h2>

				</div>

				<div style="padding:20px;background:#ffffff;">

					<?php echo wp_kses_post( $content ); ?>

				</div>

			</div>

			<?php
			return ob_get_clean();
		}

		/**
		 * Booking confirmation.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return void
		 */
        public function send_booking_confirmation( $booking_id ) {
        
        	$email = sanitize_email(
        		get_post_meta( $booking_id, '_zozo_customer_email', true )
        	);
        
        	if ( empty( $email ) || ! is_email( $email ) ) {
        		return;
        	}
        
        	$name = sanitize_text_field(
        		get_post_meta( $booking_id, '_zozo_customer_name', true )
        	);
        
        	$event_id = absint(
        		get_post_meta( $booking_id, '_zozo_event_id', true )
        	);
        
        	$event_title = zozo_eb_get_plain_post_title( $event_id );
        	$event_title = $event_title ? $event_title : __( 'Your Event', 'zeventra' );
        
        	$qty = absint(
        		get_post_meta( $booking_id, '_zozo_ticket_qty', true )
        	);
        
        	$reference = sanitize_text_field(
        		get_post_meta( $booking_id, '_zozo_booking_reference', true )
        	);
        
        	$subject = sprintf(
        		/* translators: %s: Event title. */
        		__( 'Booking Confirmed - %s', 'zeventra' ),
        		$event_title
        	);
        
        	$content  = '<div style="font-family:Arial,Helvetica,sans-serif;color:#243247;">';
        
        	$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 12px;">'
        		. sprintf(
        			/* translators: %s: Customer name. */
        			esc_html__( 'Hello', 'zeventra' ) . '<strong>%s</strong>' . ' ,',
        			esc_html( $name ? $name : __( 'Guest', 'zeventra' ) )
        		)
        		. '</p>';
        
        	$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 22px;">'
        		. esc_html__( 'Your booking is confirmed! We look forward to seeing you at the event.', 'zeventra' )
        		. '</p>';
        
        	// Event featured image.
        	$event_image = $event_id
        		? get_the_post_thumbnail_url( $event_id, 'large' )
        		: '';
        
        	if ( $event_image ) {
        		$content .= '<div style="margin:0;text-align:center;">'
        			. '<img src="' . esc_url( $event_image ) . '" alt="' . esc_attr( $event_title ) . '" width="560" style="display:block;width:100%;max-width:560px;height:auto;margin:0 auto;border:0;border-radius:10px 10px 0 0;">'
        			. '</div>';
        	}
        
        	// Booking details card.
        	$content .= '<div style="border:1px solid #e5eaf1;border-width: 0 1px 1px 1px;border-radius:0 0 10px 10px;padding:22px;margin:0 0 24px;">';
        
        	$content .= '<h2 style="font-size:18px;line-height:1.4;color:#172b4d;margin:0 0 16px;">'
        		. esc_html__( 'Your Booking Details', 'zeventra' )
        		. '</h2>';
        
        	$content .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">';
        
        	$details = array(
        		__( 'Booking Reference', 'zeventra' ) => $reference ? $reference : '—',
        		__( 'Event', 'zeventra' )             => $event_title,
        		__( 'Tickets', 'zeventra' )           => (string) $qty,
        	);
        
            $last_index = count( $details ) - 1;
            $index      = 0;
            
            foreach ( $details as $label => $value ) {
                $border_style = ( $index < $last_index ) ? 'border-bottom:1px solid #edf0f5;' : '';
                $content .= '<tr>'
                    . '<td style="width:38%;padding:12px 8px 12px 0;' . $border_style . 'color:#64748b;font-size:14px;vertical-align:top;">'
                    . esc_html( $label )
                    . '</td>'
                    . '<td style="padding:12px 0;' . $border_style . 'color:#172b4d;font-size:14px;font-weight:600;vertical-align:top;">'
                    . esc_html( $value )
                    . '</td>'
                    . '</tr>';
                $index++;
            }
        
        	$content .= '</table></div>';
        
        	/*
        	 * PDF ticket generation.
        	 */
        	$pdf_url  = '';
        	$pdf_path = '';
        
        	if ( class_exists( 'Zeventra_EB_Booking_Ticket_PDF' ) ) {
        
        		$pdf_generator = new Zeventra_EB_Booking_Ticket_PDF( false );
        		$pdf_generator->generate_ticket( $booking_id );
        
        		$pdf_url  = Zeventra_EB_Booking_Ticket_PDF::get_pdf_url( $booking_id );
        		$pdf_path = Zeventra_EB_Booking_Ticket_PDF::get_pdf_path( $booking_id );
        
        		if ( ! empty( $pdf_url ) ) {
        			$content .= '<div style="text-align:center;margin:0 0 22px;">';
        
        			$content .= '<h3 style="font-size:17px;color:#172b4d;margin:0 0 8px;">'
        				. esc_html__( 'Your Event Ticket', 'zeventra' )
        				. '</h3>';
        
        			$content .= '<p style="font-size:14px;line-height:1.6;color:#526175;margin:0 0 18px;">'
        				. esc_html__( 'Your ticket is ready. Download the PDF and keep it available for event check-in.', 'zeventra' )
        				. '</p>';
        
        			$content .= '<p style="margin:0;">'
        				. '<a href="' . esc_url( $pdf_url ) . '" style="background:#2271b1;color:#ffffff;padding:14px 24px;text-decoration:none;border-radius:6px;display:inline-block;font-size:14px;font-weight:bold;">'
        				. esc_html__( 'Download Ticket PDF', 'zeventra' )
        				. '</a></p>';
        
        			$content .= '</div>';
        		}
        	}
        
        	$content .= '</div>';
        
        	$attachments = array();
        
        	if ( ! empty( $pdf_path ) && is_readable( $pdf_path ) ) {
        		$attachments[] = $pdf_path;
        	}
        
        	wp_mail(
        		$email,
        		$subject,
        		$this->email_template(
        			__( 'Booking Confirmation', 'zeventra' ),
        			$content
        		),
        		$this->get_headers(),
        		$attachments
        	);
        }

        public function send_attendee_tickets( $booking_id ) {
        
        	if ( ! class_exists( 'Zeventra_EB_Attendee_Fields' ) ) {
        		return;
        	}
        
        	$attendees = Zeventra_EB_Attendee_Fields::get_booking_attendees( $booking_id );
        
        	if ( empty( $attendees ) ) {
        		return;
        	}
        
        	foreach ( $attendees as $attendee ) {
        
        		$attendee_id = absint( $attendee->ID );
        
        		$email = sanitize_email(
        			get_post_meta( $attendee_id, '_zozo_attendee_email', true )
        		);
        
        		if ( empty( $email ) || ! is_email( $email ) ) {
        			continue;
        		}
        
        		$name = sanitize_text_field(
        			get_post_meta( $attendee_id, '_zozo_attendee_name', true )
        		);
        
        		$event_id = absint(
        			get_post_meta( $attendee_id, '_zozo_event_id', true )
        		);
        
        		$event_title = zozo_eb_get_plain_post_title( $event_id );
        		$event_title = $event_title ? $event_title : __( 'Your Event', 'zeventra' );
        
        		$event_image = $event_id
        			? get_the_post_thumbnail_url( $event_id, 'large' )
        			: '';
        
        		$pdf_path = '';
        		$pdf_url  = '';
        
        		if ( class_exists( 'Zeventra_EB_Attendee_Ticket_PDF' ) ) {
        
        			$pdf = new Zeventra_EB_Attendee_Ticket_PDF( false );
        			$pdf->generate_ticket( $attendee_id );
        
        			$pdf_path = Zeventra_EB_Attendee_Ticket_PDF::get_pdf_path( $attendee_id );
        			$pdf_url  = Zeventra_EB_Attendee_Ticket_PDF::get_pdf_url( $attendee_id );
        		}
        
        		$attachments = array();
        
        		if ( ! empty( $pdf_path ) && is_readable( $pdf_path ) ) {
        			$attachments[] = $pdf_path;
        		}
        
        		$subject = sprintf(
        			/* translators: %s: Event title. */
        			__( 'Your Attendee Ticket - %s', 'zeventra' ),
        			$event_title
        		);
        
        		$content  = '<div style="font-family:Arial,Helvetica,sans-serif;color:#243247;">';
        
        		$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 12px;">'
        			. sprintf(
        				/* translators: %s: Attendee name. */
        				esc_html__( 'Hello %s,', 'zeventra' ),
        				'<strong>' . esc_html( $name ? $name : __( 'Attendee', 'zeventra' ) ) . '</strong>'
        			)
        			. '</p>';
        
        		$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 22px;">'
        			. sprintf(
        				/* translators: %s: Event title. */
        				esc_html__( 'Your attendee ticket for %s is ready.', 'zeventra' ),
        				'<strong>' . esc_html( $event_title ) . '</strong>'
        			)
        			. '</p>';
        
        		// Event featured image.
        		if ( $event_image ) {
        			$content .= '<div style="margin:0;text-align:center;">'
        				. '<img src="' . esc_url( $event_image ) . '" alt="' . esc_attr( $event_title ) . '" width="560" style="display:block;width:100%;max-width:560px;height:auto;margin:0 auto;border:0;border-radius:10px 10px 0 0;">'
        				. '</div>';
        		}
        
        		// Ticket information.
        		$content .= '<div style="border:1px solid #e5eaf1;border-width: 0 1px 1px 1px;border-radius:0 0 10px 10px;padding:22px;margin:0 0 24px;">';
        
        		$content .= '<h2 style="font-size:18px;line-height:1.4;color:#172b4d;margin:0 0 12px;">'
        			. esc_html__( 'Your Event Ticket', 'zeventra' )
        			. '</h2>';
        
        		$content .= '<p style="font-size:14px;line-height:1.7;color:#526175;margin:0;">'
        			. esc_html__( 'Please keep your ticket PDF available and present it at the event entrance for check-in.', 'zeventra' )
        			. '</p>';
        
        		$content .= '</div>';
        
        		// Ticket download button.
        		if ( ! empty( $pdf_url ) ) {
        			$content .= '<p style="text-align:center;margin:0 0 24px;">'
        				. '<a href="' . esc_url( $pdf_url ) . '" style="background:#2271b1;color:#ffffff;padding:14px 24px;text-decoration:none;border-radius:6px;display:inline-block;font-size:14px;font-weight:bold;">'
        				. esc_html__( 'Download Ticket PDF', 'zeventra' )
        				. '</a></p>';
        		}
        
        		$content .= '</div>';
        
        		wp_mail(
        			$email,
        			$subject,
        			$this->email_template(
        				__( 'Attendee Ticket', 'zeventra' ),
        				$content
        			),
        			$this->get_headers(),
        			$attachments
        		);
        	}
        }

		/**
		 * Booking cancelled.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return void
		 */
		public function send_booking_cancelled(
			$booking_id
		) {

			$email = sanitize_email(
				get_post_meta(
					$booking_id,
					'_zozo_customer_email',
					true
				)
			);

			if ( empty( $email ) ) {
				return;
			}

			$name = sanitize_text_field(
				get_post_meta( $booking_id, '_zozo_customer_name', true )
			);

			$event_id = absint(
				get_post_meta( $booking_id, '_zozo_event_id', true )
			);

			$event_title = zozo_eb_get_plain_post_title( $event_id );
			$event_title = $event_title ? $event_title : __( 'Your Event', 'zeventra' );

			$reference = sanitize_text_field(
				get_post_meta( $booking_id, '_zozo_booking_reference', true )
			);

			$event_image = $event_id
				? get_the_post_thumbnail_url( $event_id, 'large' )
				: '';

			$subject = sprintf(
				/* translators: %s: Event title. */
				__( 'Booking Cancelled - %s', 'zeventra' ),
				$event_title
			);

			$content  = '<div style="font-family:Arial,Helvetica,sans-serif;color:#243247;">';

			$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 12px;">'
				. sprintf(
					/* translators: %s: Customer name. */
					esc_html__( 'Hello %s,', 'zeventra' ),
					esc_html( $name ? $name : __( 'Guest', 'zeventra' ) )
				)
				. '</p>';

			$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 22px;">'
				. esc_html__( 'Your booking has been cancelled.', 'zeventra' )
				. '</p>';

			if ( $event_image ) {
				$content .= '<div style="margin:0;text-align:center;">'
					. '<img src="' . esc_url( $event_image ) . '" alt="' . esc_attr( $event_title ) . '" width="560" style="display:block;width:100%;max-width:560px;height:auto;margin:0 auto;border:0;border-radius:10px 10px 0 0;">'
					. '</div>';
			}

			$content .= '<div style="border:1px solid #e5eaf1;border-width:0 1px 1px 1px;border-radius:0 0 10px 10px;padding:22px;margin:0 0 24px;">';

			$content .= '<h2 style="font-size:18px;line-height:1.4;color:#172b4d;margin:0 0 16px;">'
				. esc_html__( 'Cancelled Booking', 'zeventra' )
				. '</h2>';

			$content .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">';

			$details = array(
				__( 'Booking Reference', 'zeventra' ) => $reference ? $reference : '—',
				__( 'Event', 'zeventra' )             => $event_title,
				__( 'Status', 'zeventra' )            => __( 'Cancelled', 'zeventra' ),
			);

			$last_index = count( $details ) - 1;
			$index      = 0;

			foreach ( $details as $label => $value ) {
				$border_style = ( $index < $last_index ) ? 'border-bottom:1px solid #edf0f5;' : '';
				$content     .= '<tr>'
					. '<td style="width:38%;padding:12px 8px 12px 0;' . $border_style . 'color:#64748b;font-size:14px;vertical-align:top;">'
					. esc_html( $label )
					. '</td>'
					. '<td style="padding:12px 0;' . $border_style . 'color:#172b4d;font-size:14px;font-weight:600;vertical-align:top;">'
					. esc_html( $value )
					. '</td>'
					. '</tr>';
				$index++;
			}

			$content .= '</table></div>';

			$content .= '<p style="font-size:13px;line-height:1.7;color:#64748b;margin:0;">'
				. esc_html__( 'If you have questions about this cancellation, please contact the event organizer.', 'zeventra' )
				. '</p>';

			$content .= '</div>';

			wp_mail(
				$email,
				$subject,
				$this->email_template(
					__( 'Booking Cancelled', 'zeventra' ),
					$content
				),
				$this->get_headers()
			);
		}

		/**
		 * Customer refund notification (full refund only).
		 *
		 * Idempotent via `_zozo_refund_email_sent`. Triggered by
		 * `zozo_booking_refunded` from Stripe webhook or WP refund sync.
		 *
		 * @param int $booking_id Booking ID.
		 * @return void
		 */
        public function send_booking_refunded( $booking_id ) {
        
        	$booking_id = absint( $booking_id );
        
        	if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
        		return;
        	}
        
        	if ( '1' === (string) get_post_meta( $booking_id, '_zozo_refund_email_sent', true ) ) {
        		return;
        	}
        
        	$payment_status = class_exists( 'Zeventra_EB_Booking_Payment' )
        		? Zeventra_EB_Booking_Payment::get_status( $booking_id )
        		: (string) get_post_meta( $booking_id, '_zozo_payment_status', true );
        
        	if ( 'refunded' !== $payment_status && 'refunded' !== get_post_status( $booking_id ) ) {
        		return;
        	}
        
        	$email = sanitize_email(
        		get_post_meta( $booking_id, '_zozo_customer_email', true )
        	);
        
        	if ( '' === $email || ! is_email( $email ) ) {
        		return;
        	}
        
        	$name = sanitize_text_field(
        		get_post_meta( $booking_id, '_zozo_customer_name', true )
        	);
        
        	$event_id = absint(
        		get_post_meta( $booking_id, '_zozo_event_id', true )
        	);
        
        	$event_title = zozo_eb_get_plain_post_title( $event_id );
        	$event_title = $event_title ? $event_title : __( 'Your Event', 'zeventra' );
        
        	$event_image = $event_id
        		? get_the_post_thumbnail_url( $event_id, 'large' )
        		: '';
        
        	$qty = absint(
        		get_post_meta( $booking_id, '_zozo_ticket_qty', true )
        	);
        
        	$refund_amount = class_exists( 'Zeventra_EB_Booking_Payment' )
        		? Zeventra_EB_Booking_Payment::get_refunded_amount( $booking_id )
        		: (float) get_post_meta( $booking_id, '_zozo_refund_amount', true );
        
        	$payment_method = sanitize_text_field(
        		(string) get_post_meta( $booking_id, '_zozo_payment_method', true )
        	);
        
        	$transaction_id = sanitize_text_field(
        		(string) get_post_meta( $booking_id, '_zozo_transaction_id', true )
        	);
        
        	$reference = sanitize_text_field(
        		(string) get_post_meta( $booking_id, '_zozo_booking_reference', true )
        	);
        
        	$subject = sprintf(
        		/* translators: %s: Event title. */
        		__( 'Booking Refunded - %s', 'zeventra' ),
        		wp_strip_all_tags( $event_title )
        	);
        
        	$content  = '<div style="font-family:Arial,Helvetica,sans-serif;color:#243247;">';
        
        	$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 12px;">'
        		. sprintf(
        			/* translators: %s: Customer name. */
        			esc_html__( 'Hello %s,', 'zeventra' ),
        			esc_html( $name ? $name : __( 'Customer', 'zeventra' ) )
        		)
        		. '</p>';
        
        	$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 22px;">'
        		. esc_html__( 'Your booking has been marked as refunded and is no longer active. Please review the refund details below.', 'zeventra' )
        		. '</p>';
        
        	// Event featured image.
        	if ( $event_image ) {
        		$content .= '<div style="margin:0 0 24px;text-align:center;">'
        			. '<img src="' . esc_url( $event_image ) . '" alt="' . esc_attr( $event_title ) . '" width="560" style="display:block;width:100%;max-width:560px;height:auto;margin:0 auto;border:0;border-radius:10px;">'
        			. '</div>';
        	}
        
        	// Refund status badge.
        	$content .= '<p style="margin:0 0 20px;">'
        		. '<span style="display:inline-block;background:#fff7ed;color:#9a3412;border:1px solid #fed7aa;padding:7px 12px;border-radius:20px;font-size:12px;font-weight:bold;">'
        		. esc_html__( 'BOOKING REFUNDED', 'zeventra' )
        		. '</span></p>';
        
        	// Refund summary.
        	$content .= '<div style="border:1px solid #e5eaf1;border-radius:10px;padding:22px;margin:0 0 24px;">';
        
        	$content .= '<h2 style="font-size:18px;line-height:1.4;color:#172b4d;margin:0 0 16px;">'
        		. esc_html__( 'Refund Summary', 'zeventra' )
        		. '</h2>';
        
        	$content .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">';
        
        	$details = array(
        		__( 'Booking ID', 'zeventra' )         => '#' . $booking_id,
        		__( 'Reference', 'zeventra' )          => $reference ? $reference : '—',
        		__( 'Event', 'zeventra' )              => $event_title,
        		__( 'Tickets refunded', 'zeventra' )   => (string) $qty,
        		__( 'Refund amount', 'zeventra' )      => number_format_i18n( $refund_amount, 2 ),
        		__( 'Payment method', 'zeventra' )     => $payment_method ? ucfirst( $payment_method ) : '—',
        		__( 'Transaction / payment ID', 'zeventra' ) => $transaction_id ? $transaction_id : '—',
        		__( 'Recorded status', 'zeventra' )    => __( 'Refunded', 'zeventra' ),
        	);
        
        	$last_index = count( $details ) - 1;
        	$index      = 0;
        
        	foreach ( $details as $label => $value ) {
        
        		$border_style = ( $index < $last_index )
        			? 'border-bottom:1px solid #edf0f5;'
        			: '';
        
        		$content .= '<tr>'
        			. '<td style="width:42%;padding:12px 8px 12px 0;' . $border_style . 'color:#64748b;font-size:14px;vertical-align:top;">'
        			. esc_html( $label )
        			. '</td>'
        			. '<td style="padding:12px 0;' . $border_style . 'color:#172b4d;font-size:14px;font-weight:600;vertical-align:top;word-break:break-word;">'
        			. esc_html( $value )
        			. '</td>'
        			. '</tr>';
        
        		$index++;
        	}
        
        	$content .= '</table></div>';
        
        	// Ticket invalidation notice.
        	$content .= '<div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:16px;margin:0 0 22px;">';
        
        	$content .= '<p style="font-size:14px;line-height:1.7;color:#9a3412;font-weight:bold;margin:0 0 5px;">'
        		. esc_html__( 'Important: Your ticket is no longer valid', 'zeventra' )
        		. '</p>';
        
        	$content .= '<p style="font-size:14px;line-height:1.7;color:#7c2d12;margin:0;">'
        		. esc_html__( 'This booking is inactive, and the associated ticket cannot be used for event check-in.', 'zeventra' )
        		. '</p>';
        
        	$content .= '</div>';
        
        	$content .= '<p style="font-size:13px;line-height:1.7;color:#64748b;margin:0;">'
        		. esc_html__( 'If you have questions about this booking or the refund, please contact the event organizer.', 'zeventra' )
        		. '</p>';
        
        	$content .= '</div>';
        
        	$sent = wp_mail(
        		$email,
        		$subject,
        		$this->email_template(
        			__( 'Booking Refunded', 'zeventra' ),
        			$content
        		),
        		$this->get_headers()
        	);
        
        	if ( $sent ) {
        		update_post_meta( $booking_id, '_zozo_refund_email_sent', '1' );
        	}
        }


		/**
		 * Check-in email.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return void
		 */
		public function send_checkin_email(
			$booking_id
		) {

			$email = sanitize_email(
				get_post_meta(
					$booking_id,
					'_zozo_customer_email',
					true
				)
			);

			if ( empty( $email ) ) {
				return;
			}

			$name = sanitize_text_field(
				get_post_meta( $booking_id, '_zozo_customer_name', true )
			);

			$event_id = absint(
				get_post_meta( $booking_id, '_zozo_event_id', true )
			);

			$event_title = zozo_eb_get_plain_post_title( $event_id );
			$event_title = $event_title ? $event_title : __( 'Your Event', 'zeventra' );

			$reference = sanitize_text_field(
				get_post_meta( $booking_id, '_zozo_booking_reference', true )
			);

			$event_image = $event_id
				? get_the_post_thumbnail_url( $event_id, 'large' )
				: '';

			$subject = sprintf(
				/* translators: %s: Event title. */
				__( 'Check-In Completed - %s', 'zeventra' ),
				$event_title
			);

			$content  = '<div style="font-family:Arial,Helvetica,sans-serif;color:#243247;">';

			$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 12px;">'
				. sprintf(
					/* translators: %s: Customer name. */
					esc_html__( 'Hello %s,', 'zeventra' ),
					esc_html( $name ? $name : __( 'Guest', 'zeventra' ) )
				)
				. '</p>';

			$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 22px;">'
				. esc_html__( 'You have been successfully checked in.', 'zeventra' )
				. '</p>';

			if ( $event_image ) {
				$content .= '<div style="margin:0;text-align:center;">'
					. '<img src="' . esc_url( $event_image ) . '" alt="' . esc_attr( $event_title ) . '" width="560" style="display:block;width:100%;max-width:560px;height:auto;margin:0 auto;border:0;border-radius:10px 10px 0 0;">'
					. '</div>';
			}

			$content .= '<div style="border:1px solid #e5eaf1;border-width:0 1px 1px 1px;border-radius:0 0 10px 10px;padding:22px;margin:0 0 24px;">';

			$content .= '<h2 style="font-size:18px;line-height:1.4;color:#172b4d;margin:0 0 16px;">'
				. esc_html__( 'Check-In Details', 'zeventra' )
				. '</h2>';

			$content .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">';

			$details = array(
				__( 'Booking Reference', 'zeventra' ) => $reference ? $reference : '—',
				__( 'Event', 'zeventra' )             => $event_title,
				__( 'Status', 'zeventra' )            => __( 'Checked in', 'zeventra' ),
			);

			$last_index = count( $details ) - 1;
			$index      = 0;

			foreach ( $details as $label => $value ) {
				$border_style = ( $index < $last_index ) ? 'border-bottom:1px solid #edf0f5;' : '';
				$content     .= '<tr>'
					. '<td style="width:38%;padding:12px 8px 12px 0;' . $border_style . 'color:#64748b;font-size:14px;vertical-align:top;">'
					. esc_html( $label )
					. '</td>'
					. '<td style="padding:12px 0;' . $border_style . 'color:#172b4d;font-size:14px;font-weight:600;vertical-align:top;">'
					. esc_html( $value )
					. '</td>'
					. '</tr>';
				$index++;
			}

			$content .= '</table></div></div>';

			wp_mail(
				$email,
				$subject,
				$this->email_template(
					__( 'Check-In Successful', 'zeventra' ),
					$content
				),
				$this->get_headers()
			);
		}

		/**
		 * Attendee-level check-in email (per successful attendee QR scan).
		 *
		 * Does not fire zozo_booking_checkedin — booking-level check-in remains separate.
		 *
		 * @param int $attendee_id Attendee post ID.
		 * @param int $booking_id  Booking post ID.
		 * @return void
		 */
		public function send_attendee_checkin_email( $attendee_id, $booking_id = 0 ) {

			$attendee_id = absint( $attendee_id );
			$booking_id  = absint( $booking_id );

			if ( ! $attendee_id ) {
				return;
			}

			if ( ! $booking_id ) {
				$booking_id = absint(
					get_post_meta(
						$attendee_id,
						'_zozo_booking_id',
						true
					)
				);
			}

			if ( ! $booking_id ) {
				return;
			}

			// Already-notified guard (repeat hook invocations).
			if ( '1' === (string) get_post_meta( $attendee_id, '_zozo_checkin_email_sent', true ) ) {
				return;
			}

			$email = sanitize_email(
				get_post_meta(
					$booking_id,
					'_zozo_customer_email',
					true
				)
			);

			if ( empty( $email ) ) {
				return;
			}

			$attendee_name = sanitize_text_field(
				(string) get_post_meta(
					$attendee_id,
					'_zozo_attendee_name',
					true
				)
			);

			$customer_name = sanitize_text_field(
				(string) get_post_meta( $booking_id, '_zozo_customer_name', true )
			);

			$event_id = absint(
				get_post_meta( $booking_id, '_zozo_event_id', true )
			);

			$event_title = zozo_eb_get_plain_post_title( $event_id );
			$event_title = $event_title ? $event_title : __( 'Your Event', 'zeventra' );

			$reference = sanitize_text_field(
				get_post_meta( $booking_id, '_zozo_booking_reference', true )
			);

			$ticket_no = sanitize_text_field(
				(string) get_post_meta( $attendee_id, '_zozo_ticket_number', true )
			);

			$event_image = $event_id
				? get_the_post_thumbnail_url( $event_id, 'large' )
				: '';

			$success_message = $attendee_name
				? sprintf(
					/* translators: %s: attendee name */
					__( '%s has been successfully checked in.', 'zeventra' ),
					$attendee_name
				)
				: __(
					'You have been successfully checked in.',
					'zeventra'
				);

			$subject = sprintf(
				/* translators: %s: Event title. */
				__( 'Check-In Completed - %s', 'zeventra' ),
				$event_title
			);

			$content  = '<div style="font-family:Arial,Helvetica,sans-serif;color:#243247;">';

			$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 12px;">'
				. sprintf(
					/* translators: %s: Customer name. */
					esc_html__( 'Hello %s,', 'zeventra' ),
					esc_html( $customer_name ? $customer_name : __( 'Guest', 'zeventra' ) )
				)
				. '</p>';

			$content .= '<p style="font-size:15px;line-height:1.7;margin:0 0 22px;">'
				. esc_html( $success_message )
				. '</p>';

			if ( $event_image ) {
				$content .= '<div style="margin:0;text-align:center;">'
					. '<img src="' . esc_url( $event_image ) . '" alt="' . esc_attr( $event_title ) . '" width="560" style="display:block;width:100%;max-width:560px;height:auto;margin:0 auto;border:0;border-radius:10px 10px 0 0;">'
					. '</div>';
			}

			$content .= '<div style="border:1px solid #e5eaf1;border-width:0 1px 1px 1px;border-radius:0 0 10px 10px;padding:22px;margin:0 0 24px;">';

			$content .= '<h2 style="font-size:18px;line-height:1.4;color:#172b4d;margin:0 0 16px;">'
				. esc_html__( 'Check-In Details', 'zeventra' )
				. '</h2>';

			$content .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">';

			$details = array(
				__( 'Booking Reference', 'zeventra' ) => $reference ? $reference : '—',
				__( 'Event', 'zeventra' )             => $event_title,
			);

			if ( $attendee_name ) {
				$details[ __( 'Attendee', 'zeventra' ) ] = $attendee_name;
			}

			if ( $ticket_no ) {
				$details[ __( 'Ticket Number', 'zeventra' ) ] = $ticket_no;
			}

			$details[ __( 'Status', 'zeventra' ) ] = __( 'Checked in', 'zeventra' );

			$last_index = count( $details ) - 1;
			$index      = 0;

			foreach ( $details as $label => $value ) {
				$border_style = ( $index < $last_index ) ? 'border-bottom:1px solid #edf0f5;' : '';
				$content     .= '<tr>'
					. '<td style="width:38%;padding:12px 8px 12px 0;' . $border_style . 'color:#64748b;font-size:14px;vertical-align:top;">'
					. esc_html( $label )
					. '</td>'
					. '<td style="padding:12px 0;' . $border_style . 'color:#172b4d;font-size:14px;font-weight:600;vertical-align:top;">'
					. esc_html( $value )
					. '</td>'
					. '</tr>';
				$index++;
			}

			$content .= '</table></div></div>';

			$sent = wp_mail(
				$email,
				$subject,
				$this->email_template(
					__( 'Check-In Successful', 'zeventra' ),
					$content
				),
				$this->get_headers()
			);

			if ( $sent ) {
				update_post_meta(
					$attendee_id,
					'_zozo_checkin_email_sent',
					'1'
				);
			}
		}
	}

	new Zeventra_EB_Booking_Email();
}
