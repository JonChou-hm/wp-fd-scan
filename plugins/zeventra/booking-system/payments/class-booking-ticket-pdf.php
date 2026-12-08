<?php
/**
 * Booking Ticket PDF Generator
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

use Dompdf\Dompdf;
use Dompdf\Options;
use Zeventra\Helper;

if ( ! class_exists( 'Zeventra_EB_Booking_Ticket_PDF' ) ) {

	class Zeventra_EB_Booking_Ticket_PDF {

		/**
		 * Constructor.
		 *
		 * @param bool $register_hooks Whether to register WP hooks (false for one-off generation).
		 */
		public function __construct( $register_hooks = true ) {

			if ( ! $register_hooks ) {
				return;
			}

			add_action(
				'zozo_booking_created',
				array(
					$this,
					'generate_ticket',
				),
				20
			);

			add_action(
				'template_redirect',
				array(
					$this,
					'handle_print_ticket_request',
				)
			);

		}

		/**
		 * Handle frontend print-ticket requests.
		 *
		 * Supports:
		 * - ?zozo_ticket_pdf={booking_id}&zozo_booking_token=... (customer download)
		 * - ?zozo_print_ticket={booking_id}&_wpnonce=...
		 *
		 * @return void
		 */
		public function handle_print_ticket_request() {

			if ( isset( $_GET['zozo_ticket_pdf'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$this->handle_gated_ticket_download();
				return;
			}

			if ( ! isset( $_GET['zozo_print_ticket'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}

			$booking_id = absint( wp_unslash( $_GET['zozo_print_ticket'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( ! $booking_id ) {
				wp_die(
					esc_html__( 'Invalid booking.', 'zeventra' ),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 400 )
				);
			}

			$nonce = isset( $_GET['_wpnonce'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: '';

			if ( ! $nonce || ! wp_verify_nonce( $nonce, 'zozo_print_ticket_' . $booking_id ) ) {
				wp_die(
					esc_html__( 'Invalid or expired print link.', 'zeventra' ),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			if ( 'zozo_booking' !== get_post_type( $booking_id ) ) {
				wp_die(
					esc_html__( 'Booking not found.', 'zeventra' ),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			if ( ! is_user_logged_in() ) {
				auth_redirect();
				exit;
			}

			if ( ! current_user_can( 'manage_bookings' ) ) {
				wp_die(
					esc_html__( 'You do not have permission to print this ticket.', 'zeventra' ),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				wp_die(
					esc_html__(
						'This booking has been refunded and the ticket is no longer available.',
						'zeventra'
					),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			$this->render_print_ticket( $booking_id );
			exit;
		}

		/**
		 * Serve a booking ticket PDF through a token- or capability-gated handler.
		 *
		 * @return void
		 */
		private function handle_gated_ticket_download() {

			$booking_id = isset( $_GET['zozo_ticket_pdf'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? absint( wp_unslash( $_GET['zozo_ticket_pdf'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: 0;

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				wp_die(
					esc_html__( 'Booking not found.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			if ( ! $this->user_can_access_ticket_pdf( $booking_id ) ) {
				wp_die(
					esc_html__( 'You do not have permission to download this ticket.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			if (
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

			$file_path = self::get_pdf_path( $booking_id );

			if ( ! $file_path ) {
				$this->generate_ticket( $booking_id, false );
				$file_path = self::get_pdf_path( $booking_id );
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

			$this->stream_ticket_pdf( $file_path, $booking_id, $disposition );
		}

		/**
		 * Authorize a gated ticket PDF request (booking managers or access token).
		 *
		 * Staff access uses the canonical `manage_bookings` capability.
		 * Customers use `_zozo_booking_access_token`. Generic `edit_post` is not enough.
		 *
		 * @param int $booking_id Booking ID.
		 * @return bool
		 */
		private function user_can_access_ticket_pdf( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( is_user_logged_in() && current_user_can( 'manage_bookings' ) ) {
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

			$stored = (string) get_post_meta( $booking_id, '_zozo_booking_access_token', true );

			if ( '' === $stored || '' === $provided ) {
				return false;
			}

			return hash_equals( $stored, $provided );
		}

		/**
		 * Stream a generated ticket PDF to the browser.
		 *
		 * @param string $file_path   Absolute path under uploads.
		 * @param int    $booking_id  Booking ID (download filename only).
		 * @param string $disposition Content-Disposition type.
		 * @return void
		 */
		private function stream_ticket_pdf( $file_path, $booking_id, $disposition ) {

			$file_path   = wp_normalize_path( (string) $file_path );
			$booking_id  = absint( $booking_id );
			$disposition = ( 'inline' === $disposition ) ? 'inline' : 'attachment';

			if ( ! $file_path || ! is_readable( $file_path ) ) {
				wp_die(
					esc_html__( 'Ticket PDF file could not be read.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			$upload   = wp_upload_dir();
			$base_dir = ! empty( $upload['basedir'] )
				? wp_normalize_path( (string) $upload['basedir'] )
				: '';
			$allowed  = '' !== $base_dir
				? wp_normalize_path( trailingslashit( $base_dir ) . 'zozo-event-tickets' )
				: '';

			if ( '' === $allowed || ( 0 !== strpos( $file_path, $allowed . '/' ) && $file_path !== $allowed ) ) {
				wp_die(
					esc_html__( 'Ticket PDF file could not be read.', 'zeventra' ),
					esc_html__( 'Download Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			nocache_headers();
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: ' . $disposition . '; filename="event-ticket-' . $booking_id . '.pdf"' );
			header( 'Content-Length: ' . (string) filesize( $file_path ) );
			header( 'X-Content-Type-Options: nosniff' );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream generated PDF to browser.
			readfile( $file_path );
			exit;
		}

		/**
		 * Output ticket as Dompdf PDF (inline) so admin Print Ticket matches Download/frontend.
		 *
		 * Browser HTML print was a separate path that could omit backgrounds and paginate
		 * differently from Dompdf — causing "missing" event visuals and a second page.
		 *
		 * @param int $booking_id Booking ID.
		 * @return void
		 */
		public function render_print_ticket( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
				wp_die(
					esc_html__( 'PDF engine is not available.', 'zeventra' ),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 500 )
				);
			}

			$generated = $this->generate_ticket( $booking_id, true );

			if ( empty( $generated ) ) {
				wp_die(
					esc_html__( 'Unable to load ticket data for this booking.', 'zeventra' ),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			$file_path = self::get_pdf_path( $booking_id );

			if ( ! $file_path ) {
				wp_die(
					esc_html__( 'Ticket PDF file could not be read.', 'zeventra' ),
					esc_html__( 'Print Ticket', 'zeventra' ),
					array( 'response' => 404 )
				);
			}

			$download    = isset( $_GET['zozo_ticket_dl'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$disposition = $download ? 'attachment' : 'inline';

			$this->stream_ticket_pdf( $file_path, $booking_id, $disposition );
		}

		/**
		 * Resolve event fields for tickets from booking → event relationship.
		 *
		 * Shared by booking PDF generation and (via static call) attendee tickets
		 * so admin Print/Download and frontend downloads receive the same event data.
		 *
		 * @param int $event_id   Event post ID.
		 * @param int $booking_id Booking post ID (for selected occurrence date).
		 * @return array
		 */
		public static function resolve_event_ticket_fields( $event_id, $booking_id = 0 ) {

			$event_id   = absint( $event_id );
			$booking_id = absint( $booking_id );

			$event_title = $event_id ? zozo_eb_get_plain_post_title( $event_id ) : '';
			$event_image = $event_id ? get_the_post_thumbnail_url( $event_id, 'large' ) : '';
			$venue       = '';

			if ( $event_id ) {
				if ( function_exists( 'zozo_eb_get_event_location_label' ) ) {
					$venue = zozo_eb_get_event_location_label( $event_id );
				} else {
					$terms = get_the_terms( $event_id, 'zozo_location' );
					if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
						$venue = $terms[0]->name;
					} else {
						$venue = (string) get_post_meta( $event_id, '_zozo_location', true );
					}
				}
			}

			$selected_date = $booking_id
				? (string) get_post_meta( $booking_id, '_zozo_booking_selected_date', true )
				: '';
			$start_date    = $event_id ? (string) get_post_meta( $event_id, '_zozo_start_date', true ) : '';
			$end_date      = $event_id ? (string) get_post_meta( $event_id, '_zozo_end_date', true ) : '';
			$start_time    = $event_id ? (string) get_post_meta( $event_id, '_zozo_start_time', true ) : '';
			$end_time      = $event_id ? (string) get_post_meta( $event_id, '_zozo_end_time', true ) : '';

			$event_date = $selected_date ? $selected_date : $start_date;

			$date_label = $event_date;
			$date_ts    = $event_date ? strtotime( $event_date ) : false;
			if ( false !== $date_ts ) {
				$date_label = date_i18n( 'F j, Y', $date_ts );
			}

			$time_label = '';
			if ( $start_time ) {
				$st = strtotime( $start_time );
				$start_fmt = false !== $st ? date_i18n( 'g:i A', $st ) : $start_time;
				$time_label = $start_fmt;
				if ( $end_time && $end_time !== $start_time ) {
					$et = strtotime( $end_time );
					$end_fmt = false !== $et ? date_i18n( 'g:i A', $et ) : $end_time;
					$time_label .= ' – ' . $end_fmt;
				}
			}

			if ( $time_label ) {
				$date_display = trim( $date_label . ' · ' . $time_label );
			} elseif ( $end_date && $end_date !== $event_date ) {
				$end_label = $end_date;
				$end_ts    = strtotime( $end_date );
				if ( false !== $end_ts ) {
					$end_label = date_i18n( 'F j, Y', $end_ts );
				}
				$date_display = trim( $date_label . ' – ' . $end_label );
			} else {
				$date_display = $date_label;
			}

			return array(
				'event_id'       => $event_id,
				'event_title'    => $event_title,
				'event_image'    => $event_image ? $event_image : '',
				'venue'          => $venue,
				'event_date'     => $event_date,
				'event_end_date' => $end_date,
				'start_time'     => $start_time,
				'end_time'       => $end_time,
				'date_display'   => $date_display,
				'booking_date'   => $event_date,
			);
		}

		/**
		 * Collect ticket fields for a booking (shared by PDF + print).
		 *
		 * @param int $booking_id Booking ID.
		 * @return array|false
		 */
		private function get_ticket_data( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return false;
			}

			$event_id = absint(
				get_post_meta(
					$booking_id,
					'_zozo_event_id',
					true
				)
			);

			$event_fields = self::resolve_event_ticket_fields( $event_id, $booking_id );

			$customer_name = get_post_meta(
				$booking_id,
				'_zozo_customer_name',
				true
			);

			$email = get_post_meta(
				$booking_id,
				'_zozo_customer_email',
				true
			);

			$phone = get_post_meta(
				$booking_id,
				'_zozo_customer_phone',
				true
			);

			$qty = absint(
				get_post_meta(
					$booking_id,
					'_zozo_ticket_qty',
					true
				)
			);

			$reference = get_post_meta(
				$booking_id,
				'_zozo_booking_reference',
				true
			);

			if ( empty( $reference ) && class_exists( 'Zeventra_EB_Booking_Functions' ) ) {

				$reference =
					Zeventra_EB_Booking_Functions::generate_reference(
						$booking_id
					);

				update_post_meta(
					$booking_id,
					'_zozo_booking_reference',
					$reference
				);
			}

			$qr_path = '';

			if ( class_exists( 'Zeventra_EB_Booking_QR' ) ) {

				Zeventra_EB_Booking_QR::get_qr_image_url(
					$booking_id
				);

				$qr_path = get_post_meta(
					$booking_id,
					'_zozo_qr_png',
					true
				);
			}

			$qr_path = wp_normalize_path(
				$qr_path
			);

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

			$attendees = get_posts(
				array(
					'post_type'      => 'zozo_attendee',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_key'       => '_zozo_booking_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $booking_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);

			return array_merge(
				$event_fields,
				array(
					'booking_id'   => $booking_id,
					'reference'    => $reference,
					'name'         => $customer_name,
					'email'        => $email,
					'phone'        => $phone,
					'qty'          => $qty,
					'qr_path'      => $qr_path,
					'refund_email' => $refund_email,
					'refund_phone' => $refund_phone,
					'attendees'    => $attendees,
				)
			);
		}

		/**
		 * Generate PDF ticket.
		 *
		 * @param int  $booking_id Booking ID.
		 * @param bool $force      When true, rebuild even if a cached PDF exists.
		 *
		 * @return string|false Gated download URL, or false on failure.
		 */
		public function generate_ticket(
			$booking_id,
			$force = false
		) {

			$booking_id = absint( $booking_id );

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return false;
			}

			$upload_dir = wp_upload_dir();
			$directory  = trailingslashit( $upload_dir['basedir'] ) . 'zozo-event-tickets';

			if ( $force ) {
				self::delete_stored_pdf( $booking_id );
			} elseif ( self::get_pdf_path( $booking_id ) ) {
				return self::get_pdf_url( $booking_id );
			} else {
				self::delete_stored_pdf( $booking_id );
			}

			if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
				return false;
			}

			$data = $this->get_ticket_data( $booking_id );

			if ( empty( $data ) ) {
				return false;
			}

			$html = $this->get_ticket_html( $data );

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

			self::ensure_ticket_directory( $directory );

			$file_name = $this->generate_ticket_filename();
			$file_path = trailingslashit( $directory ) . $file_name;
			$attempts  = 0;

			while ( file_exists( $file_path ) && $attempts < 5 ) {
				$file_name = $this->generate_ticket_filename();
				$file_path = trailingslashit( $directory ) . $file_name;
				++$attempts;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write generated ticket PDF.
			file_put_contents(
				$file_path,
				$dompdf->output()
			);

			update_post_meta(
				$booking_id,
				'_zozo_ticket_pdf',
				sanitize_text_field( 'zozo-event-tickets/' . $file_name )
			);

			return self::get_pdf_url( $booking_id );
		}

		/**
		 * Create the ticket directory with direct-access protection.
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
				$rules  = "# Zeventra — deny direct HTTP access to ticket PDFs.\n";
				$rules .= "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
				$rules .= "<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Direct-access guard.
				file_put_contents( $htaccess, $rules );
			}
		}

		/**
		 * Build a non-guessable ticket PDF filename.
		 *
		 * @return string
		 */
		private function generate_ticket_filename() {
			return 'zeb-' . wp_generate_password( 32, false, false ) . '.pdf';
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
			// Quote for CSS url(); esc_attr applied by caller on the full style attribute.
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

		/**
		 * Build ticket HTML.
		 *
		 * @param array $data Ticket data.
		 *
		 * @return string
		 */
		private function get_ticket_html(
			$data
		) {

			$hero_src    = $this->resolve_ticket_image( isset( $data['event_image'] ) ? $data['event_image'] : '' );
			$qr_src      = $this->resolve_ticket_image( isset( $data['qr_path'] ) ? $data['qr_path'] : '' );
			$ticket_css  = $this->get_ticket_pdf_stylesheet();

			$date_display = isset( $data['date_display'] ) ? (string) $data['date_display'] : '';
			if ( '' === $date_display ) {
				$event_date   = isset( $data['booking_date'] ) ? (string) $data['booking_date'] : '';
				$end_date     = isset( $data['event_end_date'] ) ? (string) $data['event_end_date'] : '';
				$date_display = $event_date;
				if ( '' !== $end_date && $end_date !== $event_date ) {
					$date_display = trim( $event_date . ' – ' . $end_date );
				}
			}

// 			$has_support = ! empty( $data['refund_email'] ) || ! empty( $data['refund_phone'] );
            $has_support = false;
			$hero_style  = $this->hero_background_style( $hero_src );
			
			$attendees = isset( $data['attendees'] ) && ! empty( $data['attendees'] ) ? $data['attendees'] : array();
			$reference = isset( $data['reference'] ) ? $data['reference'] : '';
			$running     = 0;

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
													<span class="zeb-brand-badge"><?php esc_html_e( 'Event Ticket', 'zeventra' ); ?></span>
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
							
                            <table class="zeb-content-wrapper">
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
        									<p class="zeb-section-label"><?php esc_html_e( 'Tickets', 'zeventra' ); ?></p>
        									<p class="zeb-detail-value"><?php echo esc_html( $this->format_ticket_value( $data['qty'] ) ); ?></p>
        								</div>
        							</td>
        
        							<td class="zeb-qr-block">
        								<p class="zeb-qr-heading"><?php esc_html_e( 'Scan QR Code for Entry', 'zeventra' ); ?></p>
        								<?php if ( $qr_src ) : ?>
        									<div class="zeb-qr-frame">
        										<img src="<?php echo esc_attr( $this->escape_ticket_img_src( $qr_src ) ); ?>" alt="" width="112" height="112">
        									</div>
        								<?php endif; ?>
        								<p class="zeb-ref-label"><?php esc_html_e( 'Reference Number', 'zeventra' ); ?></p>
        								<p class="zeb-ref-value"><?php echo esc_html( $this->format_ticket_value( $data['reference'] ) ); ?></p>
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
							
							<?php if ( ! empty( $attendees ) && is_array( $attendees ) ): ?>
    							<div class="zeb-attendee-page">
    							    <table class="zeb-attendee-sheet" cellspacing="0" cellpadding="0" width="100%">
                                        <tr class="zeb-attendee-colhead">
                                            <th>#</th>
                                            <th><?php esc_html_e( 'Attendee Name', 'zeventra' ); ?>
                                        </tr>
                                        <?php foreach( $attendees as $attendee ): 
                                            $running++;
                                            $name = '';
                                            
                                            if ( is_object( $attendee ) && isset( $attendee->ID ) ) {
                        						$name = get_post_meta( $attendee->ID, '_zozo_attendee_name', true );
                        					} elseif ( is_array( $attendee ) && isset( $attendee['name'] ) ) {
                        						$name = $attendee['name'];
                        					} elseif ( is_string( $attendee ) ) {
                        						$name = $attendee;
                        					}
                                        ?>
                                            <tr class="zeb-attendee-row">
                                                <td><?php echo esc_html( (string) $running ); ?></td>
                                                <td><?php echo esc_html( $this->format_ticket_value( $name ) ); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </table>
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

		/**
		 * Get printable ticket URL (nonce-protected).
		 *
		 * @param int  $booking_id Booking ID.
		 * @param bool $download   When true, serve as attachment (admin Download Ticket).
		 *
		 * @return string
		 */
		public static function get_print_ticket_url(
			$booking_id,
			$download = false
		) {

			$booking_id = absint( $booking_id );

			$args = array(
				'zozo_print_ticket' => $booking_id,
			);

			if ( $download ) {
				$args['zozo_ticket_dl'] = 1;
			}

			$url = add_query_arg(
				$args,
				home_url( '/' )
			);

			return wp_nonce_url(
				$url,
				'zozo_print_ticket_' . $booking_id
			);
		}

		/**
		 * Get printable ticket URL.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return string
		 */
		public static function get_ticket_url(
			$booking_id
		) {

			return self::get_print_ticket_url( $booking_id );
		}

		/**
		 * Get a gated ticket PDF download URL (never a raw uploads URL).
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return string
		 */
		public static function get_pdf_url(
			$booking_id
		) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id || ! self::get_pdf_path( $booking_id ) ) {
				return '';
			}

			if (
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
					'zozo_ticket_pdf'     => $booking_id,
					'zozo_booking_token'  => $token,
					'zozo_ticket_dl'      => 1,
				),
				home_url( '/' )
			);
		}

		/**
		 * Resolve the absolute filesystem path for a stored booking ticket PDF.
		 *
		 * @param int $booking_id Booking ID.
		 * @return string Empty when the file is missing or outside the ticket directory.
		 */
		public static function get_pdf_path( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return '';
			}

			$stored = (string) get_post_meta( $booking_id, '_zozo_ticket_pdf', true );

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

			$allowed = wp_normalize_path( trailingslashit( $base_dir ) . 'zozo-event-tickets' );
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
		 * Delete the stored booking ticket PDF and related meta.
		 *
		 * @param int $booking_id Booking ID.
		 * @return void
		 */
		public static function delete_stored_pdf( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return;
			}

			$path = self::get_pdf_path( $booking_id );

			if ( $path && is_file( $path ) ) {
				wp_delete_file( $path );
			}

			delete_post_meta( $booking_id, '_zozo_ticket_pdf' );
		}

		/**
		 * Ensure a booking access token exists for gated ticket downloads.
		 *
		 * @param int $booking_id Booking ID.
		 * @return string
		 */
		private static function ensure_booking_access_token( $booking_id ) {

			$booking_id = absint( $booking_id );
			$token      = (string) get_post_meta( $booking_id, '_zozo_booking_access_token', true );

			if ( '' !== $token ) {
				return $token;
			}

			$token = wp_generate_password( 32, false, false );
			update_post_meta( $booking_id, '_zozo_booking_access_token', $token );

			return $token;
		}
	}

	new Zeventra_EB_Booking_Ticket_PDF();
}
