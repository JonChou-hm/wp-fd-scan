<?php
/**
 * Attendee Ticket PDF Generator
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

use Dompdf\Dompdf;
use Dompdf\Options;
use Zeventra\Helper;

if ( ! class_exists( 'Zeventra_EB_Attendee_Ticket_PDF' ) ) {

	class Zeventra_EB_Attendee_Ticket_PDF {

		/**
		 * @param bool $register_hooks Whether to register WP hooks (false for one-off generation).
		 */
		public function __construct( $register_hooks = true ) {

			if ( ! $register_hooks ) {
				return;
			}

			add_action(
				'template_redirect',
				array(
					$this,
					'handle_ticket_download_request',
				)
			);
		}

		/**
		 * Serve an attendee ticket PDF through a token- or capability-gated handler.
		 *
		 * Query: ?zozo_attendee_ticket_pdf={attendee_id}&zozo_booking_token=...
		 *
		 * @return void
		 */
		public function handle_ticket_download_request() {

			if ( ! isset( $_GET['zozo_attendee_ticket_pdf'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}

			$attendee_id = absint( wp_unslash( $_GET['zozo_attendee_ticket_pdf'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( ! $attendee_id || 'zozo_attendee' !== get_post_type( $attendee_id ) ) {
				wp_die(
					esc_html__( 'Ticket not found.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			$booking_id = absint( get_post_meta( $attendee_id, '_zozo_booking_id', true ) );

			if ( ! $this->user_can_access_attendee_pdf( $attendee_id, $booking_id ) ) {
				wp_die(
					esc_html__( 'You do not have permission to download this ticket.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			if (
				$booking_id &&
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				wp_die(
					esc_html__(
						'This booking has been refunded and the ticket is no longer available.',
						'zeventra'
					),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			$file_path = self::get_pdf_path( $attendee_id );

			if ( ! $file_path ) {
				$this->generate_ticket( $attendee_id, false );
				$file_path = self::get_pdf_path( $attendee_id );
			}

			if ( ! $file_path ) {
				wp_die(
					esc_html__( 'Ticket PDF file could not be read.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			$download    = ! isset( $_GET['zozo_ticket_inline'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$disposition = $download ? 'attachment' : 'inline';

			$this->stream_attendee_pdf( $file_path, $attendee_id, $disposition );
		}

		/**
		 * Authorize a gated attendee PDF request.
		 *
		 * @param int $attendee_id Attendee ID.
		 * @param int $booking_id  Parent booking ID.
		 * @return bool
		 */
		private function user_can_access_attendee_pdf( $attendee_id, $booking_id ) {

			$attendee_id = absint( $attendee_id );
			$booking_id  = absint( $booking_id );

			if ( is_user_logged_in() && (
				current_user_can( 'manage_options' ) ||
				current_user_can( 'edit_post', $attendee_id ) ||
				( $booking_id && current_user_can( 'edit_post', $booking_id ) )
			) ) {
				return true;
			}

			$provided = '';
			$prefixed = isset( $_GET['zozo_booking_token'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_text_field( wp_unslash( $_GET['zozo_booking_token'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: '';

			if ( '' !== $prefixed ) {
				$provided = $prefixed;
			} elseif ( isset( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$provided = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}

			$stored = $booking_id
				? (string) get_post_meta( $booking_id, '_zozo_booking_access_token', true )
				: '';

			if ( '' === $stored || '' === $provided ) {
				return false;
			}

			return hash_equals( $stored, $provided );
		}

		/**
		 * Stream an attendee ticket PDF.
		 *
		 * @param string $file_path   Absolute path under uploads.
		 * @param int    $attendee_id Attendee ID (download filename only).
		 * @param string $disposition Content-Disposition type.
		 * @return void
		 */
		private function stream_attendee_pdf( $file_path, $attendee_id, $disposition ) {

			$file_path   = wp_normalize_path( (string) $file_path );
			$attendee_id = absint( $attendee_id );
			$disposition = ( 'inline' === $disposition ) ? 'inline' : 'attachment';

			$upload   = wp_upload_dir();
			$base_dir = ! empty( $upload['basedir'] )
				? wp_normalize_path( (string) $upload['basedir'] )
				: '';
			$allowed  = '' !== $base_dir
				? wp_normalize_path( trailingslashit( $base_dir ) . 'zozo-attendee-tickets' )
				: '';

			if (
				! $file_path ||
				! is_readable( $file_path ) ||
				'' === $allowed ||
				( 0 !== strpos( $file_path, $allowed . '/' ) && $file_path !== $allowed )
			) {
				wp_die(
					esc_html__( 'Ticket PDF file could not be read.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			nocache_headers();
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: ' . $disposition . '; filename="attendee-ticket-' . $attendee_id . '.pdf"' );
			header( 'Content-Length: ' . (string) filesize( $file_path ) );
			header( 'X-Content-Type-Options: nosniff' );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream generated PDF to browser.
			readfile( $file_path );
			exit;
		}

		/**
		 * Generate attendee PDF ticket.
		 *
		 * @param int  $attendee_id Attendee ID.
		 * @param bool $force       When true, rebuild even if a cached PDF exists.
		 *
		 * @return string|false Gated download URL, or false on failure.
		 */
		public function generate_ticket(
			$attendee_id,
			$force = false
		) {
			$attendee_id = absint( $attendee_id );

			if (
				'zozo_attendee' !== get_post_type(
					$attendee_id
				)
			) {
				return false;
			}

			$booking_id = absint(
				get_post_meta( $attendee_id, '_zozo_booking_id', true )
			);

			if (
				$booking_id &&
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return false;
			}

			if ( $force ) {
				self::delete_stored_pdf( $attendee_id );
			} elseif ( self::get_pdf_path( $attendee_id ) ) {
				return self::get_pdf_url( $attendee_id );
			} else {
				self::delete_stored_pdf( $attendee_id );
			}

			if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
				return false;
			}

			$booking_id = absint(
				get_post_meta(
					$attendee_id,
					'_zozo_booking_id',
					true
				)
			);

			$event_id = absint(
				get_post_meta(
					$attendee_id,
					'_zozo_event_id',
					true
				)
			);

			// Same booking → event relationship as booking tickets.
			if ( ! $event_id && $booking_id ) {
				$event_id = absint(
					get_post_meta(
						$booking_id,
						'_zozo_event_id',
						true
					)
				);
			}

			$event_fields = class_exists( 'Zeventra_EB_Booking_Ticket_PDF' )
				? Zeventra_EB_Booking_Ticket_PDF::resolve_event_ticket_fields( $event_id, $booking_id )
				: array(
					'event_title'  => $event_id ? zozo_eb_get_plain_post_title( $event_id ) : '',
					'event_image'  => $event_id ? get_the_post_thumbnail_url( $event_id, 'large' ) : '',
					'venue'        => '',
					'event_date'   => '',
					'date_display' => '',
				);

			$enable_qr = get_post_meta(
				$event_id,
				'_zozo_ticket_enable_qr',
				true
			);

			$name = get_post_meta(
				$attendee_id,
				'_zozo_attendee_name',
				true
			);

			$email = get_post_meta(
				$attendee_id,
				'_zozo_attendee_email',
				true
			);

			$phone = get_post_meta(
				$attendee_id,
				'_zozo_attendee_phone',
				true
			);

			$ticket_number = get_post_meta(
				$attendee_id,
				'_zozo_ticket_number',
				true
			);

			$qr_path = '';

			if (
				! empty( $enable_qr ) &&
				class_exists( 'Zeventra_EB_Attendee_QR' )
			) {

				$qr_path = Zeventra_EB_Attendee_QR::get_qr_data_uri(
					$attendee_id
				);
			}

			$zozo_global_opts = get_option(
				'zozo_eventcalendar',
				array()
			);

			$refund_email = ! empty(
				$zozo_global_opts['zozo_refund_email']
			)
			? $zozo_global_opts['zozo_refund_email']
			: '';

			$refund_phone = ! empty(
				$zozo_global_opts['zozo_refund_phone']
			)
			? $zozo_global_opts['zozo_refund_phone']
			: '';

			$ticket_info_enable = get_post_meta(
				$event_id,
				'_zozo_ticket_enable_additional_info',
				true
			);

			$ticket_info_heading = get_post_meta(
				$event_id,
				'_zozo_ticket_additional_heading',
				true
			);

			$ticket_info_content = get_post_meta(
				$event_id,
				'_zozo_ticket_additional_content',
				true
			);

			$html = $this->get_ticket_html(
				array_merge(
					$event_fields,
					array(
						'attendee_id'         => $attendee_id,
						'name'                => $name,
						'email'               => $email,
						'phone'               => $phone,
						'ticket_no'           => $ticket_number,
						'qr_path'             => $qr_path,
						'enable_qr'           => $enable_qr,
						'refund_email'        => $refund_email,
						'refund_phone'        => $refund_phone,
						'ticket_info_enable'  => $ticket_info_enable,
						'ticket_info_heading' => $ticket_info_heading,
						'ticket_info_content' => $ticket_info_content,
					)
				)
			);

			$options = new Options();

			$options->set( 'isRemoteEnabled', false );
			$options->set(
				'chroot',
				ZEVENTRA_PLUGIN_DIR
			);
			$options->set( 'defaultFont', 'DejaVu Sans' );
			$options->set( 'defaultMediaType', 'print' );
			$options->set( 'dpi', 96 );
			$options->set( 'isFontSubsettingEnabled', true );

			$dompdf = new Dompdf(
				$options
			);

			$dompdf->loadHtml(
				$html
			);

			$dompdf->setPaper(
				'A4',
				'portrait'
			);

			$dompdf->render();

			$upload_dir = wp_upload_dir();
			$directory  = trailingslashit( $upload_dir['basedir'] ) . 'zozo-attendee-tickets';

			self::ensure_ticket_directory( $directory );

			$file_name = self::generate_ticket_filename();
			$file_path = trailingslashit( $directory ) . $file_name;
			$attempts  = 0;

			while ( file_exists( $file_path ) && $attempts < 5 ) {
				$file_name = self::generate_ticket_filename();
				$file_path = trailingslashit( $directory ) . $file_name;
				++$attempts;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write generated attendee ticket PDF.
			file_put_contents(
				$file_path,
				$dompdf->output()
			);

			update_post_meta(
				$attendee_id,
				'_zozo_attendee_ticket_pdf',
				sanitize_text_field( 'zozo-attendee-tickets/' . $file_name )
			);

			return self::get_pdf_url( $attendee_id );
		}

		/**
		 * Load the ticket PDF stylesheet from disk for inline embedding.
		 *
		 * @return string
		 */
		private function get_ticket_pdf_stylesheet() {

			$path = wp_normalize_path(
				ZEVENTRA_PLUGIN_DIR . 'booking-system/assets/css/ticket-pdf.css'
			);

			if ( ! is_string( $path ) || ! is_readable( $path ) ) {
				return '';
			}

			$css = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Trusted plugin stylesheet.

			return is_string( $css ) ? $css : '';
		}

		/**
		 * Directories Dompdf may read for ticket images.
		 *
		 * @return string[]
		 */
		private function get_ticket_resource_roots() {

			$roots = array(
				wp_normalize_path( ZEVENTRA_PLUGIN_DIR ),
			);

			$upload = wp_upload_dir();
			if ( ! empty( $upload['basedir'] ) ) {
				$roots[] = wp_normalize_path( $upload['basedir'] );
			}

			if ( defined( 'WP_CONTENT_DIR' ) ) {
				$roots[] = wp_normalize_path( WP_CONTENT_DIR );
			}

			return array_unique( $roots );
		}

		/**
		 * Whether a filesystem path is inside an allowed ticket resource root.
		 *
		 * @param string $path Absolute path.
		 * @return bool
		 */
		private function is_allowed_ticket_path( $path ) {

			$real = realpath( $path );
			if ( false === $real ) {
				return false;
			}

			$real = wp_normalize_path( $real );

			foreach ( $this->get_ticket_resource_roots() as $root ) {
				$root_real = realpath( $root );
				if ( false === $root_real ) {
					continue;
				}

				$root_real = wp_normalize_path( $root_real );

				if ( $real === $root_real || 0 === strpos( $real, $root_real . '/' ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Map a URL or path to local filesystem candidates without fetching remote URLs.
		 *
		 * @param string $src File path or URL.
		 * @return string[]
		 */
		private function map_ticket_src_to_paths( $src ) {

			$src = preg_replace( '/[?#].*$/', '', $src );
			$src = trim( (string) $src );

			$paths  = array();
			$upload = wp_upload_dir();

			$strip_scheme = static function ( $value ) {
				return (string) preg_replace( '#^https?://#i', '', (string) $value );
			};

			if ( ! empty( $upload['baseurl'] ) && ! empty( $upload['basedir'] ) ) {
				$src_host  = $strip_scheme( $src );
				$base_host = $strip_scheme( $upload['baseurl'] );
				if ( '' !== $base_host && 0 === strpos( $src_host, $base_host ) ) {
					$paths[] = $upload['basedir'] . substr( $src_host, strlen( $base_host ) );
				}
			}

			$plugin_url = defined( 'ZEVENTRA_PLUGIN_URL' ) ? ZEVENTRA_PLUGIN_URL : '';
			if ( $plugin_url ) {
				$src_host  = $strip_scheme( $src );
				$base_host = $strip_scheme( $plugin_url );
				if ( '' !== $base_host && 0 === strpos( $src_host, $base_host ) ) {
					$paths[] = ZEVENTRA_PLUGIN_DIR . substr( $src_host, strlen( $base_host ) );
				}
			}

			if ( defined( 'WP_CONTENT_DIR' ) ) {
				$content_url = content_url();
				$src_host    = $strip_scheme( $src );
				$base_host   = $strip_scheme( $content_url );
				if ( '' !== $base_host && 0 === strpos( $src_host, $base_host ) ) {
					$paths[] = WP_CONTENT_DIR . substr( $src_host, strlen( $base_host ) );
				}
			}

			if ( preg_match( '#^https?://#i', $src ) ) {
				$attachment_id = attachment_url_to_postid( $src );
				if ( $attachment_id ) {
					$attached = get_attached_file( $attachment_id );
					if ( $attached ) {
						$paths[] = $attached;
					}
				}
			} elseif ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $src ) ) {
				$paths[] = $src;
			}

			return array_unique( array_filter( $paths ) );
		}

		/**
		 * Resolve a local file or same-origin uploads URL to a data URI.
		 *
		 * Remote http(s) URLs are never fetched.
		 *
		 * @param string $src File path, URL, or data URI.
		 * @return string
		 */
		private function resolve_ticket_image( $src ) {

			if ( empty( $src ) || ! is_string( $src ) ) {
				return '';
			}

			$src = trim( $src );

			if ( 0 === strpos( $src, 'data:image/' ) ) {
				return $src;
			}

			if ( 0 === strpos( $src, 'data:' ) ) {
				return '';
			}

			foreach ( $this->map_ticket_src_to_paths( $src ) as $path ) {
				$path = wp_normalize_path( $path );

				if (
					! is_string( $path ) ||
					! $this->is_allowed_ticket_path( $path ) ||
					! is_file( $path ) ||
					! is_readable( $path )
				) {
					continue;
				}

				$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false === $contents || '' === $contents ) {
					continue;
				}

				$mime = '';
				if ( function_exists( 'mime_content_type' ) ) {
					$detected = mime_content_type( $path );
					if ( is_string( $detected ) && 0 === strpos( $detected, 'image/' ) ) {
						$mime = $detected;
					}
				}

				if ( '' === $mime ) {
					$type = wp_check_filetype( $path );
					if ( ! empty( $type['type'] ) && 0 === strpos( $type['type'], 'image/' ) ) {
						$mime = $type['type'];
					}
				}

				if ( '' === $mime ) {
					continue;
				}

				return 'data:' . $mime . ';base64,' . base64_encode( $contents );
			}

			return '';
		}

		/**
		 * Escape an image src for HTML (data URIs must not pass through esc_url).
		 *
		 * @param string $src Image source.
		 * @return string
		 */
		private function escape_ticket_img_src( $src ) {
			if ( 0 === strpos( $src, 'data:image/' ) ) {
				return esc_attr( $src );
			}
			return '';
		}

		/**
		 * Build a Dompdf-safe inline background-image style.
		 *
		 * @param string $src Resolved image src.
		 * @return string Empty string or style declaration without wrapping quotes.
		 */
		private function hero_background_style( $src ) {
			if ( '' === $src || 0 !== strpos( $src, 'data:image/' ) ) {
				return '';
			}
			return "background-image:url('" . $src . "');";
		}

		/**
		 * Display a ticket field value, using an em dash when empty.
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		private function format_ticket_value( $value ) {
			$display = trim( (string) $value );
			return '' !== $display ? $display : '—';
		}

		private function get_ticket_html(
			$data
		) {

			$hero_src = $this->resolve_ticket_image( isset( $data['event_image'] ) ? $data['event_image'] : '' );
			$qr_src   = '';

			if ( ! empty( $data['enable_qr'] ) ) {

				$qr_src = $this->resolve_ticket_image(
					isset( $data['qr_path'] ) ? $data['qr_path'] : ''
				);
			}

			$ticket_css = $this->get_ticket_pdf_stylesheet();

			$date_display = isset( $data['date_display'] ) ? (string) $data['date_display'] : '';
			if ( '' === $date_display ) {
				$date_display = isset( $data['event_date'] ) ? (string) $data['event_date'] : '';
			}

			$has_support = ! empty( $data['refund_email'] ) || ! empty( $data['refund_phone'] );
			$has_extra   = ! empty( $data['ticket_info_enable'] ) && ! empty( $data['ticket_info_content'] );
			$hero_style  = $this->hero_background_style( $hero_src );

			ob_start();
			?>

			<!DOCTYPE html>
			<html>
			<head>
				<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
				<style type="text/css">
					<?php echo $ticket_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted plugin CSS file. ?>
				</style>
			</head>
			<body>
			<div class="zeb-ticket-wrap">
				<table class="zeb-ticket" cellspacing="0" cellpadding="0" width="100%">
					<tr>
						<td class="zeb-ticket-pad">
							<table class="zeb-brand" cellspacing="0" cellpadding="0" width="100%">
								<tr>
									<td>
										<table class="zeb-brand-inner" cellspacing="0" cellpadding="0" width="100%">
											<tr>
												<td width="6"><div class="zeb-brand-mark"></div></td>
												<td>
													<span class="zeb-brand-badge"><?php esc_html_e( 'Attendee Ticket', 'zeventra' ); ?></span>
												</td>
											</tr>
										</table>
									</td>
								</tr>
							</table>

							<?php if ( $hero_style ) : ?>
								<div class="zeb-hero" style="<?php echo esc_attr( $hero_style ); ?>"></div>
							<?php else : ?>
								<div class="zeb-hero"></div>
							<?php endif; ?>

							<table class="zeb-content-wrapper" cellspacing="0" cellpadding="0" width="100%">
								<tr>
									<td class="zeb-content">
										<p class="zeb-section-label"><?php esc_html_e( 'Event', 'zeventra' ); ?></p>
										<h1 class="zeb-event-title"><?php echo esc_html( $this->format_ticket_value( $data['event_title'] ) ); ?></h1>

										<div class="zeb-detail">
											<p class="zeb-section-label"><?php esc_html_e( 'Date & Time', 'zeventra' ); ?></p>
											<p class="zeb-detail-value"><?php echo esc_html( $this->format_ticket_value( $date_display ) ); ?></p>
										</div>

										<div class="zeb-detail">
											<p class="zeb-section-label"><?php esc_html_e( 'Venue', 'zeventra' ); ?></p>
											<p class="zeb-detail-value"><?php echo esc_html( $this->format_ticket_value( $data['venue'] ) ); ?></p>
										</div>

										<hr class="zeb-divider" />

										<div class="zeb-detail">
											<p class="zeb-section-label"><?php esc_html_e( 'Attendee', 'zeventra' ); ?></p>
											<p class="zeb-detail-value"><?php echo esc_html( $this->format_ticket_value( $data['name'] ) ); ?></p>
										</div>

										<div class="zeb-detail">
											<p class="zeb-section-label"><?php esc_html_e( 'Email', 'zeventra' ); ?></p>
											<p class="zeb-detail-value"><?php echo esc_html( $this->format_ticket_value( $data['email'] ) ); ?></p>
										</div>

										<div class="zeb-detail">
											<p class="zeb-section-label"><?php esc_html_e( 'Phone', 'zeventra' ); ?></p>
											<p class="zeb-detail-value"><?php echo esc_html( $this->format_ticket_value( $data['phone'] ) ); ?></p>
										</div>

										<div class="zeb-detail">
											<p class="zeb-section-label"><?php esc_html_e( 'Ticket Number', 'zeventra' ); ?></p>
											<p class="zeb-detail-value"><?php echo esc_html( $this->format_ticket_value( $data['ticket_no'] ) ); ?></p>
										</div>
									</td>

									<td class="zeb-qr-block">
										<?php if ( $qr_src ) : ?>
											<p class="zeb-qr-heading"><?php esc_html_e( 'Scan QR Code for Entry', 'zeventra' ); ?></p>
											<div class="zeb-qr-frame">
												<img
													src="<?php echo esc_attr( $this->escape_ticket_img_src( $qr_src ) ); ?>"
													alt=""
													width="112"
													height="112"
												>
											</div>
										<?php endif; ?>
										<p class="zeb-ref-label"><?php esc_html_e( 'Ticket Number', 'zeventra' ); ?></p>
										<p class="zeb-ref-value"><?php echo esc_html( $this->format_ticket_value( $data['ticket_no'] ) ); ?></p>
									</td>
								</tr>
							</table>

							<?php if ( $has_support ) : ?>
								<div class="zeb-support">
									<p class="zeb-support-title"><?php esc_html_e( 'Refund & Booking Support', 'zeventra' ); ?></p>
									<?php if ( ! empty( $data['refund_email'] ) ) : ?>
										<p>
											<strong><?php esc_html_e( 'Email:', 'zeventra' ); ?></strong>
											<?php echo esc_html( $data['refund_email'] ); ?>
										</p>
									<?php endif; ?>
									<?php if ( ! empty( $data['refund_phone'] ) ) : ?>
										<p>
											<strong><?php esc_html_e( 'Phone:', 'zeventra' ); ?></strong>
											<?php echo esc_html( $data['refund_phone'] ); ?>
										</p>
									<?php endif; ?>
								</div>
							<?php endif; ?>

							<?php if ( $has_extra ) : ?>
								<div class="zeb-extra">
									<div class="zeb-extra-clip">
										<h4>
											<?php
											echo esc_html(
												! empty( $data['ticket_info_heading'] )
													? $data['ticket_info_heading']
													: __( 'Additional Information', 'zeventra' )
											);
											?>
										</h4>
										<div class="ticket-additional-info">
											<?php
											$extra_html = wp_kses_post(
												wpautop(
													$data['ticket_info_content']
												)
											);
											$plain = wp_strip_all_tags( $extra_html );
											if ( strlen( $plain ) > 420 ) {
												$extra_html = esc_html( substr( $plain, 0, 420 ) ) . '&hellip;';
											}
											echo wp_kses( $extra_html, Helper::get_allowed_tags() );
											?>
										</div>
									</div>
								</div>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>
			</body>
			</html>

			<?php

			return ob_get_clean();
		}

		public static function get_pdf_url(
			$attendee_id
		) {

			$attendee_id = absint( $attendee_id );

			if ( ! $attendee_id || ! self::get_pdf_path( $attendee_id ) ) {
				return '';
			}

			$booking_id = absint( get_post_meta( $attendee_id, '_zozo_booking_id', true ) );

			if (
				$booking_id &&
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return '';
			}

			$token = self::ensure_booking_access_token( $booking_id );

			if ( '' === $token ) {
				return '';
			}

			return add_query_arg(
				array(
					'zozo_attendee_ticket_pdf' => $attendee_id,
					'zozo_booking_token'       => $token,
					'zozo_ticket_dl'           => 1,
				),
				home_url( '/' )
			);
		}

		/**
		 * Resolve the absolute filesystem path for a stored attendee ticket PDF.
		 *
		 * @param int $attendee_id Attendee ID.
		 * @return string
		 */
		public static function get_pdf_path( $attendee_id ) {

			$attendee_id = absint( $attendee_id );

			if ( ! $attendee_id ) {
				return '';
			}

			$stored = (string) get_post_meta( $attendee_id, '_zozo_attendee_ticket_pdf', true );

			if ( '' === $stored ) {
				return '';
			}

			$upload   = wp_upload_dir();
			$base_dir = ! empty( $upload['basedir'] )
				? wp_normalize_path( (string) $upload['basedir'] )
				: '';

			if ( '' === $base_dir ) {
				return '';
			}

			$allowed  = wp_normalize_path( trailingslashit( $base_dir ) . 'zozo-attendee-tickets' );
			$relative = ltrim( str_replace( '\\', '/', $stored ), '/' );
			$path     = wp_normalize_path( trailingslashit( $base_dir ) . $relative );

			if ( '' === $path ) {
				return '';
			}

			$real_path    = realpath( $path );
			$real_allowed = realpath( $allowed );

			if ( false !== $real_path ) {
				$path = wp_normalize_path( $real_path );
			}

			if ( false !== $real_allowed ) {
				$allowed = wp_normalize_path( $real_allowed );
			}

			if ( 0 !== strpos( $path, $allowed . '/' ) && $path !== $allowed ) {
				return '';
			}

			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				return '';
			}

			self::ensure_ticket_directory( $allowed );

			return $path;
		}

		/**
		 * Delete the stored attendee ticket PDF and related meta.
		 *
		 * @param int $attendee_id Attendee ID.
		 * @return void
		 */
		public static function delete_stored_pdf( $attendee_id ) {

			$attendee_id = absint( $attendee_id );

			if ( ! $attendee_id ) {
				return;
			}

			$path = self::get_pdf_path( $attendee_id );

			if ( $path && is_file( $path ) ) {
				wp_delete_file( $path );
			}

			delete_post_meta( $attendee_id, '_zozo_attendee_ticket_pdf' );
		}

		/**
		 * Create the attendee ticket directory with direct-access protection.
		 *
		 * @param string $directory Absolute directory path.
		 * @return void
		 */
		private static function ensure_ticket_directory( $directory ) {

			$directory = wp_normalize_path( (string) $directory );

			if ( ! is_dir( $directory ) ) {
				wp_mkdir_p( $directory );
			}

			$index = trailingslashit( $directory ) . 'index.php';
			if ( ! file_exists( $index ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Directory listing guard.
				file_put_contents( $index, "<?php\n// Silence is golden.\n" );
			}

			$htaccess = trailingslashit( $directory ) . '.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				$rules  = "# Zeventra — deny direct HTTP access to attendee ticket PDFs.\n";
				$rules .= "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
				$rules .= "<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Direct-access guard.
				file_put_contents( $htaccess, $rules );
			}
		}

		/**
		 * Build a non-guessable attendee ticket PDF filename.
		 *
		 * @return string
		 */
		private static function generate_ticket_filename() {
			return 'zeb-at-' . wp_generate_password( 32, false, false ) . '.pdf';
		}

		/**
		 * Ensure the parent booking has an access token for gated downloads.
		 *
		 * @param int $booking_id Booking ID.
		 * @return string
		 */
		private static function ensure_booking_access_token( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return '';
			}

			$token = (string) get_post_meta( $booking_id, '_zozo_booking_access_token', true );

			if ( '' !== $token ) {
				return $token;
			}

			$token = wp_generate_password( 32, false, false );
			update_post_meta( $booking_id, '_zozo_booking_access_token', $token );

			return $token;
		}
	}

	new Zeventra_EB_Attendee_Ticket_PDF();
}
