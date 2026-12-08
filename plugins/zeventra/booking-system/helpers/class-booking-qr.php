<?php
/**
 * Booking QR System
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_QR' ) ) {

	class Zeventra_EB_Booking_QR {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'init',
				array(
					$this,
					'register_qr_endpoint',
				)
			);

			add_action(
				'template_redirect',
				array(
					$this,
					'process_qr_scan',
				)
			);

			add_action(
				'save_post_zozo_booking',
				array(
					$this,
					'generate_qr_token',
				),
				20
			);

			add_action(
				'zozo_booking_created',
				array(
					$this,
					'generate_qr_png',
				),
				5
			);

			add_action(
				'wp_ajax_zozo_qr_checkin',
				array(
					$this,
					'ajax_qr_checkin',
				)
			);

			add_action(
				'wp_ajax_zozo_qr_image',
				array(
					$this,
					'ajax_serve_qr_image',
				)
			);

			add_action(
				'admin_menu',
				array(
					$this,
					'register_scanner_menu',
				),
				99
			);

			add_action(
				'admin_enqueue_scripts',
				array(
					$this,
					'register_scanner_assets',
				)
			);

			add_action(
				'all_admin_notices',
				array(
					$this,
					'render_scanner_ui',
				)
			);

		}

		/**
		 * Register the dedicated QR Ticket Scanner admin submenu.
		 *
		 * Parent: Bookings CPT menu. Capability: manage_options (administrators).
		 *
		 * @return void
		 */
		public function register_scanner_menu() {

			add_submenu_page(
				'edit.php?post_type=zozo_booking',
				__( 'QR Ticket Scanner', 'zeventra' ),
				__( 'QR Ticket Scanner', 'zeventra' ),
				'manage_options',
				'zozo-qr-ticket-scanner',
				array(
					$this,
					'render_scanner_page',
				)
			);
		}

		/**
		 * Render the dedicated QR Ticket Scanner admin page.
		 *
		 * @return void
		 */
		public function render_scanner_page() {

			if ( ! $this->current_user_can_qr_checkin() ) {
				wp_die(
					esc_html__( 'You do not have permission to access the QR Ticket Scanner.', 'zeventra' ),
					esc_html__( 'Permission Denied', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			?>
			<div class="wrap zozo-qr-scanner-page">
				<h1><?php esc_html_e( 'QR Ticket Scanner', 'zeventra' ); ?></h1>
				<?php $this->render_scanner_markup( 'page' ); ?>
			</div>
			<?php
		}

		/**
		 * Authoritative event ID for a booking or attendee ticket.
		 *
		 * Reads stored post meta only — never trusts client-supplied event IDs.
		 *
		 * @param int $booking_id  Booking ID (optional when attendee provided).
		 * @param int $attendee_id Attendee ID (optional).
		 * @return int
		 */
		public static function get_ticket_event_id( $booking_id = 0, $attendee_id = 0 ) {

			$attendee_id = absint( $attendee_id );
			$booking_id  = absint( $booking_id );

			if ( $attendee_id && 'zozo_attendee' === get_post_type( $attendee_id ) ) {
				$event_id = absint( get_post_meta( $attendee_id, '_zozo_event_id', true ) );
				if ( $event_id ) {
					return $event_id;
				}
				if ( ! $booking_id ) {
					$booking_id = absint( get_post_meta( $attendee_id, '_zozo_booking_id', true ) );
				}
			}

			if ( $booking_id && 'zozo_booking' === get_post_type( $booking_id ) ) {
				return absint( get_post_meta( $booking_id, '_zozo_event_id', true ) );
			}

			return 0;
		}

		/**
		 * Whether a staff-selected event matches the ticket's stored event.
		 *
		 * @param int $selected_event_id Staff scanner event context.
		 * @param int $booking_id        Booking ID.
		 * @param int $attendee_id       Attendee ID.
		 * @return bool
		 */
		public static function staff_event_matches_ticket( $selected_event_id, $booking_id = 0, $attendee_id = 0 ) {

			$selected_event_id = absint( $selected_event_id );

			if ( ! $selected_event_id || 'zozo_event' !== get_post_type( $selected_event_id ) ) {
				return false;
			}

			$actual = self::get_ticket_event_id( $booking_id, $attendee_id );

			return ( $actual > 0 && $actual === $selected_event_id );
		}

		/**
		 * Ensure a QR upload subdirectory exists with direct HTTP access denied.
		 *
		 * Existing files are left in place (no rename/migration). Apache/.htaccess
		 * denies public GET; nginx may need an equivalent location deny (documented).
		 *
		 * @param string $subdir Subdir under uploads (e.g. zozo-event-qr).
		 * @return string Absolute directory path or empty on failure.
		 */
		public static function ensure_qr_upload_dir( $subdir ) {

			$subdir = sanitize_file_name( (string) $subdir );
			if ( '' === $subdir ) {
				return '';
			}

			$upload_dir = wp_upload_dir();
			if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
				return '';
			}

			$directory = trailingslashit( wp_normalize_path( $upload_dir['basedir'] ) ) . $subdir;

			if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
				return '';
			}

			$index = trailingslashit( $directory ) . 'index.php';
			if ( ! file_exists( $index ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Directory listing guard.
				file_put_contents( $index, "<?php\n// Silence is golden.\n" );
			}

			$htaccess = trailingslashit( $directory ) . '.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				$rules  = "# Zeventra — deny direct HTTP access to QR images.\n";
				$rules .= "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
				$rules .= "<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Direct-access guard.
				file_put_contents( $htaccess, $rules );
			}

			return $directory;
		}

		/**
		 * Whether the current user may perform QR check-in.
		 *
		 * Requires an authenticated WordPress administrator (`manage_options`).
		 * Used by the staff scanner UI, AJAX handler, and public check-in routes.
		 *
		 * @return bool
		 */
		public static function user_can_perform_checkin() {

			return is_user_logged_in() && current_user_can( 'manage_options' );
		}

		/**
		 * Instance wrapper for scanner UI / AJAX capability checks.
		 *
		 * @return bool
		 */
		private function current_user_can_qr_checkin() {

			return self::user_can_perform_checkin();
		}

		/**
		 * Deny unauthenticated / non-admin check-in without revealing ticket data.
		 *
		 * @param string $context booking|attendee Context for the generic title.
		 * @return void Exits when unauthorized.
		 */
		public static function deny_unauthorized_checkin( $context = 'booking' ) {

			$message = __( 'You must be logged in as an administrator to check in tickets.', 'zeventra' );
			$title   = ( 'attendee' === $context )
				? __( 'Attendee Check-in', 'zeventra' )
				: __( 'Booking Check-in', 'zeventra' );

			if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
				Zeventra_EB_QR_Checkin_Result::render_and_exit(
					'unable',
					array(
						'message'  => $message,
						'response' => 403,
					)
				);
			}

			wp_die(
				esc_html( $message ),
				esc_html( $title ),
				array( 'response' => 403 )
			);
		}

		/**
		 * Whether the current request is the dedicated scanner admin page.
		 *
		 * @return bool
		 */
		private function is_scanner_admin_page() {

			if ( ! is_admin() || ! $this->current_user_can_qr_checkin() ) {
				return false;
			}

			$page = isset( $_GET['page'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
				? sanitize_key( wp_unslash( $_GET['page'] ) )
				: '';

			return ( 'zozo-qr-ticket-scanner' === $page );
		}

		/**
		 * Whether the current admin screen is the bookings list (compact scanner).
		 *
		 * Screen ID is authoritative; `is_admin()` is not required so CLI tests
		 * that mock `WP_Screen` continue to work.
		 *
		 * @return bool
		 */
		private function is_bookings_list_scanner_screen() {

			if ( ! $this->current_user_can_qr_checkin() ) {
				return false;
			}

			$screen = function_exists( 'get_current_screen' )
				? get_current_screen()
				: null;

			return (
				$screen &&
				isset( $screen->id ) &&
				'edit-zozo_booking' === $screen->id
			);
		}

		/**
		 * Whether the current admin screen should load QR scanner assets/UI.
		 *
		 * @return bool
		 */
		private function is_scanner_screen() {

			// Capability is never filtered away.
			if ( ! $this->current_user_can_qr_checkin() ) {
				return false;
			}

			$is_screen = (
				$this->is_scanner_admin_page() ||
				$this->is_bookings_list_scanner_screen()
			);

			/**
			 * Filter whether the staff QR scanner UI should appear.
			 *
			 * Capability (`manage_options`) is always required before this filter runs.
			 *
			 * @param bool $is_screen Whether the current admin screen hosts the scanner.
			 */
			return (bool) apply_filters( 'zozo_eb_qr_is_scanner_screen', $is_screen );
		}

		/**
		 * Events available for staff check-in selection.
		 *
		 * @return WP_Post[]
		 */
		private function get_scanner_events() {

			return get_posts(
				array(
					'post_type'              => 'zozo_event',
					'post_status'            => array( 'publish', 'private' ),
					'posts_per_page'         => 200,
					'orderby'                => 'title',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
		}

		/**
		 * Shared scanner markup (dedicated page + bookings-list notice).
		 *
		 * Markup IDs must match zozo-qr-scanner.js expectations.
		 *
		 * @param string $context `page` or `notice`.
		 * @return void
		 */
		private function render_scanner_markup( $context = 'page' ) {

			$context = ( 'notice' === $context ) ? 'notice' : 'page';
			$events  = $this->get_scanner_events();
			$title   = ( 'page' === $context )
				? ''
				: __( 'QR Check-in', 'zeventra' );

			?>
			<div class="zozo-qr-scanner-wrap<?php echo 'page' === $context ? ' is-page' : ''; ?>">
				<?php if ( '' !== $title ) : ?>
					<h2 class="zozo-qr-scanner-title">
						<?php echo esc_html( $title ); ?>
					</h2>
				<?php endif; ?>
				<p class="zozo-qr-scanner-help">
					<?php
					esc_html_e(
						'Select the event you are checking in for, then start the camera or paste a ticket check-in URL / identifier. Camera access requires a secure context (HTTPS or localhost). Decoding a QR code does not authorize check-in — the server validates every ticket.',
						'zeventra'
					);
					?>
				</p>
				<?php if ( 'notice' === $context ) : ?>
					<p class="zozo-qr-scanner-link">
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=zozo_booking&page=zozo-qr-ticket-scanner' ) ); ?>">
							<?php esc_html_e( 'Open full QR Ticket Scanner', 'zeventra' ); ?>
						</a>
					</p>
				<?php endif; ?>
				<p class="zozo-qr-event-wrap">
					<label for="zozo-qr-event-id">
						<strong><?php esc_html_e( 'Event', 'zeventra' ); ?></strong>
					</label>
					<select id="zozo-qr-event-id" class="zozo-qr-event-id">
						<option value="">
							<?php esc_html_e( '— Select event —', 'zeventra' ); ?>
						</option>
						<?php foreach ( $events as $event ) : ?>
							<option value="<?php echo esc_attr( (string) $event->ID ); ?>">
								<?php echo esc_html( get_the_title( $event ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</p>
				<div class="zozo-qr-camera-controls">
					<button type="button" id="zozo-qr-start" class="button button-primary">
						<?php esc_html_e( 'Start Scanner', 'zeventra' ); ?>
					</button>
					<button type="button" id="zozo-qr-stop" class="button" disabled>
						<?php esc_html_e( 'Stop Scanner', 'zeventra' ); ?>
					</button>
					<button type="button" id="zozo-qr-reset" class="button">
						<?php esc_html_e( 'Ready for next', 'zeventra' ); ?>
					</button>
				</div>
				<div id="zozo-qr-reader" class="zozo-qr-reader" aria-live="polite"></div>
				<p id="zozo-qr-camera-status" class="zozo-qr-camera-status" role="status"></p>
				<div class="zozo-qr-manual">
					<label class="screen-reader-text" for="zozo-qr-manual-input">
						<?php esc_html_e( 'QR check-in URL', 'zeventra' ); ?>
					</label>
					<input
						type="text"
						id="zozo-qr-manual-input"
						class="regular-text"
						autocomplete="off"
						placeholder="<?php echo esc_attr__( 'Paste booking or attendee check-in URL', 'zeventra' ); ?>"
					/>
					<button type="button" id="zozo-qr-manual-submit" class="button button-primary">
						<?php esc_html_e( 'Check in', 'zeventra' ); ?>
					</button>
				</div>
				<div id="zozo-scan-result" class="zozo-scan-result" role="status" aria-live="polite"></div>
				<div id="zozo-scan-details" class="zozo-scan-details" hidden></div>
				<div class="zozo-qr-history-wrap">
					<h3 class="zozo-qr-history-title"><?php esc_html_e( 'Session history', 'zeventra' ); ?></h3>
					<ol id="zozo-qr-history" class="zozo-qr-history"></ol>
				</div>
			</div>
			<?php
		}

		/**
		 * Render staff QR scanner markup on the bookings list screen.
		 *
		 * @return void
		 */
		public function render_scanner_ui() {

			if ( ! $this->current_user_can_qr_checkin() ) {
				return;
			}

			$is_list = $this->is_bookings_list_scanner_screen();

			/**
			 * Filter whether the staff QR scanner notice should render.
			 *
			 * Capability (`manage_options`) is always required before this filter runs.
			 *
			 * @param bool $is_list Whether the current screen is the bookings list.
			 */
			if ( ! (bool) apply_filters( 'zozo_eb_qr_is_scanner_screen', $is_list ) ) {
				return;
			}

			?>
			<div class="notice zozo-qr-scanner-notice">
				<?php $this->render_scanner_markup( 'notice' ); ?>
			</div>
			<?php
		}

		/**
		 * Register and enqueue QR scanner assets on scanner screens only.
		 *
		 * Html5Qrcode is vendored under libraries/html5-qrcode.
		 *
		 * @param string $hook Current admin page hook.
		 * @return void
		 */
		public function register_scanner_assets( $hook ) {

			$is_page = ( is_string( $hook ) && false !== strpos( $hook, 'zozo-qr-ticket-scanner' ) );

			if ( ! $is_page && ! $this->is_scanner_screen() ) {
				return;
			}

			if ( $is_page && ! $this->current_user_can_qr_checkin() ) {
				return;
			}

			wp_register_style(
				'zozo-qr-scanner',
				ZEVENTRA_PLUGIN_URL . 'booking-system/assets/css/zozo-qr-scanner.css',
				array(),
				ZEVENTRA_VERSION
			);

			wp_register_script(
				'html5-qrcode',
				ZEVENTRA_PLUGIN_URL . 'libraries/html5-qrcode/html5-qrcode.min.js',
				array(),
				'2.3.8',
				true
			);

			wp_register_script(
				'zozo-qr-scanner',
				ZEVENTRA_PLUGIN_URL . 'booking-system/assets/js/zozo-qr-scanner.js',
				array( 'html5-qrcode' ),
				ZEVENTRA_VERSION,
				true
			);

			wp_localize_script(
				'zozo-qr-scanner',
				'zozo_qr',
				array(
					'ajaxurl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'zozo_qr_checkin' ),
					'i18n'    => array(
						'processing'       => __( 'Processing check-in…', 'zeventra' ),
						'requestFailed'    => __( 'Check-in request failed.', 'zeventra' ),
						'invalidQr'        => __( 'Invalid QR code.', 'zeventra' ),
						'cameraDenied'     => __( 'Camera access was denied. You can paste a QR URL below instead.', 'zeventra' ),
						'cameraError'      => __( 'Unable to start the camera. Camera access requires HTTPS (or localhost). You can paste a QR URL below instead.', 'zeventra' ),
						'cameraInsecure'   => __( 'Camera access requires a secure context (HTTPS or localhost). Use manual entry, or open this page over HTTPS.', 'zeventra' ),
						'cameraNotFound'   => __( 'No suitable camera was found. Connect a webcam or use manual URL entry.', 'zeventra' ),
						'libUnavailable'   => __( 'QR scanner library is unavailable. Paste a QR check-in URL below to continue.', 'zeventra' ),
						'manualEmpty'      => __( 'Enter or paste a QR check-in URL.', 'zeventra' ),
						'manualSubmit'     => __( 'Check in', 'zeventra' ),
						'eventRequired'    => __( 'Select an event before checking in.', 'zeventra' ),
						'scannerIdle'      => __( 'Camera idle. Select an event, then press Start Scanner.', 'zeventra' ),
						'scannerStarting'  => __( 'Starting camera…', 'zeventra' ),
						'scannerStarted'   => __( 'Scanner ready. Point the camera at a ticket QR code.', 'zeventra' ),
						'scannerStopped'   => __( 'Scanner stopped.', 'zeventra' ),
						'qrDetected'       => __( 'QR detected. Processing check-in…', 'zeventra' ),
						'readyNext'        => __( 'Ready for the next attendee.', 'zeventra' ),
						'checkedIn'        => __( 'Valid — checked in successfully.', 'zeventra' ),
						'alreadyCheckedIn' => __( 'Already checked in.', 'zeventra' ),
						'unauthorized'     => __( 'You must be logged in as an administrator to check in tickets.', 'zeventra' ),
						'labelAttendee'    => __( 'Attendee', 'zeventra' ),
						'labelEvent'       => __( 'Event', 'zeventra' ),
						'labelTicket'      => __( 'Ticket', 'zeventra' ),
						'labelBooking'     => __( 'Booking', 'zeventra' ),
						'labelPayment'     => __( 'Payment', 'zeventra' ),
						'labelCheckedIn'   => __( 'Checked in', 'zeventra' ),
						'labelStaff'       => __( 'Staff', 'zeventra' ),
					),
				)
			);

			wp_enqueue_style( 'zozo-qr-scanner' );
			wp_enqueue_script( 'zozo-qr-scanner' );
		}

		/**
		 * Build display-safe ticket details for scanner responses.
		 *
		 * @param int $booking_id  Booking ID.
		 * @param int $attendee_id Attendee ID (0 = booking-level ticket).
		 * @return array<string,string|int>
		 */
		private function build_ticket_result_payload( $booking_id, $attendee_id = 0 ) {

			$booking_id  = absint( $booking_id );
			$attendee_id = absint( $attendee_id );
			$event_id    = self::get_ticket_event_id( $booking_id, $attendee_id );

			$attendee_name = '';
			if ( $attendee_id ) {
				$attendee_name = (string) get_post_meta( $attendee_id, '_zozo_attendee_name', true );
			}
			if ( '' === $attendee_name && $booking_id ) {
				$attendee_name = (string) get_post_meta( $booking_id, '_zozo_customer_name', true );
			}

			$checked_at = '';
			$checked_by = 0;
			if ( $attendee_id ) {
				$checked_at = (string) get_post_meta( $attendee_id, '_zozo_checkin_time', true );
				$checked_by = absint( get_post_meta( $attendee_id, '_zozo_checkin_by', true ) );
			} elseif ( $booking_id ) {
				$checked_at = (string) get_post_meta( $booking_id, '_zozo_checked_in_at', true );
				$checked_by = absint( get_post_meta( $booking_id, '_zozo_checked_in_by', true ) );
			}

			$staff_name = '';
			if ( $checked_by ) {
				$user = get_userdata( $checked_by );
				if ( $user ) {
					$staff_name = $user->display_name;
				}
			}

			$payment_status = $booking_id
				? (string) get_post_meta( $booking_id, '_zozo_payment_status', true )
				: '';

			return array(
				'attendee_name'  => $attendee_name,
				'event_name'     => $event_id ? get_the_title( $event_id ) : '',
				'event_id'       => $event_id,
				'ticket_type'    => $attendee_id ? 'attendee' : 'booking',
				'ticket_id'      => $attendee_id ? $attendee_id : $booking_id,
				'booking_id'     => $booking_id,
				'payment_status' => $payment_status,
				'checked_in_at'  => $checked_at,
				'checked_in_by'  => $staff_name,
			);
		}

		/**
		 * Send a structured QR check-in JSON response.
		 *
		 * @param bool               $ok      Whether wp_send_json_success should be used.
		 * @param string             $code    Machine-readable result code.
		 * @param string             $message Human-readable message.
		 * @param array<string,mixed> $extra  Extra payload (e.g. ticket details).
		 * @return void
		 */
		/**
		 * Reject AJAX check-in when outside the event schedule window.
		 *
		 * @param int   $event_id   Event ID from ticket.
		 * @param int   $booking_id Booking ID.
		 * @param array $extra      JSON extra (ticket payload).
		 * @return void Exits via send_checkin_json when blocked.
		 */
		private function maybe_reject_outside_schedule( $event_id, $booking_id, $extra = array() ) {
			if ( ! class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
				return;
			}

			$evaluation = Zeventra_EB_QR_Checkin_Result::evaluate_schedule(
				absint( $event_id ),
				absint( $booking_id )
			);

			if ( Zeventra_EB_QR_Checkin_Result::is_schedule_open( $evaluation ) ) {
				return;
			}

			$copy = Zeventra_EB_QR_Checkin_Result::get_state_copy(
				Zeventra_EB_QR_Checkin_Result::schedule_ui_state( $evaluation )
			);

			$this->send_checkin_json(
				false,
				isset( $evaluation['code'] ) ? (string) $evaluation['code'] : 'error',
				esc_html( $copy['message'] ),
				$extra
			);
		}

		private function send_checkin_json( $ok, $code, $message, $extra = array() ) {

			$payload = array_merge(
				array(
					'code'    => sanitize_key( (string) $code ),
					'message' => $message,
				),
				is_array( $extra ) ? $extra : array()
			);

			if ( $ok ) {
				wp_send_json_success( $payload );
			}

			$status = ( 'unauthorized' === $payload['code'] ) ? 403 : null;
			wp_send_json_error( $payload, $status );
		}


		/**
		 * Register endpoint.
		 *
		 * Example:
		 * /booking-checkin/
		 *
		 * @return void
		 */
		public function register_qr_endpoint() {

			add_rewrite_rule(
				'^booking-checkin/?',
				'index.php?zozo_booking_checkin=1',
				'top'
			);

			add_rewrite_tag(
				'%zozo_booking_checkin%',
				'([^&]+)'
			);
		}

		/**
		 * Generate secure token.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return void
		 */
		public function generate_qr_token( $booking_id ) {

			if ( 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return;
			}

			// ALWAYS regenerate if empty OR invalid
			$token = get_post_meta( $booking_id, '_zozo_qr_token', true );

			if ( empty( $token ) ) {
				$token = wp_generate_password( 40, false, false );

				update_post_meta( $booking_id, '_zozo_qr_token', $token );
			}
		}

		/**
		 * Get scan URL.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return string
		 */
		public static function get_scan_url(
			$booking_id
		) {

			$token = get_post_meta(
				$booking_id,
				'_zozo_qr_token',
				true
			);

			return add_query_arg(
				array(
					'booking_id' => absint(
						$booking_id
					),
					'token' => $token,
				),
				home_url(
					'/booking-checkin/'
				)
			);
		}

		/**
		 * Get QR image URL for authorized display (admin preview).
		 *
		 * Ensures the PNG exists on disk (PDF generation uses the file path
		 * meta). Returns a capability-gated admin-ajax URL — not a public
		 * uploads URL — so guessable filenames are not directly fetchable
		 * when directory protection is active.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return string
		 */
		public static function get_qr_image_url( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return '';
			}

			$qr_file = get_post_meta(
				$booking_id,
				'_zozo_qr_png',
				true
			);

			if ( empty( $qr_file ) || ! file_exists( $qr_file ) ) {

				self::generate_qr_png(
					$booking_id
				);

				$qr_file = get_post_meta(
					$booking_id,
					'_zozo_qr_png',
					true
				);
			}

			if ( empty( $qr_file ) || ! file_exists( $qr_file ) ) {
				return '';
			}

			return esc_url_raw(
				add_query_arg(
					array(
						'action' => 'zozo_qr_image',
						'type'   => 'booking',
						'id'     => $booking_id,
						'nonce'  => wp_create_nonce( 'zozo_qr_image_booking_' . $booking_id ),
					),
					admin_url( 'admin-ajax.php' )
				)
			);
		}

		/**
		 * Process scan.
		 *
		 * @return void
		 */
		public function process_qr_scan() {

			if (
				! get_query_var(
					'zozo_booking_checkin'
				)
			) {
				return;
			}

			// Administrators only — reject before any ticket lookup or side effects.
			if ( ! self::user_can_perform_checkin() ) {
				self::deny_unauthorized_checkin( 'booking' );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- QR check-in is authenticated using a unique secure token.
			$booking_id = isset( $_GET['booking_id'] )
				? absint( wp_unslash( $_GET['booking_id'] ) )
				: 0;

			$token = isset( $_GET['token'] )
				? sanitize_text_field(
					wp_unslash( $_GET['token'] )
				)
			: '';
			// phpcs:enable


			if (
				! $booking_id ||
				empty( $token ) ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'unable',
						array(
							'message'  => __( 'This ticket could not be verified.', 'zeventra' ),
							'response' => 403,
						)
					);
				}
				wp_die( esc_html__( 'Invalid QR code.', 'zeventra' ) );
			}

			$saved_token = (string) get_post_meta(
				$booking_id,
				'_zozo_qr_token',
				true
			);

			if ( '' === $saved_token || ! hash_equals( $saved_token, (string) $token ) ) {
				if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'unable',
						array(
							'message'  => __( 'This ticket could not be verified.', 'zeventra' ),
							'response' => 403,
						)
					);
				}
				wp_die( esc_html__( 'QR validation failed.', 'zeventra' ) );
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'unable',
						array(
							'message'  => __( 'This ticket is not eligible for check-in.', 'zeventra' ),
							'response' => 403,
						)
					);
				}
				wp_die(
					esc_html__( 'This ticket is not eligible for check-in.', 'zeventra' ),
					esc_html__( 'Booking Check-in', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			$event_id = absint( get_post_meta( $booking_id, '_zozo_event_id', true ) );
			$event_title = ( $event_id && function_exists( 'zozo_eb_get_plain_post_title' ) )
				? zozo_eb_get_plain_post_title( $event_id )
				: ( $event_id ? get_the_title( $event_id ) : '' );

			$already_checked_in = (
				'checked_in' === get_post_status( $booking_id )
				|| (bool) get_post_meta( $booking_id, '_zozo_checked_in_at', true )
			);

			// Already checked in: show status without schedule rejection or remount.
			if ( $already_checked_in ) {
				if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'already',
						array(
							'event_title' => $event_title,
							'response'    => 200,
						)
					);
				}
				wp_die(
					esc_html__( 'This ticket has already been checked in.', 'zeventra' ),
					esc_html__( 'Booking Check-in', 'zeventra' ),
					array( 'response' => 200 )
				);
			}

			if ( $event_id && class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
				$schedule = Zeventra_EB_QR_Checkin_Result::evaluate_schedule( $event_id, $booking_id );
				$ui_state = Zeventra_EB_QR_Checkin_Result::schedule_ui_state( $schedule );
				if ( '' !== $ui_state ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						$ui_state,
						array(
							'event_title' => $event_title,
							'response'    => 403,
						)
					);
				}
			}

			$checked_in = false;
			if ( class_exists( 'Zeventra_EB_Booking_Core' ) ) {
				$checked_in = Zeventra_EB_Booking_Core::mark_checked_in( $booking_id );
			}

			if ( ! $checked_in ) {
				$already_checked_in = (
					'checked_in' === get_post_status( $booking_id )
					|| (bool) get_post_meta( $booking_id, '_zozo_checked_in_at', true )
				);
			}

			if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
				if ( $checked_in ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'success',
						array(
							'event_title' => $event_title,
							'response'    => 200,
						)
					);
				}
				if ( $already_checked_in ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'already',
						array(
							'event_title' => $event_title,
							'response'    => 200,
						)
					);
				}
				Zeventra_EB_QR_Checkin_Result::render_and_exit(
					'unable',
					array(
						'event_title' => $event_title,
						'response'    => 500,
					)
				);
			}

			status_header( 200 );
			nocache_headers();

			$message = $checked_in
				? __( 'This ticket has been checked in successfully. Enjoy the event!', 'zeventra' )
				: (
					$already_checked_in
						? __( 'This ticket has already been checked in.', 'zeventra' )
						: __( 'We could not complete check-in for this ticket. Please contact event staff for help.', 'zeventra' )
				);

			wp_die(
				esc_html( $message ),
				esc_html__( 'Booking Check-in', 'zeventra' ),
				array( 'response' => 200 )
			);
		}

		/**
		 * Generate QR PNG locally.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return void
		 */
		public static function generate_qr_png( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return;
			}

			$qr_autoload = ZEVENTRA_PLUGIN_DIR . 'libraries/php-qrcode/vendor/autoload.php';

			if ( ! file_exists( $qr_autoload ) ) {
				return;
			}

			require_once $qr_autoload;

			if (
				! class_exists( '\chillerlan\QRCode\QRCode' ) ||
				! class_exists( '\chillerlan\QRCode\QROptions' ) ||
				! interface_exists( '\chillerlan\QRCode\Output\QROutputInterface' )
			) {
				return;
			}

			$scan_url = self::get_scan_url(
				$booking_id
			);

			if ( empty( $scan_url ) ) {
				return;
			}

			$qr_dir = self::ensure_qr_upload_dir( 'zozo-event-qr' );

			if ( '' === $qr_dir ) {
				return;
			}

			$file_name = 'booking-' . $booking_id . '.png';

			$file_path = trailingslashit(
				$qr_dir
			) . $file_name;

			try {

				$options = new \chillerlan\QRCode\QROptions();

				$options->outputType =
					\chillerlan\QRCode\Output\QROutputInterface::GDIMAGE_PNG;

				$options->outputBase64 = false;
				$options->scale = 6;
				$options->eccLevel = \chillerlan\QRCode\Common\EccLevel::M;

				$qrcode = new \chillerlan\QRCode\QRCode(
					$options
				);

				$qrcode->render(
					$scan_url,
					$file_path
				);

				if ( ! file_exists( $file_path ) ) {
					return;
				}

				update_post_meta(
					$booking_id,
					'_zozo_qr_png',
					wp_normalize_path( $file_path )
				);

			} catch ( \Throwable $exception ) {
				unset( $exception );
			}
		}

		/**
		 * Validate QR.
		 *
		 * @param int    $booking_id Booking.
		 * @param string $token Token.
		 *
		 * @return bool
		 */
		public static function validate_qr(
			$booking_id,
			$token
		) {

			$saved = (string) get_post_meta(
				$booking_id,
				'_zozo_qr_token',
				true
			);
			$token = (string) $token;

			if ( '' === $saved || '' === $token ) {
				return false;
			}

			return hash_equals( $saved, $token );
		}

		/**
		 * AJAX check-in from QR scanner UI.
		 *
		 * Expects decoded QR payload (booking or attendee check-in URL).
		 * All eligibility and event association are verified server-side.
		 *
		 * @return void
		 */
		public function ajax_qr_checkin() {

			if (
				! isset( $_POST['nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['nonce'] ) ),
					'zozo_qr_checkin'
				)
			) {
				$this->send_checkin_json(
					false,
					'unauthorized',
					esc_html__( 'Invalid security token.', 'zeventra' )
				);
			}

			if ( ! $this->current_user_can_qr_checkin() ) {
				$this->send_checkin_json(
					false,
					'unauthorized',
					esc_html__( 'You must be logged in as an administrator to check in tickets.', 'zeventra' )
				);
			}

			$qr_raw = isset( $_POST['qr'] )
				? sanitize_text_field( wp_unslash( $_POST['qr'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized immediately via sanitize_text_field().
				: '';

			// Bound payload length before URL/token parsing.
			if ( strlen( $qr_raw ) > 2048 ) {
				$this->send_checkin_json(
					false,
					'invalid_qr',
					esc_html__( 'Invalid QR code.', 'zeventra' )
				);
			}

			$qr = esc_url_raw( $qr_raw );
			if ( '' === $qr ) {
				$qr = sanitize_text_field( $qr_raw );
			}

			if ( '' === $qr ) {
				$this->send_checkin_json(
					false,
					'invalid_qr',
					esc_html__( 'Invalid QR code.', 'zeventra' )
				);
			}

			/*
			 * Staff event context — required. Never trust event_id from the QR
			 * payload; only the scanner-selected POST value is used for scope,
			 * and it must match the ticket's stored _zozo_event_id.
			 */
			$selected_event_id = isset( $_POST['event_id'] )
				? absint( wp_unslash( $_POST['event_id'] ) )
				: 0;

			if ( ! $selected_event_id || 'zozo_event' !== get_post_type( $selected_event_id ) ) {
				$this->send_checkin_json(
					false,
					'event_required',
					esc_html__( 'Select an event before checking in.', 'zeventra' )
				);
			}

			$booking_id  = 0;
			$attendee_id = 0;
			$token       = '';

			$parts = wp_parse_url( $qr );
			if ( ! empty( $parts['query'] ) ) {
				parse_str( $parts['query'], $query_args );
				$booking_id = isset( $query_args['booking_id'] )
					? absint( $query_args['booking_id'] )
					: 0;
				$attendee_id = isset( $query_args['attendee_id'] )
					? absint( $query_args['attendee_id'] )
					: 0;
				$token = isset( $query_args['token'] )
					? sanitize_text_field( rawurldecode( (string) $query_args['token'] ) )
					: '';
				// Deliberately ignore any event_id in the QR query string.
			}

			if ( ! $booking_id && isset( $_POST['booking_id'] ) ) {
				$booking_id = absint( wp_unslash( $_POST['booking_id'] ) );
			}

			if ( ! $attendee_id && isset( $_POST['attendee_id'] ) ) {
				$attendee_id = absint( wp_unslash( $_POST['attendee_id'] ) );
			}

			if ( '' === $token ) {
				$token = sanitize_text_field( $qr );
			}

			if ( '' === $token ) {
				$this->send_checkin_json(
					false,
					'invalid_qr',
					esc_html__( 'Invalid QR code.', 'zeventra' )
				);
			}

			// Attendee QR (canonical per-attendee check-in when present).
			if (
				$attendee_id &&
				'zozo_attendee' === get_post_type( $attendee_id ) &&
				class_exists( 'Zeventra_EB_Attendee_QR' )
			) {
				if ( ! Zeventra_EB_Attendee_QR::validate_qr( $attendee_id, $token ) ) {
					$this->send_checkin_json(
						false,
						'invalid_qr',
						esc_html__( 'QR validation failed.', 'zeventra' )
					);
				}

				$attendee_booking_id = absint(
					get_post_meta( $attendee_id, '_zozo_booking_id', true )
				);

				if ( ! self::staff_event_matches_ticket( $selected_event_id, $attendee_booking_id, $attendee_id ) ) {
					$this->send_checkin_json(
						false,
						'wrong_event',
						esc_html__( 'This ticket does not belong to the selected event.', 'zeventra' ),
						array(
							'ticket' => $this->build_ticket_result_payload( $attendee_booking_id, $attendee_id ),
						)
					);
				}

				if (
					class_exists( 'Zeventra_EB_Booking_Payment' ) &&
					$attendee_booking_id &&
					! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $attendee_booking_id )
				) {
					$this->send_checkin_json(
						false,
						'ineligible',
						esc_html__( 'This ticket is not eligible for check-in.', 'zeventra' ),
						array(
							'ticket' => $this->build_ticket_result_payload( $attendee_booking_id, $attendee_id ),
						)
					);
				}

				$ticket_payload = array(
					'ticket' => $this->build_ticket_result_payload( $attendee_booking_id, $attendee_id ),
				);

				if (
					'checked_in' === get_post_meta(
						$attendee_id,
						'_zozo_checkin_status',
						true
					)
				) {
					$this->send_checkin_json(
						true,
						'already_checked_in',
						esc_html__( 'This ticket has already been checked in.', 'zeventra' ),
						$ticket_payload
					);
				}

				$ticket_event_id = self::get_ticket_event_id( $attendee_booking_id, $attendee_id );
				$this->maybe_reject_outside_schedule(
					$ticket_event_id ? $ticket_event_id : $selected_event_id,
					$attendee_booking_id,
					$ticket_payload
				);

				$checked_in = Zeventra_EB_Attendee_QR::mark_checked_in( $attendee_id );

				if ( ! $checked_in ) {
					// Concurrent loser or race — prefer already-checked-in over generic failure.
					if (
						'checked_in' === get_post_meta( $attendee_id, '_zozo_checkin_status', true )
						|| get_post_meta( $attendee_id, '_zozo_checkin_time', true )
					) {
						$this->send_checkin_json(
							true,
							'already_checked_in',
							esc_html__( 'Already checked in.', 'zeventra' ),
							array(
								'ticket' => $this->build_ticket_result_payload( $attendee_booking_id, $attendee_id ),
							)
						);
					}

					$this->send_checkin_json(
						false,
						'error',
						esc_html__( 'Unable to check in this attendee.', 'zeventra' )
					);
				}

				$this->send_checkin_json(
					true,
					'checked_in',
					esc_html__( 'Valid — checked in successfully.', 'zeventra' ),
					array(
						'ticket' => $this->build_ticket_result_payload( $attendee_booking_id, $attendee_id ),
					)
				);
			}

			// Booking QR (booking-level check-in when no valid attendee QR matched).
			if (
				! $booking_id ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				$this->send_checkin_json(
					false,
					'not_found',
					esc_html__( 'QR validation failed.', 'zeventra' )
				);
			}

			if ( ! self::validate_qr( $booking_id, $token ) ) {
				$this->send_checkin_json(
					false,
					'invalid_qr',
					esc_html__( 'QR validation failed.', 'zeventra' )
				);
			}

			if ( ! self::staff_event_matches_ticket( $selected_event_id, $booking_id, 0 ) ) {
				$this->send_checkin_json(
					false,
					'wrong_event',
					esc_html__( 'This ticket does not belong to the selected event.', 'zeventra' ),
					array(
						'ticket' => $this->build_ticket_result_payload( $booking_id, 0 ),
					)
				);
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				$this->send_checkin_json(
					false,
					'ineligible',
					esc_html__( 'This ticket is not eligible for check-in.', 'zeventra' ),
					array(
						'ticket' => $this->build_ticket_result_payload( $booking_id, 0 ),
					)
				);
			}

			$booking_ticket_payload = array(
				'ticket' => $this->build_ticket_result_payload( $booking_id, 0 ),
			);

			if (
				'checked_in' === get_post_status( $booking_id )
				|| get_post_meta( $booking_id, '_zozo_checked_in_at', true )
			) {
				$this->send_checkin_json(
					true,
					'already_checked_in',
					esc_html__( 'This ticket has already been checked in.', 'zeventra' ),
					$booking_ticket_payload
				);
			}

			$ticket_event_id = self::get_ticket_event_id( $booking_id, 0 );
			$this->maybe_reject_outside_schedule(
				$ticket_event_id ? $ticket_event_id : $selected_event_id,
				$booking_id,
				$booking_ticket_payload
			);

			$checked_in = false;
			if ( class_exists( 'Zeventra_EB_Booking_Core' ) ) {
				$checked_in = Zeventra_EB_Booking_Core::mark_checked_in( $booking_id );
			}

			if ( ! $checked_in ) {
				if (
					'checked_in' === get_post_status( $booking_id )
					|| get_post_meta( $booking_id, '_zozo_checked_in_at', true )
				) {
					$this->send_checkin_json(
						true,
						'already_checked_in',
						esc_html__( 'Already checked in.', 'zeventra' ),
						array(
							'ticket' => $this->build_ticket_result_payload( $booking_id, 0 ),
						)
					);
				}

				$this->send_checkin_json(
					false,
					'error',
					esc_html__( 'Unable to check in this booking.', 'zeventra' )
				);
			}

			$this->send_checkin_json(
				true,
				'checked_in',
				esc_html__( 'Valid — checked in successfully.', 'zeventra' ),
				array(
					'ticket' => $this->build_ticket_result_payload( $booking_id, 0 ),
				)
			);
		}

		/**
		 * Stream a QR PNG to authorized staff (admin preview).
		 *
		 * Direct uploads URLs are blocked via .htaccess when the QR directory
		 * is protected. PDFs continue to embed from the filesystem path meta.
		 *
		 * @return void
		 */
		public function ajax_serve_qr_image() {

			$type = isset( $_GET['type'] )
				? sanitize_key( wp_unslash( $_GET['type'] ) )
				: '';
			$id   = isset( $_GET['id'] )
				? absint( wp_unslash( $_GET['id'] ) )
				: 0;
			$nonce = isset( $_GET['nonce'] )
				? sanitize_text_field( wp_unslash( $_GET['nonce'] ) )
				: '';

			if ( ! $id || ! in_array( $type, array( 'booking', 'attendee' ), true ) ) {
				status_header( 400 );
				exit;
			}

			if ( ! wp_verify_nonce( $nonce, 'zozo_qr_image_' . $type . '_' . $id ) ) {
				status_header( 403 );
				exit;
			}

			if ( ! $this->current_user_can_qr_checkin() ) {
				status_header( 403 );
				exit;
			}

			$meta_key = ( 'attendee' === $type ) ? '_zozo_attendee_qr_png' : '_zozo_qr_png';
			$post_type = ( 'attendee' === $type ) ? 'zozo_attendee' : 'zozo_booking';

			if ( $post_type !== get_post_type( $id ) ) {
				status_header( 404 );
				exit;
			}

			$path = (string) get_post_meta( $id, $meta_key, true );
			$path = wp_normalize_path( $path );

			$upload_dir = wp_upload_dir();
			$base       = ! empty( $upload_dir['basedir'] )
				? wp_normalize_path( (string) $upload_dir['basedir'] )
				: '';

			$allowed_dirs = array(
				trailingslashit( $base ) . 'zozo-event-qr',
				trailingslashit( $base ) . 'zozo-attendee-qr',
			);

			$allowed = false;
			if ( '' !== $base && '' !== $path && file_exists( $path ) && is_file( $path ) ) {
				foreach ( $allowed_dirs as $dir ) {
					$dir = trailingslashit( wp_normalize_path( $dir ) );
					if ( 0 === strpos( $path, $dir ) ) {
						$allowed = true;
						break;
					}
				}
			}

			if ( ! $allowed ) {
				status_header( 404 );
				exit;
			}

			nocache_headers();
			header( 'Content-Type: image/png' );
			header( 'Content-Length: ' . (string) filesize( $path ) );
			header( 'X-Content-Type-Options: nosniff' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Binary image stream.
			readfile( $path );
			exit;
		}
	}

	new Zeventra_EB_Booking_QR();
}