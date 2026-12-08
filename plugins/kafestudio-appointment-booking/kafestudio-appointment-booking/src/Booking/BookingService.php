<?php
/**
 * Life of a booking: creation, confirmation, cancellation, moving, end.
 *
 * Extension points, open to other plugins:
 * - filter  ksbd_booking_row      (row, service, input, source): the row before it is saved,
 *                                  or a WP_Error to refuse the booking;
 * - filter  ksbd_terms_required   (bool, row): the client must tick the booking conditions;
 * - filter  ksbd_checkout_url     ('', booking): for a booking saved with another status than
 *                                  « confirmed », where to send the client next (or a WP_Error);
 * - filter  ksbd_cancel_fields    (fields, booking, by, context): what is saved with a cancellation;
 * - filter  ksbd_mark_fields      (fields, booking, status): what is saved with completed / no-show;
 * - filter  ksbd_active_statuses  (['confirmed']): statuses that can be cancelled;
 * - actions ksbd_booking_created, ksbd_booking_confirmed, ksbd_booking_cancelled,
 *           ksbd_booking_rescheduled, ksbd_booking_status_changed.
 */

namespace KafeStudio\BookingDeposit\Booking;

use KafeStudio\BookingDeposit\Data\Bookings;
use KafeStudio\BookingDeposit\Data\Services;
use KafeStudio\BookingDeposit\Data\Staff;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Domain\Ids;
use KafeStudio\BookingDeposit\Domain\Policy;
use KafeStudio\BookingDeposit\Email\Mailer;
use KafeStudio\BookingDeposit\Language;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

final class BookingService {

	/**
	 * Creates a booking from the booking form (or the admin, with $source = 'admin').
	 *
	 * @param array $in service, staff, start (timestamp), name, email, phone, note, terms, notify
	 * @return array{booking:object,redirect:string}|\WP_Error
	 */
	public static function create( array $in, string $source = 'online', bool $force = false ) {
		$service = Services::find( (int) ( $in['service'] ?? 0 ) );
		if ( ! $service || ( 'online' === $source && ! $service->active ) ) {
			return new \WP_Error( 'ksbd_service', __( 'This service cannot be booked online.', 'kafestudio-appointment-booking' ) );
		}
		$name  = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$phone = sanitize_text_field( (string) ( $in['phone'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'ksbd_name', __( 'Please enter your name.', 'kafestudio-appointment-booking' ) );
		}
		if ( 'online' === $source || '' !== $email ) {
			if ( ! is_email( $email ) ) {
				return new \WP_Error( 'ksbd_email', __( 'Please enter a valid e-mail address: your confirmation will be sent there.', 'kafestudio-appointment-booking' ) );
			}
		}
		if ( 'online' === $source && Settings::get( 'require_phone' ) && strlen( preg_replace( '/\D+/', '', $phone ) ) < 8 ) {
			return new \WP_Error( 'ksbd_phone', __( 'Please enter your phone number, in case we need to reach you.', 'kafestudio-appointment-booking' ) );
		}

		$start   = (int) ( $in['start'] ?? 0 );
		$staffId = (int) ( $in['staff'] ?? 0 );
		if ( $force ) {
			$staffId = $staffId ?: Staff::defaultId();
		} else {
			$staffId = Availability::check( $service, $staffId, $start );
			if ( ! $staffId ) {
				return new \WP_Error( 'ksbd_slot', __( 'Sorry, this time has just been taken. Please choose another one.', 'kafestudio-appointment-booking' ) );
			}
		}

		$now = time();
		$row = [
			'reference'     => Ids::reference(),
			'token'         => Ids::token(),
			'staff_id'      => $staffId,
			'service_id'    => (int) $service->id,
			'service_name'  => (string) $service->name,
			'start_utc'     => Time::toDb( $start ),
			'end_utc'       => Time::toDb( $start + (int) $service->duration * 60 ),
			'block_end_utc' => Time::toDb( $start + ( (int) $service->duration + (int) $service->buffer ) * 60 ),
			'status'        => 'confirmed',
			'customer_name' => $name,
			'email'         => (string) $email,
			'phone'         => $phone,
			'customer_note' => sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ),
			'price'         => (int) $service->price,
			'policy'        => wp_json_encode( Settings::policy()->toArray() + [ 'terms' => (string) Settings::get( 'terms' ) ] ),
			'source'        => 'online' === $source ? 'online' : 'admin',
			'created_at'    => Time::toDb( $now ),
			'confirmed_at'  => Time::toDb( $now ),
		];
		$row = apply_filters( 'ksbd_booking_row', $row, $service, $in, $source );
		if ( $row instanceof \WP_Error ) {
			return $row;
		}
		$needTerms = '' !== trim( (string) Settings::get( 'terms' ) ) || (bool) apply_filters( 'ksbd_terms_required', false, $row );
		if ( 'online' === $source && $needTerms && empty( $in['terms'] ) ) {
			return new \WP_Error( 'ksbd_terms', __( 'Please accept the booking conditions.', 'kafestudio-appointment-booking' ) );
		}

		$id = Bookings::insertIfFree( (array) $row, $force );
		if ( ! $id ) {
			return new \WP_Error( 'ksbd_slot', __( 'Sorry, this time has just been taken. Please choose another one.', 'kafestudio-appointment-booking' ) );
		}
		$booking = Bookings::find( $id );
		do_action( 'ksbd_booking_created', $booking );

		if ( 'confirmed' === $booking->status ) {
			self::confirmed( $booking, ! empty( $in['notify'] ) || 'online' === $source );
			return [ 'booking' => Bookings::find( $id ), 'redirect' => '' ];
		}

		// Saved with another status by an extension (an online payment to complete, for instance).
		$redirect = apply_filters( 'ksbd_checkout_url', '', $booking );
		if ( $redirect instanceof \WP_Error ) {
			return $redirect;
		}
		return [ 'booking' => Bookings::find( $id ), 'redirect' => (string) $redirect ];
	}

