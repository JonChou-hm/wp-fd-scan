<?php
/**
 * Booking Cleanup Manager
 *
 * Manual cleanup only.
 *
 * IMPORTANT:
 * - Automatic cleanup has been removed.
 * - Cleanup runs only when the administrator clicks
 *   the "Run Cleanup Now" button.
 * - Existing cleanup days/hours logic is preserved.
 * - Existing booking status logic is preserved.
 * - Events are never deleted.
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Cleanup' ) ) {

	class Zeventra_EB_Booking_Cleanup {

		/**
		 * Status option keys that gate booking deletion.
		 *
		 * @var string[]
		 */
		const STATUS_OPTION_KEYS = array(
			'cleanup_cancelled',
			'cleanup_checkedin',
			'cleanup_refunded',
			'cleanup_paid',
			'cleanup_pending',
			'cleanup_failed',
		);

		/**
		 * Artifact option keys.
		 *
		 * @var string[]
		 */
		const ARTIFACT_OPTION_KEYS = array(
			'cleanup_ticket_pdf',
			'cleanup_qr',
			'cleanup_attendee_pdf',
			'cleanup_uploads',
		);

		/**
		 * Last manual/run_cleanup result (no booking payloads).
		 *
		 * @var array{deleted:int,reason:string,old_bookings:int,matched:int}
		 */
		private $last_run_result = array(
			'deleted'      => 0,
			'reason'       => '',
			'old_bookings' => 0,
			'matched'      => 0,
		);

		/**
		 * Constructor.
		 */
		public function __construct() {

			/*
			 * -------------------------------------------------
			 * MANUAL CLEANUP ONLY
			 * -------------------------------------------------
			 *
			 * IMPORTANT:
			 *
			 * The old automatic cleanup hooks have been removed:
			 *
			 * - init
			 * - register_schedule()
			 * - zozo_booking_cleanup_event
			 * - wp_schedule_event()
			 * - wp_unschedule_event()
			 *
			 * Cleanup is now triggered ONLY by the dashboard
			 * cleanup button.
			 */

			add_action(
				'admin_post_zozo_run_booking_cleanup',
				array(
					$this,
					'manual_cleanup',
				)
			);
		}


		/**
		 * Manual Cleanup.
		 *
		 * @return void
		 */
		public function manual_cleanup() {

			/*
			 * Permission check.
			 */
			if ( ! current_user_can( 'manage_options' ) ) {

				wp_die(
					esc_html__(
						'You do not have sufficient permissions to run booking cleanup.',
						'zeventra'
					),
					esc_html__(
						'Cleanup failed',
						'zeventra'
					),
					array(
						'response' => 403,
					)
				);
			}

			/*
			 * Verify nonce.
			 */
			check_admin_referer(
				'zozo_booking_cleanup'
			);

			/*
			 * -------------------------------------------------
			 * DOUBLE CONFIRMATION
			 * -------------------------------------------------
			 *
			 * These fields are submitted by the cleanup
			 * confirmation popup.
			 *
			 * Both checkboxes must be checked.
			 */

			$confirm_delete = isset(
				$_POST['zozo_cleanup_confirmed']
			)
				? sanitize_text_field(
					wp_unslash(
						$_POST['zozo_cleanup_confirmed']
					)
				)
				: '';

			$confirm_backup = isset(
				$_POST['zozo_cleanup_backup_confirmed']
			)
				? sanitize_text_field(
					wp_unslash(
						$_POST['zozo_cleanup_backup_confirmed']
					)
				)
				: '';

			/*
			 * Require both confirmations.
			 */
			if (
				'1' !== $confirm_delete ||
				'1' !== $confirm_backup
			) {

				wp_die(
					esc_html__(
						'Cleanup was not confirmed. No booking data was deleted.',
						'zeventra'
					),
					esc_html__(
						'Cleanup cancelled',
						'zeventra'
					),
					array(
						'response' => 400,
					)
				);
			}

			/*
			 * Dashboard redirect URL.
			 */
			$redirect = add_query_arg(
				array(
					'post_type' => 'zozo_booking',
					'page'      => 'zozo-booking-dashboard',
				),
				admin_url( 'edit.php' )
			);

			/*
			 * -------------------------------------------------
			 * RUN OLD CLEANUP LOGIC
			 * -------------------------------------------------
			 *
			 * The old cleanup cutoff and status logic is
			 * intentionally preserved.
			 */
			$deleted = (int) $this->run_cleanup( true );
			$result  = $this->get_last_run_result();

			/*
			 * Return to dashboard.
			 */
			wp_safe_redirect(
				add_query_arg(
					array(
						'zozo_cleanup'        => 'done',
						'deleted'             => absint( $deleted ),
						'zozo_cleanup_reason' => sanitize_key( (string) $result['reason'] ),
					),
					$redirect
				)
			);

			exit;
		}

		/**
		 * Last cleanup run summary.
		 *
		 * @return array{deleted:int,reason:string,old_bookings:int,matched:int}
		 */
		public function get_last_run_result() {
			return $this->last_run_result;
		}

		/**
		 * Whether a cleanup toggle is explicitly enabled.
		 *
		 * Missing keys and explicit off values are treated as disabled.
		 *
		 * @param array  $options Option bag.
		 * @param string $key     Option key.
		 * @return bool
		 */
		public static function is_cleanup_flag_enabled( $options, $key ) {

			if ( ! is_array( $options ) || '' === (string) $key ) {
				return false;
			}

			return ! empty( $options[ $key ] );
		}

		/**
		 * Whether any booking-status cleanup toggle is enabled.
		 *
		 * @param array $options Option bag.
		 * @return bool
		 */
		public static function has_enabled_cleanup_status( $options ) {

			foreach ( self::STATUS_OPTION_KEYS as $key ) {
				if ( self::is_cleanup_flag_enabled( $options, $key ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Public eligibility check (same rules as deletion gates).
		 *
		 * @param string $post_status    Booking post status.
		 * @param string $payment_status Payment status.
		 * @param array  $options        Cleanup settings.
		 * @return bool
		 */
		public static function is_booking_eligible_for_cleanup( $post_status, $payment_status, $options ) {

			$post_status = sanitize_key( (string) $post_status );
			$payment_status = sanitize_key( (string) $payment_status );
			$options = is_array( $options ) ? $options : array();

			if ( 'cancelled' === $post_status ) {
				return self::is_cleanup_flag_enabled( $options, 'cleanup_cancelled' );
			}

			if ( 'checked_in' === $post_status || 'checkedin' === $post_status ) {
				return self::is_cleanup_flag_enabled( $options, 'cleanup_checkedin' );
			}

			if ( 'refunded' === $post_status ) {
				return self::is_cleanup_flag_enabled( $options, 'cleanup_refunded' );
			}

			switch ( $payment_status ) {

				case 'paid':
					return self::is_cleanup_flag_enabled( $options, 'cleanup_paid' );

				case 'pending':
				case 'unpaid':
				case 'pending_payment':
					return self::is_cleanup_flag_enabled( $options, 'cleanup_pending' );

				case 'failed':
					return self::is_cleanup_flag_enabled( $options, 'cleanup_failed' );

				case 'cancelled':
					return self::is_cleanup_flag_enabled( $options, 'cleanup_cancelled' );

				case 'refunded':
					return self::is_cleanup_flag_enabled( $options, 'cleanup_refunded' );

				case 'checked_in':
				case 'checkedin':
					return self::is_cleanup_flag_enabled( $options, 'cleanup_checkedin' );
			}

			return false;
		}

		/**
		 * Check whether this booking should be deleted.
		 *
		 * Cancelled / checked-in can be booking post statuses.
		 * Paid / pending / failed / refunded are payment statuses.
		 *
		 * @param string $post_status    Booking post status.
		 * @param string $payment_status Payment status.
		 * @param array  $options        Cleanup settings.
		 *
		 * @return bool
		 */
		private function can_delete_booking(
			$post_status,
			$payment_status,
			$options
		) {
			return self::is_booking_eligible_for_cleanup(
				$post_status,
				$payment_status,
				$options
			);
		}


		/**
		 * Check payment status.
		 *
		 * @param string $status  Payment status.
		 * @param array  $options Cleanup settings.
		 *
		 * @return bool
		 */
		private function can_delete_status(
			$status,
			$options
		) {
			return self::is_booking_eligible_for_cleanup(
				'',
				$status,
				$options
			);
		}


		/**
		 * Cleanup Process.
		 *
		 * IMPORTANT:
		 *
		 * This is the old cleanup logic.
		 *
		 * It uses:
		 *
		 * - cleanup_mode
		 * - cleanup_days
		 * - cleanup_hours
		 *
		 * and the existing booking status settings.
		 *
		 * Automatic scheduling has been removed.
		 *
		 * @param bool $return_count Return deleted count.
		 *
		 * @return int|null
		 */
		public function run_cleanup(
			$return_count = false
		) {

			$options = get_option(
				'zozo_eventcalendar',
				array()
			);

			$this->last_run_result = array(
				'deleted'      => 0,
				'reason'       => 'no_old',
				'old_bookings' => 0,
				'matched'      => 0,
			);

			/*
			 * -------------------------------------------------
			 * AUTOMATIC ENABLE FLAG (REMOVED)
			 * -------------------------------------------------
			 *
			 * The former automatic-cleanup enable option is no
			 * longer in the settings UI or save path, and is
			 * intentionally not read here.
			 *
			 * Manual "Run Cleanup Now" must not depend on that
			 * obsolete flag. Timing and status behaviour still
			 * use cleanup_mode / cleanup_days / cleanup_hours
			 * and the cleanup_* status / artifact keys when
			 * present in zozo_eventcalendar. Missing status keys
			 * never enable deletion.
			 */

			/*
			 * -------------------------------------------------
			 * CALCULATE CUTOFF
			 * -------------------------------------------------
			 *
			 * This is the original cleanup timing logic.
			 */

			$mode = ! empty(
				$options['cleanup_mode']
			)
				? $options['cleanup_mode']
				: 'days';

			if ( 'hours' === $mode ) {

				$hours = max(
					1,
					absint(
						isset( $options['cleanup_hours'] ) ? $options['cleanup_hours'] : 0
					)
				);

				$cutoff = strtotime(
					'-' . $hours . ' hours'
				);

			} else {

				$days = max(
					1,
					absint(
						isset( $options['cleanup_days'] ) ? $options['cleanup_days'] : 0
					)
				);

				$cutoff = strtotime(
					'-' . $days . ' days'
				);
			}


			/*
			 * -------------------------------------------------
			 * GET BOOKINGS
			 * -------------------------------------------------
			 *
			 * Original booking date cutoff.
			 */
			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => 'any',
					'posts_per_page' => -1,

					'date_query' => array(
						array(
							'before' => gmdate(
								'Y-m-d H:i:s',
								$cutoff
							),
						),
					),

					'fields' => 'ids',
				)
			);

			$old_count = is_array( $bookings ) ? count( $bookings ) : 0;
			$this->last_run_result['old_bookings'] = $old_count;

			if ( empty( $bookings ) ) {
				$this->last_run_result['reason'] = 'no_old';

				return $return_count
					? 0
					: null;
			}

			if ( ! self::has_enabled_cleanup_status( $options ) ) {
				$this->last_run_result['reason'] = 'no_statuses';

				update_option(
					'zozo_booking_cleanup_log',
					array(
						'date'    => current_time( 'mysql' ),
						'deleted' => 0,
						'reason'  => 'no_statuses',
					)
				);

				return $return_count
					? 0
					: null;
			}


			$deleted = 0;
			$matched = 0;


			/*
			 * -------------------------------------------------
			 * PROCESS BOOKINGS
			 * -------------------------------------------------
			 */
			foreach ( $bookings as $booking_id ) {

				$booking_id = absint(
					$booking_id
				);

				if ( ! $booking_id ) {
					continue;
				}


				/*
				 * -------------------------------------------------
				 * GET BOOKING STATUS
				 * -------------------------------------------------
				 */
				$post_status = get_post_status(
					$booking_id
				);

				$payment_status = get_post_meta(
					$booking_id,
					'_zozo_payment_status',
					true
				);


				/*
				 * -------------------------------------------------
				 * STATUS CHECK
				 * -------------------------------------------------
				 */
				if (
					! $this->can_delete_booking(
						$post_status,
						$payment_status,
						$options
					)
				) {

					continue;
				}

				++$matched;


				/*
				 * -------------------------------------------------
				 * DELETE BOOKING TICKET PDF
				 * -------------------------------------------------
				 */
				if (
					self::is_cleanup_flag_enabled(
						$options,
						'cleanup_ticket_pdf'
					)
				) {

					if ( class_exists( 'Zeventra_EB_Booking_Ticket_PDF' ) ) {
						Zeventra_EB_Booking_Ticket_PDF::delete_stored_pdf( $booking_id );
					} else {
						$pdf = get_post_meta(
							$booking_id,
							'_zozo_ticket_pdf',
							true
						);

						if (
							$pdf &&
							is_string( $pdf ) &&
							file_exists( $pdf )
						) {
							wp_delete_file( $pdf );
						}
					}
				}


				/*
				 * -------------------------------------------------
				 * DELETE QR FILE
				 * -------------------------------------------------
				 */
				if (
					self::is_cleanup_flag_enabled(
						$options,
						'cleanup_qr'
					)
				) {

					$qr = get_post_meta(
						$booking_id,
						'_zozo_qr_png',
						true
					);

					if ( empty( $qr ) ) {

						$qr = get_post_meta(
							$booking_id,
							'_zozo_qr_image',
							true
						);
					}

					if (
						$qr &&
						is_string( $qr ) &&
						file_exists( $qr )
					) {

						wp_delete_file(
							$qr
						);
					}
				}


				/*
				 * -------------------------------------------------
				 * DELETE ATTENDEE TICKET PDFs
				 * -------------------------------------------------
				 */
				if (
					self::is_cleanup_flag_enabled(
						$options,
						'cleanup_attendee_pdf'
					)
				) {

					$attendees = get_posts(
						array(
							'post_type'      => 'zozo_attendee',
							'post_status'    => 'any',
							'posts_per_page' => -1,
							'fields'         => 'ids',

							'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
								array(
									'key'   => '_zozo_booking_id',
									'value' => $booking_id,
								),
							),
						)
					);


					if ( ! empty( $attendees ) ) {

						foreach (
							$attendees as $attendee_id
						) {

							if ( class_exists( 'Zeventra_EB_Attendee_Ticket_PDF' ) ) {
								Zeventra_EB_Attendee_Ticket_PDF::delete_stored_pdf( $attendee_id );
							} else {
								$attendee_pdf = get_post_meta(
									$attendee_id,
									'_zozo_attendee_ticket_pdf',
									true
								);

								if (
									$attendee_pdf &&
									is_string( $attendee_pdf ) &&
									file_exists( $attendee_pdf )
								) {
									wp_delete_file( $attendee_pdf );
								}
							}

							/*
							 * Delete attendee post as it belongs
							 * to the booking being cleaned.
							 */
							wp_delete_post(
								$attendee_id,
								true
							);
						}
					}
				}


				/*
				 * -------------------------------------------------
				 * DELETE UPLOADED FILES
				 * -------------------------------------------------
				 */
				if (
					self::is_cleanup_flag_enabled(
						$options,
						'cleanup_uploads'
					)
				) {

					$attachments = get_children(
						array(
							'post_parent' => $booking_id,
							'post_type'   => 'attachment',
							'fields'      => 'ids',
						)
					);


					if ( ! empty( $attachments ) ) {

						foreach (
							$attachments as $attachment_id
						) {

							wp_delete_attachment(
								$attachment_id,
								true
							);
						}
					}
				}


				/*
				 * -------------------------------------------------
				 * DELETE BOOKING
				 * -------------------------------------------------
				 *
				 * IMPORTANT:
				 *
				 * Only $booking_id is deleted.
				 *
				 * The event itself is NEVER deleted.
				 */
				$deleted_booking = wp_delete_post(
					$booking_id,
					true
				);

				if ( $deleted_booking ) {

					++$deleted;
				}
			}

			$reason = 'none_matched';
			if ( $deleted > 0 ) {
				$reason = 'deleted';
			} elseif ( $matched > 0 ) {
				$reason = 'failed';
			} elseif ( ! self::has_enabled_cleanup_status( $options ) ) {
				$reason = 'no_statuses';
			} elseif ( 0 === $matched ) {
				$reason = 'none_matched';
			}

			$this->last_run_result = array(
				'deleted'      => (int) $deleted,
				'reason'       => $reason,
				'old_bookings' => $old_count,
				'matched'      => (int) $matched,
			);

			/*
			 * -------------------------------------------------
			 * SAVE CLEANUP LOG
			 * -------------------------------------------------
			 */
			update_option(
				'zozo_booking_cleanup_log',
				array(
					'date'         => current_time( 'mysql' ),
					'deleted'      => $deleted,
					'reason'       => $reason,
					'old_bookings' => $old_count,
					'matched'      => $matched,
				)
			);


			/*
			 * Return deleted count for dashboard.
			 */
			if ( $return_count ) {

				return (int) $deleted;
			}


			return null;
		}


		/**
		 * Get Cleanup Preview.
		 *
		 * Uses the same old cutoff/status logic.
		 *
		 * @return array
		 */
		public function get_cleanup_preview() {

			$options = get_option(
				'zozo_eventcalendar',
				array()
			);

			$result = array(
				'total'     => 0,
				'paid'      => 0,
				'pending'   => 0,
				'failed'    => 0,
				'cancelled' => 0,
				'refunded'  => 0,
			);

			$mode = ! empty(
				$options['cleanup_mode']
			)
				? $options['cleanup_mode']
				: 'days';

			if ( 'hours' === $mode ) {

				$cutoff = strtotime(
					'-' .
					max(
						1,
						absint(
							$options['cleanup_hours']
						)
					) .
					' hours'
				);

			} else {

				$cutoff = strtotime(
					'-' .
					max(
						1,
						absint(
							$options['cleanup_days']
						)
					) .
					' days'
				);
			}


			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',

					'date_query' => array(
						array(
							'before' => gmdate(
								'Y-m-d H:i:s',
								$cutoff
							),
						),
					),
				)
			);


			foreach ( $bookings as $booking_id ) {

				$post_status = get_post_status(
					$booking_id
				);

				$payment_status = get_post_meta(
					$booking_id,
					'_zozo_payment_status',
					true
				);

				if (
					! $this->can_delete_booking(
						$post_status,
						$payment_status,
						$options
					)
				) {
					continue;
				}

				++$result['total'];

				if (
					isset(
						$result[ $payment_status ]
					)
				) {

					++$result[ $payment_status ];
				}
			}

			return $result;
		}


		/**
		 * Remaining time before cleanup.
		 *
		 * Original behavior retained.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return string
		 */
		public function get_remaining_time(
			$booking_id
		) {

			$options = get_option(
				'zozo_eventcalendar',
				array()
			);

			$post = get_post(
				$booking_id
			);

			if ( ! $post ) {
				return '';
			}

			$created = strtotime(
				$post->post_date
			);

			$mode = ! empty(
				$options['cleanup_mode']
			)
				? $options['cleanup_mode']
				: 'days';

			if ( 'hours' === $mode ) {

				$limit = max(
					1,
					absint(
						$options['cleanup_hours']
					)
				) * HOUR_IN_SECONDS;

				$remaining =
					$created +
					$limit -
					time();

				if ( $remaining <= 0 ) {

					return __(
						'Deleting Soon',
						'zeventra'
					);
				}

				return ceil(
					$remaining / HOUR_IN_SECONDS
				) . ' ' .
					esc_html__(
						'Hours Left',
						'zeventra'
					);
			}


			$limit = max(
				1,
				absint(
					$options['cleanup_days']
				)
			) * DAY_IN_SECONDS;

			$remaining =
				$created +
				$limit -
				time();

			if ( $remaining <= 0 ) {

				return __(
					'Deleting Today',
					'zeventra'
				);
			}

			return absint(
				ceil(
					$remaining / DAY_IN_SECONDS
				)
			) . ' ' .
				esc_html__(
					'Days Left',
					'zeventra'
				);
		}


		/**
		 * Cleanup log.
		 *
		 * @return array
		 */
		public function get_cleanup_log() {

			return get_option(
				'zozo_booking_cleanup_log',
				array()
			);
		}


		/**
		 * Get manual cleanup URL.
		 *
		 * @return string
		 */
		public function get_manual_cleanup_url() {

			return wp_nonce_url(
				admin_url(
					'admin-post.php?action=zozo_run_booking_cleanup'
				),
				'zozo_booking_cleanup'
			);
		}
	}
}


/*
 * Initialize cleanup manager.
 */
new Zeventra_EB_Booking_Cleanup();
