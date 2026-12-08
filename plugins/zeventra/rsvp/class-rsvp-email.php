<?php
/**
 * RSVP confirmation emails.
 *
 * Reuses the same wp_mail + HTML wrapper pattern as booking emails.
 * Does not create tickets, bookings, or capacity holds.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_RSVP_Email' ) ) {

	/**
	 * Sends RSVP confirmation emails.
	 */
	class Zeventra_EB_RSVP_Email {

		/**
		 * Constructor — listen for create/update email requests.
		 */
		public function __construct() {
			add_action( 'zozo_rsvp_send_confirmation', array( $this, 'send_confirmation' ), 10, 2 );
		}

		/**
		 * HTML email headers.
		 *
		 * @return string[]
		 */
		private function get_headers() {
			return array(
				'Content-Type: text/html; charset=UTF-8',
			);
		}

		/**
		 * Simple HTML wrapper (mirrors booking email style).
		 *
		 * @param string $title Title.
		 * @param string $content Body HTML.
		 * @return string
		 */
		private function email_template( $title, $content ) {
			ob_start();
			?>
			<div style="max-width:600px;margin:0 auto;font-family:Arial,sans-serif;">
				<div style="background:#2271b1;padding:20px;color:#fff;">
					<h2 style="margin:0;text-align:center;">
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
		 * Organizer / site contact for corrections.
		 *
		 * @return string
		 */
		private function get_contact_email() {
			$contact = '';
			if ( class_exists( '\Zeventra\Helper' ) ) {
				$contact = (string) \Zeventra\Helper::get_options( 'zozo_refund_email', '' );
			}
			$contact = sanitize_email( $contact );
			if ( '' === $contact ) {
				$contact = sanitize_email( get_option( 'admin_email' ) );
			}
			return $contact;
		}

		/**
		 * Event location label from taxonomy when available.
		 *
		 * @param int $event_id Event ID.
		 * @return string
		 */
		private function get_event_location( $event_id ) {
			if ( function_exists( 'zozo_eb_get_event_location_label' ) ) {
				return zozo_eb_get_event_location_label( $event_id );
			}
			$terms = get_the_terms( $event_id, 'zozo_location' );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				$text = get_post_meta( $event_id, '_zozo_location', true );
				return is_string( $text ) ? trim( $text ) : '';
			}
			return (string) $terms[0]->name;
		}

		/**
		 * Format event date/time summary.
		 *
		 * @param int $event_id Event ID.
		 * @return string
		 */
		private function get_event_when( $event_id ) {
			$start_date = (string) get_post_meta( $event_id, '_zozo_start_date', true );
			$end_date   = (string) get_post_meta( $event_id, '_zozo_end_date', true );
			$start_time = (string) get_post_meta( $event_id, '_zozo_start_time', true );
			$end_time   = (string) get_post_meta( $event_id, '_zozo_end_time', true );

			$parts = array();
			if ( '' !== $start_date ) {
				$parts[] = $start_date . ( '' !== $end_date && $end_date !== $start_date ? ' – ' . $end_date : '' );
			}
			if ( '' !== $start_time ) {
				$parts[] = $start_time . ( '' !== $end_time ? ' – ' . $end_time : '' );
			}
			return implode( ', ', $parts );
		}

		/**
		 * Send confirmation for a saved RSVP.
		 *
		 * Skips when the last emailed response matches the current response
		 * (identical resubmission). Stores delivery status on the RSVP post.
		 *
		 * @param int    $rsvp_id RSVP ID.
		 * @param string $reason  created|updated.
		 * @return bool Whether wp_mail reported success.
		 */
		public function send_confirmation( $rsvp_id, $reason = 'created' ) {
			$rsvp_id = absint( $rsvp_id );
			if ( ! $rsvp_id || Zeventra_EB_RSVP_CPT::POST_TYPE !== get_post_type( $rsvp_id ) ) {
				return false;
			}

			$email    = sanitize_email( get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_EMAIL, true ) );
			$name     = sanitize_text_field( get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_NAME, true ) );
			$response = sanitize_key( get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_RESPONSE, true ) );
			$event_id = absint( get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_EVENT_ID, true ) );
			$last     = (string) get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_LAST_EMAILED, true );

			if ( '' === $email || ! is_email( $email ) || ! $event_id ) {
				return false;
			}

			// Identical resubmit: do not send another email for the same response.
			if ( '' !== $last && $last === $response ) {
				return false;
			}

			$response_label = Zeventra_EB_RSVP_CPT::resolve_response_label( $response, $event_id, $rsvp_id );
			$event_title = function_exists( 'zozo_eb_get_plain_post_title' )
				? zozo_eb_get_plain_post_title( $event_id )
				: get_the_title( $event_id );
			$when        = $this->get_event_when( $event_id );
			$location    = $this->get_event_location( $event_id );
			$contact     = $this->get_contact_email();

			$title = ( 'updated' === $reason )
				? __( 'RSVP updated', 'zeventra' )
				: __( 'RSVP confirmation', 'zeventra' );

			$event_image = get_the_post_thumbnail_url( $event_id, 'large' );

			ob_start();
			?>
			<div style="font-family:Arial,Helvetica,sans-serif;color:#243247;">
				<p style="font-size:15px;line-height:1.7;margin:0 0 12px;">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: name */
							__( 'Hello %s,', 'zeventra' ),
							$name ? $name : __( 'Guest', 'zeventra' )
						)
					);
					?>
				</p>
				<p style="font-size:15px;line-height:1.7;margin:0 0 22px;">
					<?php echo esc_html__( 'This message confirms your RSVP for the event below. This is an RSVP only — it is not a paid ticket, booking confirmation, or guaranteed entry.', 'zeventra' ); ?>
				</p>
				<?php if ( $event_image ) : ?>
					<div style="margin:0;text-align:center;">
						<img src="<?php echo esc_url( $event_image ); ?>" alt="<?php echo esc_attr( $event_title ); ?>" width="560" style="display:block;width:100%;max-width:560px;height:auto;margin:0 auto;border:0;border-radius:10px 10px 0 0;">
					</div>
				<?php endif; ?>
				<div style="border:1px solid #e5eaf1;border-width:0 1px 1px 1px;border-radius:0 0 10px 10px;padding:22px;margin:0 0 24px;">
					<h2 style="font-size:18px;line-height:1.4;color:#172b4d;margin:0 0 16px;">
						<?php echo esc_html__( 'Your RSVP Details', 'zeventra' ); ?>
					</h2>
					<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
						<?php
						$details = array(
							__( 'Event', 'zeventra' )         => $event_title ? $event_title : '—',
							__( 'Your response', 'zeventra' ) => $response_label ? $response_label : '—',
						);
						if ( '' !== $when ) {
							$details[ __( 'When', 'zeventra' ) ] = $when;
						}
						if ( '' !== $location ) {
							$details[ __( 'Where', 'zeventra' ) ] = $location;
						}
						$last_index = count( $details ) - 1;
						$index      = 0;
						foreach ( $details as $label => $value ) :
							$border_style = ( $index < $last_index ) ? 'border-bottom:1px solid #edf0f5;' : '';
							?>
							<tr>
								<td style="width:38%;padding:12px 8px 12px 0;<?php echo esc_attr( $border_style ); ?>color:#64748b;font-size:14px;vertical-align:top;">
									<?php echo esc_html( $label ); ?>
								</td>
								<td style="padding:12px 0;<?php echo esc_attr( $border_style ); ?>color:#172b4d;font-size:14px;font-weight:600;vertical-align:top;">
									<?php echo esc_html( $value ); ?>
								</td>
							</tr>
							<?php
							$index++;
						endforeach;
						?>
					</table>
				</div>
				<?php if ( '' !== $contact ) : ?>
					<p style="font-size:13px;line-height:1.7;color:#64748b;margin:0;">
						<?php echo esc_html__( 'If something looks incorrect, please contact the organizer at:', 'zeventra' ); ?>
						<a href="mailto:<?php echo esc_attr( $contact ); ?>" style="color:#2271b1;text-decoration:underline;"><?php echo esc_html( $contact ); ?></a>
					</p>
				<?php endif; ?>
			</div>
			<?php
			$body = ob_get_clean();

			$subject = sprintf(
				/* translators: 1: event title, 2: Yes/Maybe/No */
				__( 'RSVP %2$s — %1$s', 'zeventra' ),
				$event_title,
				$response_label
			);

			$sent = wp_mail(
				$email,
				$subject,
				$this->email_template( $title, $body ),
				$this->get_headers()
			);

			update_post_meta(
				$rsvp_id,
				Zeventra_EB_RSVP_CPT::META_EMAIL_STATUS,
				$sent ? 'sent' : 'failed'
			);

			if ( $sent ) {
				update_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_LAST_EMAILED, $response );
			}

			/**
			 * After RSVP confirmation mail attempt.
			 *
			 * @param int  $rsvp_id RSVP ID.
			 * @param bool $sent    Whether wp_mail returned true.
			 */
			do_action( 'zozo_rsvp_confirmation_mail_result', $rsvp_id, (bool) $sent );

			return (bool) $sent;
		}
	}

	new Zeventra_EB_RSVP_Email();
}