	/** A booking has just been confirmed: e-mails, then the ksbd_booking_confirmed action. */
	public static function confirmed( object $booking, bool $notifyCustomer = true ): void {
		// What is sent (e-mails, calendar event, waiting list…) is in the plugin language, not the admin's.
		Language::outbound(
			static function () use ( $booking, $notifyCustomer ) {
				if ( $notifyCustomer && $booking->email ) {
					Mailer::confirmation( $booking );
				}
				Mailer::adminNew( $booking );
				do_action( 'ksbd_booking_confirmed', $booking );
			}
		);
	}

	/** Statuses of a booking still to come, that can be cancelled. */
	public static function activeStatuses(): array {
		return (array) apply_filters( 'ksbd_active_statuses', [ 'confirmed' ] );
	}

	/**
	 * Cancels a booking.
	 *
	 * @param string $by      customer or business (extensions may use other values).
	 * @param bool   $notify  Send the cancellation e-mails.
	 * @param array  $context Free data for the extensions (ksbd_cancel_fields, ksbd_booking_cancelled).
	 */
	public static function cancel( object $booking, string $by, bool $notify = true, array $context = [] ): bool {
		$fields = [
			'cancelled_at' => Time::toDb( time() ),
			'cancelled_by' => $by,
		];
		$fields = (array) apply_filters( 'ksbd_cancel_fields', $fields, $booking, $by, $context );
		if ( ! Bookings::transition( (int) $booking->id, self::activeStatuses(), 'cancelled', $fields ) ) {
			return false;
		}
		$booking = Bookings::find( (int) $booking->id );
		Language::outbound(
			static function () use ( $booking, $by, $notify, $context ) {
				do_action( 'ksbd_booking_cancelled', $booking, $by, $context );
				$booking = Bookings::find( (int) $booking->id );
				if ( $notify ) {
					if ( $booking->email ) {
						Mailer::cancelled( $booking, $by );
					}
					Mailer::adminCancelled( $booking, $by );
				}
			}
		);
		return true;
	}

	/** @return true|\WP_Error */
	public static function reschedule( object $booking, int $start, string $by, bool $force = false, int $staffId = 0 ) {
		$service  = Services::find( (int) $booking->service_id );
		$duration = $service ? (int) $service->duration : (int) ( ( Time::fromDb( $booking->end_utc ) - Time::fromDb( $booking->start_utc ) ) / 60 );
		$buffer   = $service ? (int) $service->buffer : (int) ( ( Time::fromDb( $booking->block_end_utc ) - Time::fromDb( $booking->end_utc ) ) / 60 );
		$staffId  = $staffId ?: (int) $booking->staff_id;
		if ( ! $force ) {
			if ( ! $service ) {
				return new \WP_Error( 'ksbd_service', __( 'This service no longer exists: please contact us to move your appointment.', 'kafestudio-appointment-booking' ) );
			}
			$staffId = Availability::check( $service, 'customer' === $by ? (int) $booking->staff_id : $staffId, $start, (int) $booking->id );
			if ( ! $staffId ) {
				return new \WP_Error( 'ksbd_slot', __( 'Sorry, this time has just been taken. Please choose another one.', 'kafestudio-appointment-booking' ) );
			}
		}
		$old = Time::fromDb( $booking->start_utc );
		if ( ! Bookings::moveIfFree( $booking, $start, $start + $duration * 60, $start + ( $duration + $buffer ) * 60, $staffId, $force ) ) {
			return new \WP_Error( 'ksbd_slot', __( 'Sorry, this time has just been taken. Please choose another one.', 'kafestudio-appointment-booking' ) );
		}
		$booking = Bookings::find( (int) $booking->id );
		Language::outbound(
			static function () use ( $booking, $old, $by ) {
				do_action( 'ksbd_booking_rescheduled', $booking, $old );
				if ( $booking->email ) {
					Mailer::rescheduled( $booking, $old );
				}
				Mailer::adminRescheduled( $booking, $old, $by );
			}
		);
		return true;
	}

	/** Completed, no-show, or back to confirmed (admin). */
	public static function mark( object $booking, string $status ): bool {
		if ( ! in_array( $status, [ 'completed', 'no_show', 'confirmed' ], true ) ) {
			return false;
		}
		$fields = (array) apply_filters( 'ksbd_mark_fields', [], $booking, $status );
		$ok     = Bookings::transition( (int) $booking->id, [ 'confirmed', 'completed', 'no_show' ], $status, $fields );
		if ( $ok ) {
			Language::outbound( static fn() => do_action( 'ksbd_booking_status_changed', Bookings::find( (int) $booking->id ), $status ) );
		}
		return $ok;
	}

	/** Conditions in force when the booking was made. */
	public static function policyOf( object $booking ): Policy {
		$a = json_decode( (string) $booking->policy, true );
		return Policy::fromArray( is_array( $a ) ? $a : [], Settings::policy() );
	}

	/** Can the client cancel online now? Extensions may allow more (ksbd_can_cancel). */
	public static function canCancel( object $booking ): bool {
		$start = Time::fromDb( $booking->start_utc );
		$can   = self::policyOf( $booking )->canCancel( (string) $booking->status, $start, time() );
		return (bool) apply_filters( 'ksbd_can_cancel', $can, $booking );
	}

	public static function manageUrl( object $booking ): string {
		return Settings::bookingUrl( [ 'ksbd' => $booking->token ] );
	}
}
