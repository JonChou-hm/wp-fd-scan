<?php
/**
 * Public REST API of the booking page (namespace ksbd/v1). No login.
 * - Reading (days, slots, a booking by its token): public.
 * - Writing (book, cancel, move): a nonce (« ksbd_book », header X-KSBD-Nonce) checked in the
 *   permission callback. A page kept in a cache may hold an expired nonce: the page asks a
 *   fresh one (GET /nonce) and tries again.
 * - « Manage my appointment » also needs the secret token of the booking (32 random characters,
 *   sent by e-mail): it replaces a login for the client, who has no account.
 */

namespace KafeStudio\BookingDeposit\Front;

use KafeStudio\BookingDeposit\Booking\Availability;
use KafeStudio\BookingDeposit\Booking\BookingService;
use KafeStudio\BookingDeposit\Data\Bookings;
use KafeStudio\BookingDeposit\Data\Services;
use KafeStudio\BookingDeposit\Data\Staff;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Domain\Ids;
use KafeStudio\BookingDeposit\Email\Mailer;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public const NS = 'ksbd/v1';

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'init', [ $this, 'icsDownload' ] );
	}

	public function routes(): void {
		// Public reading: free times of the booking page, and a booking by its secret token.
		$read  = '__return_true';
		$write = [ self::class, 'canWrite' ];
		register_rest_route( self::NS, '/nonce', [ 'methods' => 'GET', 'callback' => [ $this, 'nonce' ], 'permission_callback' => $read ] );
		register_rest_route( self::NS, '/days', [ 'methods' => 'GET', 'callback' => [ $this, 'days' ], 'permission_callback' => $read ] );
		register_rest_route( self::NS, '/slots', [ 'methods' => 'GET', 'callback' => [ $this, 'slots' ], 'permission_callback' => $read ] );
		register_rest_route( self::NS, '/bookings', [ 'methods' => 'POST', 'callback' => [ $this, 'create' ], 'permission_callback' => $write ] );
		register_rest_route( self::NS, '/bookings/(?P<token>[A-Za-z0-9_-]{32})', [ 'methods' => 'GET', 'callback' => [ $this, 'show' ], 'permission_callback' => $read ] );
		register_rest_route( self::NS, '/bookings/(?P<token>[A-Za-z0-9_-]{32})/cancel', [ 'methods' => 'POST', 'callback' => [ $this, 'cancel' ], 'permission_callback' => $write ] );
		register_rest_route( self::NS, '/bookings/(?P<token>[A-Za-z0-9_-]{32})/move', [ 'methods' => 'POST', 'callback' => [ $this, 'move' ], 'permission_callback' => $write ] );
	}

	/** Permission of the writing routes: the nonce of the booking page. @return true|\WP_Error */
	public static function canWrite( \WP_REST_Request $r ) {
		$nonce = sanitize_text_field( (string) $r->get_header( 'x_ksbd_nonce' ) );
		if ( '' !== $nonce && wp_verify_nonce( $nonce, 'ksbd_book' ) ) {
			return true;
		}
		return new \WP_Error( 'ksbd_nonce', __( 'The page has expired. Please try again.', 'kafestudio-appointment-booking' ), [ 'status' => 403 ] );
	}

	/** Fresh nonce, for a booking page served from a cache. */
	public function nonce(): array {
		return [ 'nonce' => wp_create_nonce( 'ksbd_book' ) ];
	}

	// ------------------------------------------------------------------ availability

	public function days( \WP_REST_Request $r ) {
		$service = Services::find( (int) $r['service'] );
		$moving  = Ids::isToken( (string) $r['token'] ) && Bookings::byToken( (string) $r['token'] );
		if ( ! $service || ( ! $service->active && ! $moving ) ) {
			return $this->error( __( 'This service cannot be booked online.', 'kafestudio-appointment-booking' ) );
		}
		$from = $this->day( (string) $r['from'] ) ?? Time::today();
		$to   = $this->day( (string) $r['to'] ) ?? $from;
		return [
			'days'    => Availability::days( $service, (int) $r['staff'], $from, $to ),
			'lastDay' => Availability::lastDay(),
		];
	}

	public function slots( \WP_REST_Request $r ) {
		$exclude = 0;
		$booking = null;
		if ( Ids::isToken( (string) $r['token'] ) ) {
			$booking = Bookings::byToken( (string) $r['token'] );
			$exclude = $booking ? (int) $booking->id : 0;
		}
		$service = Services::find( (int) $r['service'] );
		if ( ! $service || ( ! $service->active && ! $booking ) ) {
			return $this->error( __( 'This service cannot be booked online.', 'kafestudio-appointment-booking' ) );
		}
		$day = $this->day( (string) $r['date'] );
		if ( ! $day ) {
			return $this->error( __( 'Invalid date.', 'kafestudio-appointment-booking' ) );
		}
		$staffNames = [];
		foreach ( Staff::active() as $s ) {
			$staffNames[ (int) $s->id ] = (string) $s->name;
		}
		$slots = array_map(
			static fn( $s ) => [
				'start'     => $s['start'],
				'label'     => Time::hour( $s['start'] ),
				'staff'     => $s['staff'],
				'staffName' => $staffNames[ $s['staff'] ] ?? '',
			],
			Availability::slots( $service, (int) $r['staff'], $day, $exclude )
		);
		return [
			'day'      => $day,
			'dayLabel' => Time::dayLabel( $day ),
			'slots'    => $slots,
		];
	}

	// ------------------------------------------------------------------ booking

	public function create( \WP_REST_Request $r ) {
		$p = (array) $r->get_json_params();
		if ( ! empty( $p['website'] ) ) { // Honeypot: robots fill every field.
			return $this->error( __( 'Your booking could not be saved. Please try again.', 'kafestudio-appointment-booking' ) );
		}
		if ( ! $this->rateLimit() ) {
			return $this->error( __( 'Too many bookings from your connection in a short time. Please call us instead.', 'kafestudio-appointment-booking' ), 429 );
		}
		$in = [
			'service' => absint( $p['service'] ?? 0 ),
			'staff'   => absint( $p['staff'] ?? 0 ),
			'start'   => absint( $p['start'] ?? 0 ),
			'name'    => sanitize_text_field( (string) ( $p['name'] ?? '' ) ),
			'email'   => sanitize_email( (string) ( $p['email'] ?? '' ) ),
			'phone'   => sanitize_text_field( (string) ( $p['phone'] ?? '' ) ),
			'note'    => sanitize_textarea_field( (string) ( $p['note'] ?? '' ) ),
			'terms'   => ! empty( $p['terms'] ),
		];
		// Extensions read their own fields of the form (ksbd_rest_booking_input: input, JSON body).
		$result = BookingService::create( (array) apply_filters( 'ksbd_rest_booking_input', $in, $p ) );
		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message(), 'ksbd_slot' === $result->get_error_code() ? 409 : 400, $result->get_error_code() );
		}
		return [
			'redirect' => $result['redirect'],
			'booking'  => self::present( $result['booking'] ),
		];
	}

	public function show( \WP_REST_Request $r ) {
		$b = Bookings::byToken( (string) $r['token'] );
		if ( ! $b ) {
			return $this->notFound();
		}
		// Extensions may refresh the booking first (ksbd_booking_viewed: booking, request).
		do_action( 'ksbd_booking_viewed', $b, $r );
		return [ 'booking' => self::present( Bookings::find( (int) $b->id ) ) ];
	}

	public function cancel( \WP_REST_Request $r ) {
		$b = Bookings::byToken( (string) $r['token'] );
		if ( ! $b ) {
			return $this->notFound();
		}
		if ( ! BookingService::canCancel( $b ) ) {
			return $this->error( __( 'This appointment can no longer be cancelled online. Please contact us.', 'kafestudio-appointment-booking' ) );
		}
		BookingService::cancel( $b, 'customer' );
		return [ 'booking' => self::present( Bookings::find( (int) $b->id ) ) ];
	}

	public function move( \WP_REST_Request $r ) {
		$b = Bookings::byToken( (string) $r['token'] );
		if ( ! $b ) {
			return $this->notFound();
		}
		if ( ! BookingService::policyOf( $b )->canReschedule( (string) $b->status, Time::fromDb( $b->start_utc ), time() ) ) {
			return $this->error( __( 'This appointment can no longer be moved online. Please contact us.', 'kafestudio-appointment-booking' ) );
		}
		$p   = (array) $r->get_json_params();
		$res = BookingService::reschedule( $b, (int) ( $p['start'] ?? 0 ), 'customer' );
		if ( is_wp_error( $res ) ) {
			return $this->error( $res->get_error_message(), 409, $res->get_error_code() );
		}
		return [ 'booking' => self::present( Bookings::find( (int) $b->id ) ) ];
	}

	/** .ics file of an appointment: ?ksbd_ics=<token>. */
	public function icsDownload(): void {
		$token = isset( $_GET['ksbd_ics'] ) ? sanitize_text_field( wp_unslash( $_GET['ksbd_ics'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! Ids::isToken( $token ) ) {
			return;
		}
		$b = Bookings::byToken( $token );
		if ( ! $b || 'confirmed' !== $b->status ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . Mailer::icsName( strtolower( (string) $b->reference ) ) . '"' );
		// A text/calendar file, not HTML: HTML escaping would corrupt it. Every value is escaped for the
		// iCalendar format (RFC 5545) by Domain\Ics, and the file is sent as an attachment with nosniff.
		echo Mailer::ics( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	// ------------------------------------------------------------------ helpers

	/** Names of the statuses shown to the client and in the agenda. */
	public static function statusLabels( ?object $b = null ): array {
		$labels = [
			'confirmed' => __( 'Confirmed', 'kafestudio-appointment-booking' ),
			'completed' => __( 'Done', 'kafestudio-appointment-booking' ),
			'no_show'   => __( 'Missed', 'kafestudio-appointment-booking' ),
			'cancelled' => __( 'Cancelled', 'kafestudio-appointment-booking' ),
		];
		return (array) apply_filters( 'ksbd_status_labels', $labels, $b );
	}

	/**
	 * What the client sees of a booking. Extensions complete it (ksbd_booking_public: data, booking):
	 * « rows » are extra lines of the details ([label, value]), « notes » extra paragraphs,
	 * « refresh » asks the page to read the booking again in a few seconds.
	 */
	public static function present( object $b ): array {
		$start  = Time::fromDb( $b->start_utc );
		$policy = BookingService::policyOf( $b );
		$labels = self::statusLabels( $b );
		$data   = [
			'reference'   => (string) $b->reference,
			'token'       => (string) $b->token,
			'service'     => (string) $b->service_name,
			'serviceId'   => (int) $b->service_id,
			'staffId'     => (int) $b->staff_id,
			'staff'       => Staff::multiple() ? Staff::name( (int) $b->staff_id ) : '',
			'start'       => $start,
			'label'       => Time::label( $start ),
			'duration'    => Time::duration( (int) ( ( Time::fromDb( $b->end_utc ) - $start ) / 60 ) ),
			'status'      => (string) $b->status,
			'statusLabel' => $labels[ $b->status ] ?? (string) $b->status,
			'name'        => (string) $b->customer_name,
			'price'       => (int) $b->price > 0 ? Time::money( (int) $b->price ) : '',
			'rows'        => [],
			'notes'       => [],
			'canCancel'   => BookingService::canCancel( $b ),
			'canMove'     => $policy->canReschedule( (string) $b->status, $start, time() ),
			'warning'     => '',
			'refresh'     => false,
			'address'     => (string) Settings::get( 'address' ),
			'ics'         => 'confirmed' === $b->status ? add_query_arg( 'ksbd_ics', $b->token, home_url( '/' ) ) : '',
			'email'       => (string) $b->email,
		];
		return (array) apply_filters( 'ksbd_booking_public', $data, $b );
	}

	private function day( string $d ): ?string {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && checkdate( (int) substr( $d, 5, 2 ), (int) substr( $d, 8, 2 ), (int) substr( $d, 0, 4 ) ) ? $d : null;
	}

	/** At most 8 booking attempts per hour from the same address. */
	private function rateLimit(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'ksbd_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= (int) apply_filters( 'ksbd_rate_limit', 8 ) ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	private function error( string $message, int $status = 400, string $code = 'ksbd_error' ): \WP_Error {
		return new \WP_Error( $code, $message, [ 'status' => $status ] );
	}

	private function notFound(): \WP_Error {
		return $this->error( __( 'This appointment cannot be found. Check the link in your e-mail.', 'kafestudio-appointment-booking' ), 404 );
	}
}
