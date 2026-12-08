<?php
/**
 * Attendee QR System
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

use Zeventra\Helper;

if ( ! class_exists( 'Zeventra_EB_Attendee_QR' ) ) {

	class Zeventra_EB_Attendee_QR {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'init',
				array(
					$this,
					'register_endpoint',
				)
			);

			add_action(
				'template_redirect',
				array(
					$this,
					'process_scan',
				)
			);

			add_action(
				'save_post_zozo_attendee',
				array(
					$this,
					'generate_token',
				),
				20
			);

			// After free/paid confirmation — generate attendee QR once per confirm.
			add_action(
				'zozo_booking_created',
				array(
					$this,
					'ensure_attendee_qrs_for_booking',
				),
				6
			);
		}

		/**
		 * Register endpoint.
		 *
		 * @return void
		 */
		public function register_endpoint() {

			add_rewrite_rule(
				'^attendee-checkin/?',
				'index.php?zozo_attendee_checkin=1',
				'top'
			);

			add_rewrite_tag(
				'%zozo_attendee_checkin%',
				'([^&]+)'
			);
		}

		/**
		 * Generate attendee token.
		 *
		 * Tokens are only created once the parent booking is ticket-eligible
		 * (paid / free / partially_refunded). Existing tokens are never rotated.
		 *
		 * @param int $attendee_id Attendee ID.
		 *
		 * @return void
		 */
		public function generate_token(
			$attendee_id
		) {

			if (
				'zozo_attendee' !== get_post_type(
					$attendee_id
				)
			) {
				return;
			}

			$token = get_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_token',
				true
			);

			if ( ! empty( $token ) ) {
				return;
			}

			$booking_id = absint(
				get_post_meta( $attendee_id, '_zozo_booking_id', true )
			);

			if (
				! $booking_id ||
				! class_exists( 'Zeventra_EB_Booking_Payment' ) ||
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return;
			}

			$token = wp_generate_password(
				40,
				false,
				false
			);

			update_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_token',
				$token
			);
		}

		/**
		 * Ensure each attendee for a confirmed booking has a QR token and PNG.
		 *
		 * Idempotent: existing tokens are kept; missing PNGs are generated.
		 *
		 * @param int $booking_id Booking ID.
		 * @return void
		 */
		public function ensure_attendee_qrs_for_booking( $booking_id ) {

			$booking_id = absint( $booking_id );

			if (
				! $booking_id ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return;
			}

			$attendees = get_posts(
				array(
					'post_type'              => 'zozo_attendee',
					'post_status'            => 'any',
					'posts_per_page'         => -1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'             => array(
						array(
							'key'   => '_zozo_booking_id',
							'value' => $booking_id,
						),
					),
				)
			);

			foreach ( $attendees as $attendee_id ) {
				$attendee_id = absint( $attendee_id );
				if ( ! $attendee_id ) {
					continue;
				}

				$this->generate_token( $attendee_id );
				self::generate_qr_png( $attendee_id );
			}
		}

		/**
		 * Get scan URL.
		 *
		 * @param int $attendee_id Attendee ID.
		 *
		 * @return string
		 */
		public static function get_scan_url( $attendee_id ) {

			$token = get_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_token',
				true
			);

			$url = add_query_arg(
				array(
					'attendee_id' => absint( $attendee_id ),
					'token' => $token,
				),
				home_url( '/attendee-checkin/' )
			);

			return $url;
		}


		/**
		 * Get QR image URL.
		 *
		 * @param int $attendee_id Attendee ID.
		 *
		 * @return string
		 */
		public static function get_qr_image_url( $attendee_id ) {

			$attendee_id = absint( $attendee_id );

			if ( ! $attendee_id ) {
				return '';
			}

			if ( 'zozo_attendee' !== get_post_type( $attendee_id ) ) {
				return '';
			}

			$qr_file = get_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_png',
				true
			);

			/*
			* Generate the QR when:
			* - no path is stored, or
			* - the stored file no longer exists.
			*/
			if (
				empty( $qr_file ) ||
				! is_string( $qr_file ) ||
				! file_exists( wp_normalize_path( $qr_file ) )
			) {

				// Remove stale QR path before generating a fresh file.
				delete_post_meta(
					$attendee_id,
					'_zozo_attendee_qr_png'
				);

				self::generate_qr_png(
					$attendee_id
				);

				$qr_file = get_post_meta(
					$attendee_id,
					'_zozo_attendee_qr_png',
					true
				);
			}

			if (
				empty( $qr_file ) ||
				! is_string( $qr_file )
			) {
				return '';
			}

			$qr_file = wp_normalize_path( $qr_file );

			if (
				! file_exists( $qr_file ) ||
				! is_file( $qr_file ) ||
				! is_readable( $qr_file )
			) {
				return '';
			}

			return esc_url_raw(
				add_query_arg(
					array(
						'action' => 'zozo_qr_image',
						'type'   => 'attendee',
						'id'     => $attendee_id,
						'nonce'  => wp_create_nonce( 'zozo_qr_image_attendee_' . $attendee_id ),
					),
					admin_url( 'admin-ajax.php' )
				)
			);
		}


		/**
		 * Generate PNG.
		 *
		 * @param int $attendee_id Attendee ID.
		 *
		 * @return void
		 */
		public static function generate_qr_png( $attendee_id ) {

			$attendee_id = absint( $attendee_id );

			if ( ! $attendee_id ) {
				return;
			}

			if ( 'zozo_attendee' !== get_post_type( $attendee_id ) ) {
				return;
			}

			$booking_id = absint(
				get_post_meta( $attendee_id, '_zozo_booking_id', true )
			);

			if (
				! $booking_id ||
				! class_exists( 'Zeventra_EB_Booking_Payment' ) ||
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return;
			}

			$qr_autoload =
				ZEVENTRA_PLUGIN_DIR .
				'libraries/php-qrcode/vendor/autoload.php';

			if ( ! file_exists( $qr_autoload ) ) {
				return;
			}

			require_once $qr_autoload;

			if (
				! class_exists( '\chillerlan\QRCode\QRCode' ) ||
				! class_exists( '\chillerlan\QRCode\QROptions' ) ||
				! interface_exists(
					'\chillerlan\QRCode\Output\QROutputInterface'
				)
			) {
				return;
			}

			/*
			* Make sure the attendee has a token before creating
			* the QR code (never rotate an existing token).
			*/
			$token = get_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_token',
				true
			);

			if ( empty( $token ) ) {

				$token = wp_generate_password(
					40,
					false,
					false
				);

				update_post_meta(
					$attendee_id,
					'_zozo_attendee_qr_token',
					$token
				);
			}

			$scan_url = self::get_scan_url(
				$attendee_id
			);

			if ( empty( $scan_url ) ) {
				return;
			}

			$qr_dir = class_exists( 'Zeventra_EB_Booking_QR' )
				? Zeventra_EB_Booking_QR::ensure_qr_upload_dir( 'zozo-attendee-qr' )
				: '';

			if ( '' === $qr_dir ) {
				return;
			}

			$file_name =
				'attendee-' .
				$attendee_id .
				'.png';

			$file_path =
				trailingslashit(
					$qr_dir
				) .
				$file_name;

			try {

				$options = new \chillerlan\QRCode\QROptions();

				$options->outputType =
					\chillerlan\QRCode\Output\QROutputInterface::GDIMAGE_PNG;

				$options->outputBase64 = false;
				$options->scale        = 6;
				$options->eccLevel     = \chillerlan\QRCode\Common\EccLevel::M;

				$qrcode = new \chillerlan\QRCode\QRCode(
					$options
				);

				/*
				* chillerlan/php-qrcode writes the PNG directly
				* to this file.
				*/
				$qrcode->render(
					$scan_url,
					$file_path
				);

				if (
					! file_exists( $file_path ) ||
					! is_file( $file_path ) ||
					filesize( $file_path ) <= 0
				) {
					return;
				}

				update_post_meta(
					$attendee_id,
					'_zozo_attendee_qr_png',
					wp_normalize_path( $file_path )
				);

				do_action(
					'zozo_attendee_qr_generated',
					$attendee_id
				);

			} catch ( \Throwable $exception ) {
				unset( $exception );
			}
		}


		/**
		 * Generate attendee QR code as a PNG data URI.
		 *
		 * @param int $attendee_id Attendee ID.
		 *
		 * @return string
		 */
		public static function get_qr_data_uri( $attendee_id ) {

			$attendee_id = absint( $attendee_id );

			if (
				! $attendee_id ||
				'zozo_attendee' !== get_post_type( $attendee_id )
			) {
				return '';
			}

			$booking_id = absint(
				get_post_meta( $attendee_id, '_zozo_booking_id', true )
			);

			if (
				! $booking_id ||
				! class_exists( 'Zeventra_EB_Booking_Payment' ) ||
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return '';
			}

			$autoload = ZEVENTRA_PLUGIN_DIR .
				'libraries/php-qrcode/vendor/autoload.php';

			if ( ! file_exists( $autoload ) ) {
				return '';
			}

			require_once $autoload;

			if (
				! class_exists( '\chillerlan\QRCode\QRCode' ) ||
				! class_exists( '\chillerlan\QRCode\QROptions' ) ||
				! interface_exists( '\chillerlan\QRCode\Output\QROutputInterface' )
			) {
				return '';
			}

			$token = get_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_token',
				true
			);

			if ( empty( $token ) ) {

				$token = wp_generate_password(
					40,
					false,
					false
				);

				update_post_meta(
					$attendee_id,
					'_zozo_attendee_qr_token',
					$token
				);
			}

			$scan_url = self::get_scan_url(
				$attendee_id
			);

			if ( empty( $scan_url ) ) {
				return '';
			}

			$qr_dir = class_exists( 'Zeventra_EB_Booking_QR' )
				? Zeventra_EB_Booking_QR::ensure_qr_upload_dir( 'zozo-attendee-qr' )
				: '';

			if ( '' === $qr_dir ) {
				return '';
			}

			$file_path = trailingslashit(
				$qr_dir
			) . 'attendee-' . $attendee_id . '.png';

			try {

				$options = new \chillerlan\QRCode\QROptions();

				$options->outputType =
					\chillerlan\QRCode\Output\QROutputInterface::GDIMAGE_PNG;

				$options->outputBase64 = false;
				$options->scale        = 6;
				$options->eccLevel     = \chillerlan\QRCode\Common\EccLevel::M;

				$qrcode = new \chillerlan\QRCode\QRCode(
					$options
				);

				/*
				* Generate PNG file locally.
				*/
				$qrcode->render(
					$scan_url,
					$file_path
				);

				/*
				* Verify the generated PNG.
				*/
				if (
					! file_exists( $file_path ) ||
					! is_file( $file_path ) ||
					! is_readable( $file_path ) ||
					filesize( $file_path ) <= 0
				) {
					return '';
				}

				$png_data = file_get_contents( $file_path );

				if ( false === $png_data || '' === $png_data ) {
					return '';
				}

				/*
				* Verify PNG signature.
				*/
				if (
					"\x89PNG\r\n\x1a\n" !== substr(
						$png_data,
						0,
						8
					)
				) {
					return '';
				}

				/*
				* Store the generated file path too.
				* This keeps the existing QR system compatible.
				*/
				update_post_meta(
					$attendee_id,
					'_zozo_attendee_qr_png',
					wp_normalize_path( $file_path )
				);

				/*
				* Return directly usable Dompdf data URI.
				*/
				return 'data:image/png;base64,' .
					base64_encode( $png_data );

			} catch ( \Throwable $exception ) {
				unset( $exception );
				return '';
			}
		}

		/**
		 * Process scan.
		 *
		 * @return void
		 */
		/**
		 * Process scan.
		 *
		 * @return void
		 */
		public function process_scan() {

			if ( ! get_query_var( 'zozo_attendee_checkin' ) ) {
				return;
			}

			// Administrators only — reject before any ticket lookup or side effects.
			if (
				! class_exists( 'Zeventra_EB_Booking_QR' ) ||
				! Zeventra_EB_Booking_QR::user_can_perform_checkin()
			) {
				if ( class_exists( 'Zeventra_EB_Booking_QR' ) ) {
					Zeventra_EB_Booking_QR::deny_unauthorized_checkin( 'attendee' );
				}
				wp_die(
					esc_html__( 'You must be logged in as an administrator to check in tickets.', 'zeventra' ),
					esc_html__( 'Attendee Check-in', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			$attendee_raw = filter_input( INPUT_GET, 'attendee_id' );
			$attendee_id  = ( null !== $attendee_raw && false !== $attendee_raw )
				? absint( $attendee_raw )
				: 0;

			$token_raw = filter_input( INPUT_GET, 'token' );
			$token     = ( null !== $token_raw && false !== $token_raw )
				? sanitize_text_field( (string) $token_raw )
				: '';

			if ( ! $attendee_id || empty( $token ) || 'zozo_attendee' !== get_post_type( $attendee_id ) ) {
				if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'unable',
						array(
							'message'  => __( 'This ticket could not be verified.', 'zeventra' ),
							'response' => 403,
						)
					);
				}
				wp_die( esc_html__( 'Invalid attendee QR.', 'zeventra' ) );
			}

			$saved_token = get_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_token',
				true
			);

			if (
				empty( $saved_token ) ||
				! hash_equals(
					(string) $saved_token,
					(string) $token
				)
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
				wp_die( esc_html__( 'QR validation failed.', 'zeventra' ) );
			}

			$booking_id = absint(
				get_post_meta( $attendee_id, '_zozo_booking_id', true )
			);

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				$booking_id &&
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
					esc_html__( 'Attendee Check-in', 'zeventra' ),
					array( 'response' => 403 )
				);
			}

			/*
			|--------------------------------------------------------------------------
			| Get Event
			|--------------------------------------------------------------------------
			*/

			$event_id = absint(
				get_post_meta(
					$attendee_id,
					'_zozo_event_id',
					true
				)
			);

			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'unable',
						array(
							'message'  => __( 'This ticket could not be verified.', 'zeventra' ),
							'response' => 403,
						)
					);
				}
				wp_die( esc_html__( 'Invalid event.', 'zeventra' ) );
			}

			$event_title = function_exists( 'zozo_eb_get_plain_post_title' )
				? zozo_eb_get_plain_post_title( $event_id )
				: get_the_title( $event_id );

			/*
			|--------------------------------------------------------------------------
			| QR Settings
			|--------------------------------------------------------------------------
			*/

			$enable_qr = get_post_meta(
				$event_id,
				'_zozo_ticket_enable_qr',
				true
			);

			if ( ! $enable_qr ) {
				if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
					Zeventra_EB_QR_Checkin_Result::render_and_exit(
						'unable',
						array(
							'message'     => __( 'QR check-in is disabled for this event.', 'zeventra' ),
							'event_title' => $event_title,
							'response'    => 403,
						)
					);
				}
				wp_die( esc_html__( 'QR action is disabled.', 'zeventra' ) );
			}

			/*
			|--------------------------------------------------------------------------
			| Already checked in (preserve record; skip schedule / remount).
			|--------------------------------------------------------------------------
			*/

			$already_checked_in = (
				'checked_in' === get_post_meta(
					$attendee_id,
					'_zozo_checkin_status',
					true
				)
			);

			/*
			|--------------------------------------------------------------------------
			| Schedule window — reject before mark; already-checked skips this.
			|--------------------------------------------------------------------------
			*/

			if ( ! $already_checked_in && class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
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

			/*
			|--------------------------------------------------------------------------
			| Persist check-in before any action response (url/text/html/file/default).
			|--------------------------------------------------------------------------
			*/

			if ( ! $already_checked_in ) {
				$checked_in = self::mark_checked_in( $attendee_id );

				if ( ! $checked_in ) {
					// Race: concurrent winner may have checked in.
					$already_checked_in = (
						'checked_in' === get_post_meta( $attendee_id, '_zozo_checkin_status', true )
					);
					if ( ! $already_checked_in ) {
						if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
							Zeventra_EB_QR_Checkin_Result::render_and_exit(
								'unable',
								array(
									'event_title' => $event_title,
									'response'    => 500,
								)
							);
						}
						wp_die(
							esc_html__( 'Unable to check in this attendee.', 'zeventra' ),
							esc_html__( 'Attendee Check-in', 'zeventra' ),
							array( 'response' => 500 )
						);
					}
				}
			}

			$action = get_post_meta(
				$event_id,
				'_zozo_ticket_qr_action',
				true
			);

			switch ( $action ) {

				/*
				----------------------------------------------------
				URL
				----------------------------------------------------
				*/

				case 'url':

					$url = get_post_meta(
						$event_id,
						'_zozo_ticket_qr_url',
						true
					);

					if ( ! empty( $url ) ) {

						wp_safe_redirect(
							esc_url_raw( $url )
						);

						exit;
					}

					break;

				/*
				----------------------------------------------------
				TEXT
				----------------------------------------------------
				*/

				case 'text':

					$text = get_post_meta(
						$event_id,
						'_zozo_ticket_qr_text',
						true
					);

					wp_die(
						wp_kses(
							wpautop(
								esc_html( $text )
							),
							Helper::get_allowed_tags()
						),
						esc_html__(
							'QR Information',
							'zeventra'
						)
					);

					break;

				/*
				----------------------------------------------------
				HTML
				----------------------------------------------------
				*/

				case 'html':

					$html = get_post_meta(
						$event_id,
						'_zozo_ticket_qr_html',
						true
					);

					wp_die(
						wp_kses_post(
							$html
						),
						esc_html__(
							'QR Information',
							'zeventra'
						)
					);

					break;

				/*
				----------------------------------------------------
				FILE
				----------------------------------------------------
				*/

				case 'file':

				$file = get_post_meta(
					$event_id,
					'_zozo_ticket_qr_file',
					true
				);

				if ( ! empty( $file ) ) {

					$ext = strtolower(
						pathinfo(
							wp_parse_url( $file, PHP_URL_PATH ),
							PATHINFO_EXTENSION
						)
					);

					$image_types = array(
						'jpg',
						'jpeg',
						'png',
						'gif',
						'webp',
						'svg'
					);

					ob_start();
					?>

					<div style="max-width:900px;margin:40px auto;text-align:center;font-family:Arial,sans-serif;">

						<h2><?php esc_html_e( 'Event File', 'zeventra' ); ?></h2>

						<?php if ( in_array( $ext, $image_types, true ) ) : ?>

							<p>
								<img
									src="<?php echo esc_url( $file ); ?>"
									style="max-width:100%;height:auto;border:1px solid #ddd;padding:10px;"
								>
							</p>

						<?php endif; ?>

						<p>

							<a
								href="<?php echo esc_url( $file ); ?>"
								download
								class="button button-primary"
								style="display:inline-block;background:#2271b1;color:#fff;text-decoration:none;border-radius:4px;"
							>
								<?php esc_html_e( 'Download File', 'zeventra' ); ?>
							</a>

						</p>

					</div>

					<?php

					wp_die(
						wp_kses(
							ob_get_clean(),
							Helper::get_allowed_tags()
						),
						esc_html__( 'Event File', 'zeventra' )
					);
				}

				break;
			}

			/*
			|--------------------------------------------------------------------------
			| Default Success Page (attendee check-in)
			|--------------------------------------------------------------------------
			*/

			$attendee_name = sanitize_text_field(
				(string) get_post_meta(
					$attendee_id,
					'_zozo_attendee_name',
					true
				)
			);

			$result_args = array(
				'event_title' => isset( $event_title ) ? $event_title : '',
				'response'    => 200,
			);
			if ( $attendee_name ) {
				$result_args['detail'] = $attendee_name;
			}

			if ( class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {
				Zeventra_EB_QR_Checkin_Result::render_and_exit(
					$already_checked_in ? 'already' : 'success',
					$result_args
				);
			}

			wp_die(
				esc_html(
					$already_checked_in
						? __( 'This ticket has already been checked in.', 'zeventra' )
						: __( 'This ticket has been checked in successfully. Enjoy the event!', 'zeventra' )
				),
				esc_html__( 'Attendee Check-in', 'zeventra' ),
				array( 'response' => 200 )
			);
		}

		/**
		 * Mark an attendee as checked in.
		 *
		 * Uses the attendee meta model:
		 * - `_zozo_checkin_status` → `checked_in`
		 * - `_zozo_checkin_time` → MySQL datetime
		 *
		 * Mirrors Zeventra_EB_Booking_Core::mark_checked_in() for bookings.
		 *
		 * @param int $attendee_id Attendee post ID.
		 * @return bool True when a new check-in was persisted; false if invalid or already checked in.
		 */
		public static function mark_checked_in( $attendee_id ) {
			global $wpdb;

			$attendee_id = absint( $attendee_id );

			if (
				! $attendee_id ||
				'zozo_attendee' !== get_post_type( $attendee_id )
			) {
				return false;
			}

			$booking_id = absint(
				get_post_meta( $attendee_id, '_zozo_booking_id', true )
			);

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				$booking_id &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return false;
			}

			if (
				'checked_in' === get_post_meta(
					$attendee_id,
					'_zozo_checkin_status',
					true
				)
			) {
				return false;
			}

			if (
				get_post_meta(
					$attendee_id,
					'_zozo_checkin_time',
					true
				)
			) {
				return false;
			}

			$lock_name = 'zozo_eb_checkin_a_' . $attendee_id;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL GET_LOCK serializes check-in; no WP caching equivalent.
			$lock_got = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT GET_LOCK(%s, %d)',
					$lock_name,
					5
				)
			);

			if ( null === $lock_got || '1' !== (string) $lock_got ) {
				return false;
			}

			$release_lock = static function () use ( $wpdb, $lock_name ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL RELEASE_LOCK has no WP caching equivalent.
				$wpdb->get_var(
					$wpdb->prepare(
						'SELECT RELEASE_LOCK(%s)',
						$lock_name
					)
				);
			};

			// Re-validate under lock.
			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				$booking_id &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				$release_lock();
				return false;
			}

			if (
				'checked_in' === get_post_meta(
					$attendee_id,
					'_zozo_checkin_status',
					true
				)
				|| get_post_meta( $attendee_id, '_zozo_checkin_time', true )
			) {
				$release_lock();
				return false;
			}

			$checked_at = current_time( 'mysql' );

			update_post_meta(
				$attendee_id,
				'_zozo_checkin_status',
				'checked_in'
			);

			update_post_meta(
				$attendee_id,
				'_zozo_checkin_time',
				$checked_at
			);

			update_post_meta(
				$attendee_id,
				'_zozo_checkin_by',
				get_current_user_id()
			);

			$ok = (
				'checked_in' === get_post_meta(
					$attendee_id,
					'_zozo_checkin_status',
					true
				)
			);

			$release_lock();

			if ( $ok ) {
				/**
				 * Fires after a successful attendee check-in is persisted.
				 *
				 * Distinct from zozo_booking_checkedin (booking-level QR).
				 * Listeners receive attendee ID then booking ID.
				 *
				 * @param int $attendee_id Attendee post ID.
				 * @param int $booking_id  Related booking post ID (may be 0).
				 */
				do_action(
					'zozo_attendee_checkedin',
					$attendee_id,
					$booking_id
				);
			}

			return $ok;
		}

		/**
		 * Validate QR.
		 *
		 * @param int    $attendee_id Attendee.
		 * @param string $token Token.
		 *
		 * @return bool
		 */
		public static function validate_qr(
			$attendee_id,
			$token
		) {

			$saved = (string) get_post_meta(
				$attendee_id,
				'_zozo_attendee_qr_token',
				true
			);
			$token = (string) $token;

			if ( '' === $saved || '' === $token ) {
				return false;
			}

			return hash_equals( $saved, $token );
		}

		/**
		 * Check-in date.
		 *
		 * @param int $attendee_id Attendee.
		 *
		 * @return string
		 */
		public static function get_checkin_time(
			$attendee_id
		) {

			return (string) get_post_meta(
				$attendee_id,
				'_zozo_checkin_time',
				true
			);
		}
	}

	new Zeventra_EB_Attendee_QR();
}