<?php
/**
 * Booking Core
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Core' ) ) {

	class Zeventra_EB_Booking_Core {

		/**
		 * Mark a booking as checked in.
		 *
		 * Serialized with MySQL GET_LOCK so concurrent requests yield at most
		 * one first successful check-in. Subsequent calls remain idempotent
		 * (return false when already checked in).
		 *
		 * @param int $booking_id Booking post ID.
		 * @return bool
		 */
		public static function mark_checked_in( $booking_id ) {
			global $wpdb;

			$booking_id = absint( $booking_id );
			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return false;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				return false;
			}

			// Fast path — already checked in (no lock).
			if ( 'checked_in' === get_post_status( $booking_id ) ) {
				return false;
			}

			if ( get_post_meta( $booking_id, '_zozo_checked_in_at', true ) ) {
				return false;
			}

			$lock_name = 'zozo_eb_checkin_b_' . $booking_id;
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
				! Zeventra_EB_Booking_Payment::is_booking_ticket_valid( $booking_id )
			) {
				$release_lock();
				return false;
			}

			if ( 'checked_in' === get_post_status( $booking_id ) ) {
				$release_lock();
				return false;
			}

			if ( get_post_meta( $booking_id, '_zozo_checked_in_at', true ) ) {
				$release_lock();
				return false;
			}

			$checked_at = current_time( 'mysql' );

			wp_update_post(
				array(
					'ID'          => $booking_id,
					'post_status' => 'checked_in',
				)
			);

			update_post_meta(
				$booking_id,
				'_zozo_checked_in_at',
				$checked_at
			);

			update_post_meta(
				$booking_id,
				'_zozo_checked_in_by',
				get_current_user_id()
			);

			$release_lock();

			do_action(
				'zozo_booking_checkedin',
				$booking_id
			);

			return true;
		}
	}
}
