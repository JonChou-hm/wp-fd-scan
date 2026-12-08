<?php
/**
 * E-mails to the client (confirmation with .ics, cancellation, change, reminder) and to
 * the practitioner (new booking, cancellation, change). Plain, readable HTML.
 *
 * Filters: ksbd_email_subject, ksbd_email_body (string, type, booking).
 */

namespace KafeStudio\BookingDeposit\Email;

use KafeStudio\BookingDeposit\Booking\BookingService;
use KafeStudio\BookingDeposit\Data\Staff;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Domain\Ics;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

final class Mailer {

	// ------------------------------------------------------------------ client

	public static function confirmation( object $b ): void {
		$lines = [
			sprintf(
				/* translators: %s: client first name or name */
				__( 'Hello %s,', 'kafestudio-appointment-booking' ),
				$b->customer_name
			),
			__( 'Your appointment is confirmed. We look forward to seeing you.', 'kafestudio-appointment-booking' ),
		];
		self::toCustomer(
			'confirmation',
			$b,
			/* translators: 1: business name, 2: date and time */
			sprintf( __( '%1$s: your appointment on %2$s is confirmed', 'kafestudio-appointment-booking' ), self::business(), Time::label( Time::fromDb( $b->start_utc ) ) ),
			$lines,
			true
		);
	}

	public static function rescheduled( object $b, int $oldStart ): void {
		$lines = [
			/* translators: %s: client name */
			sprintf( __( 'Hello %s,', 'kafestudio-appointment-booking' ), $b->customer_name ),
			/* translators: %s: former date and time */
			sprintf( __( 'Your appointment of %s has been moved. Here is the new time:', 'kafestudio-appointment-booking' ), Time::label( $oldStart ) ),
		];
		self::toCustomer(
			'rescheduled',
			$b,
			/* translators: 1: business name, 2: new date and time */
			sprintf( __( '%1$s: your appointment is moved to %2$s', 'kafestudio-appointment-booking' ), self::business(), Time::label( Time::fromDb( $b->start_utc ) ) ),
			$lines,
			true
		);
	}

	public static function reminder( object $b ): void {
		$lines = [
			/* translators: %s: client name */
			sprintf( __( 'Hello %s,', 'kafestudio-appointment-booking' ), $b->customer_name ),
			__( 'A quick reminder of your appointment:', 'kafestudio-appointment-booking' ),
		];
		self::toCustomer(
			'reminder',
			$b,
			/* translators: 1: business name, 2: date and time */
			sprintf( __( 'Reminder: your appointment with %1$s on %2$s', 'kafestudio-appointment-booking' ), self::business(), Time::label( Time::fromDb( $b->start_utc ) ) ),
			$lines,
			false
		);
	}

	public static function cancelled( object $b, string $by ): void {
		$lines = [
			/* translators: %s: client name */
			sprintf( __( 'Hello %s,', 'kafestudio-appointment-booking' ), $b->customer_name ),
			'business' === $by
				? __( 'We are sorry: we have had to cancel your appointment. Do not hesitate to book another time.', 'kafestudio-appointment-booking' )
				: __( 'Your appointment has been cancelled, as you asked.', 'kafestudio-appointment-booking' ),
		];
		$lines = self::lines( 'cancelled', $b, $lines );
		$html  = self::layout(
			$lines,
			self::details( $b, false ),
			[ [ Settings::bookingUrl(), __( 'Book another appointment', 'kafestudio-appointment-booking' ) ] ]
		);
		$start = Time::fromDb( $b->start_utc );
		$ics   = Ics::event( self::uid( $b ), self::business(), (string) $b->service_name, $start, Time::fromDb( $b->end_utc ), (string) Settings::get( 'address' ), '', true, 2 );
		self::send(
			'cancelled',
			$b,
			(string) $b->email,
			/* translators: 1: business name, 2: date and time */
			sprintf( __( '%1$s: your appointment on %2$s is cancelled', 'kafestudio-appointment-booking' ), self::business(), Time::label( $start ) ),
			$html,
			[ self::icsName() => $ics ]
		);
	}

	private static function toCustomer( string $type, object $b, string $subject, array $lines, bool $ics ): void {
		if ( ! $b->email ) {
			return;
		}
		$buttons = [ [ BookingService::manageUrl( $b ), __( 'Cancel or move my appointment', 'kafestudio-appointment-booking' ) ] ];
		$policy  = BookingService::policyOf( $b );
		$after   = [];
		if ( ! $policy->inTime( Time::fromDb( $b->start_utc ), time() ) ) {
			$after[] = __( 'To change this appointment now, please contact us directly.', 'kafestudio-appointment-booking' );
		} elseif ( $policy->cancelHours > 0 ) {
			$after[] = sprintf(
				/* translators: %d: number of hours */
				_n( 'You can cancel or move your appointment online up to %d hour before it.', 'You can cancel or move your appointment online up to %d hours before it.', $policy->cancelHours, 'kafestudio-appointment-booking' ),
				$policy->cancelHours
			);
		}
		$attachments = [];
		if ( $ics ) {
			$attachments[ self::icsName() ] = self::ics( $b );
			$after[]                        = __( 'The attached file adds the appointment to your calendar.', 'kafestudio-appointment-booking' );
		}
		$lines = self::lines( $type, $b, $lines );
		self::send( $type, $b, (string) $b->email, $subject, self::layout( $lines, self::details( $b, true ), $buttons, $after ), $attachments );
	}

	// ------------------------------------------------------------------ practitioner

	public static function adminNew( object $b ): void {
		$lines = [ __( 'A new appointment has been booked.', 'kafestudio-appointment-booking' ) ];
		self::toBusiness(
			'admin_new',
			$b,
			/* translators: 1: client name, 2: date and time */
			sprintf( __( 'New appointment: %1$s, %2$s', 'kafestudio-appointment-booking' ), $b->customer_name, Time::label( Time::fromDb( $b->start_utc ) ) ),
			$lines
		);
	}

	public static function adminCancelled( object $b, string $by ): void {
		$lines = [
			'customer' === $by
				? __( 'The client has cancelled this appointment online. The time is free again.', 'kafestudio-appointment-booking' )
				: __( 'This appointment has been cancelled. The time is free again.', 'kafestudio-appointment-booking' ),
		];
		self::toBusiness(
			'admin_cancelled',
			$b,
			/* translators: 1: client name, 2: date and time */
			sprintf( __( 'Cancelled: %1$s, %2$s', 'kafestudio-appointment-booking' ), $b->customer_name, Time::label( Time::fromDb( $b->start_utc ) ) ),
			$lines
		);
	}

	public static function adminRescheduled( object $b, int $old, string $by ): void {
		if ( 'customer' !== $by ) {
			return;
		}
		$lines = [
			/* translators: %s: former date and time */
			sprintf( __( 'The client has moved this appointment online. It was on %s.', 'kafestudio-appointment-booking' ), Time::label( $old ) ),
		];
		self::toBusiness(
			'admin_rescheduled',
			$b,
			/* translators: 1: client name, 2: new date and time */
			sprintf( __( 'Moved: %1$s, now %2$s', 'kafestudio-appointment-booking' ), $b->customer_name, Time::label( Time::fromDb( $b->start_utc ) ) ),
			$lines
		);
	}

	private static function toBusiness( string $type, object $b, string $subject, array $lines ): void {
		$to    = [ (string) Settings::get( 'notify_email' ) ];
		$staff = Staff::multiple() ? Staff::find( (int) $b->staff_id ) : null;
		if ( $staff && is_email( $staff->email ) ) {
			$to[] = (string) $staff->email;
		}
		$to = array_unique( array_filter( $to, 'is_email' ) );
		if ( ! $to ) {
			return;
		}
		$lines  = self::lines( $type, $b, $lines );
		$button = [ [ admin_url( 'admin.php?page=ksbd&day=' . Time::day( Time::fromDb( $b->start_utc ) ) ), __( 'Open the agenda', 'kafestudio-appointment-booking' ) ] ];
		self::send( $type, $b, implode( ',', $to ), $subject, self::layout( $lines, self::details( $b, true, true ), $button ), [], (string) $b->email );
	}

	// ------------------------------------------------------------------ pieces

	/** Paragraphs of an e-mail; extensions add theirs (ksbd_email_lines: lines, type, booking). */
	private static function lines( string $type, object $b, array $lines ): array {
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'ksbd_email_lines', $lines, $type, $b ) ) ) );
	}

	/** @return array<int,array{0:string,1:string}> */
	public static function details( object $b, bool $withMoney, bool $forBusiness = false ): array {
		$start = Time::fromDb( $b->start_utc );
		$rows  = [
			[ __( 'Service', 'kafestudio-appointment-booking' ), (string) $b->service_name ],
			[ __( 'Date', 'kafestudio-appointment-booking' ), Time::label( $start ) ],
			[ __( 'Duration', 'kafestudio-appointment-booking' ), Time::duration( (int) ( ( Time::fromDb( $b->end_utc ) - $start ) / 60 ) ) ],
		];
		if ( Staff::multiple() ) {
			$rows[] = [ __( 'With', 'kafestudio-appointment-booking' ), Staff::name( (int) $b->staff_id ) ];
		}
		$address = trim( (string) Settings::get( 'address' ) );
		if ( '' !== $address ) {
			$rows[] = [ __( 'Address', 'kafestudio-appointment-booking' ), $address ];
		}
		if ( $withMoney && (int) $b->price > 0 ) {
			$money = [ [ __( 'Price', 'kafestudio-appointment-booking' ), Time::money( (int) $b->price ) ] ];
			// Extensions add their lines after the price (what was paid, what remains…).
			$rows = array_merge( $rows, (array) apply_filters( 'ksbd_email_money_rows', $money, $b ) );
		}
		$rows[] = [ __( 'Reference', 'kafestudio-appointment-booking' ), (string) $b->reference ];
		if ( $forBusiness ) {
			$rows[] = [ __( 'Client', 'kafestudio-appointment-booking' ), (string) $b->customer_name ];
			if ( $b->email ) {
				$rows[] = [ __( 'E-mail', 'kafestudio-appointment-booking' ), (string) $b->email ];
			}
			if ( $b->phone ) {
				$rows[] = [ __( 'Phone', 'kafestudio-appointment-booking' ), (string) $b->phone ];
			}
			if ( $b->customer_note ) {
				$rows[] = [ __( 'Message', 'kafestudio-appointment-booking' ), (string) $b->customer_note ];
			}
		}
		return $rows;
	}

	/** Name of the calendar file, in the plugin language (« appointment.ics », fr: « rendez-vous.ics »). */
	public static function icsName( string $suffix = '' ): string {
		/* translators: file name of the calendar attachment, without extension: lowercase, no spaces */
		return sanitize_file_name( __( 'appointment', 'kafestudio-appointment-booking' ) . ( '' !== $suffix ? '-' . $suffix : '' ) ) . '.ics';
	}

	public static function ics( object $b ): string {
		$desc = sprintf(
			/* translators: %s: link to manage the appointment */
			__( 'To cancel or move: %s', 'kafestudio-appointment-booking' ),
			BookingService::manageUrl( $b )
		);
		return Ics::event(
			self::uid( $b ),
			self::business(),
			/* translators: 1: service, 2: business name */
			sprintf( __( '%1$s — %2$s', 'kafestudio-appointment-booking' ), $b->service_name, self::business() ),
			Time::fromDb( $b->start_utc ),
			Time::fromDb( $b->end_utc ),
			(string) Settings::get( 'address' ),
			$desc,
			false,
			1
		);
	}

	private static function uid( object $b ): string {
		return strtolower( (string) $b->reference ) . '@' . ( wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'localhost' );
	}

	public static function business(): string {
		return (string) Settings::get( 'business_name' );
	}

	/**
	 * @param string[]                            $lines   Paragraphs (plain text).
	 * @param array<int,array{0:string,1:string}> $rows    Details table.
	 * @param array<int,array{0:string,1:string}> $buttons [url, label].
	 * @param string[]                            $after   Small print.
	 */
	public static function layout( array $lines, array $rows, array $buttons = [], array $after = [] ): string {
		$accent = (string) Settings::get( 'accent' );
		$html   = '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1f2328;max-width:560px;margin:0 auto;padding:24px">';
		foreach ( $lines as $l ) {
			$html .= '<p style="margin:0 0 14px">' . nl2br( esc_html( $l ) ) . '</p>';
		}
		if ( $rows ) {
			$html .= '<table role="presentation" style="border-collapse:collapse;width:100%;margin:8px 0 18px;background:#f6f7f7;border-radius:8px">';
			foreach ( $rows as [ $k, $v ] ) {
				$html .= '<tr><td style="padding:8px 14px;color:#646970;white-space:nowrap;vertical-align:top">' . esc_html( $k ) . '</td><td style="padding:8px 14px;font-weight:600">' . nl2br( esc_html( $v ) ) . '</td></tr>';
			}
			$html .= '</table>';
		}
		foreach ( $buttons as [ $url, $label ] ) {
			$html .= '<p style="margin:0 0 14px"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:' . esc_attr( $accent ) . ';color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px;font-weight:600">' . esc_html( $label ) . '</a></p>';
		}
		foreach ( $after as $a ) {
			$html .= '<p style="margin:0 0 8px;font-size:13px;color:#646970">' . esc_html( $a ) . '</p>';
		}
		$html .= '<p style="margin:22px 0 0;font-size:13px;color:#646970">' . esc_html( self::business() ) . '</p></div>';
		return $html;
	}

	/** @param array<string,string> $attachments file name → content */
	public static function send( string $type, ?object $b, string $to, string $subject, string $html, array $attachments = [], string $replyTo = '' ): bool {
		$subject = (string) apply_filters( 'ksbd_email_subject', $subject, $type, $b );
		$html    = (string) apply_filters( 'ksbd_email_body', $html, $type, $b );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		if ( $replyTo && is_email( $replyTo ) ) {
			$headers[] = 'Reply-To: ' . $replyTo;
		} elseif ( is_email( (string) Settings::get( 'notify_email' ) ) && ! str_starts_with( $type, 'admin' ) ) {
			$headers[] = 'Reply-To: ' . self::business() . ' <' . Settings::get( 'notify_email' ) . '>';
		}
		// Attachments are added from memory to this e-mail only: no file is ever written to disk.
		$attach = static function ( $mailer ) use ( $attachments ): void {
			foreach ( $attachments as $name => $content ) {
				$mailer->addStringAttachment( (string) $content, sanitize_file_name( (string) $name ), 'base64', self::mimeType( (string) $name ) );
			}
		};
		if ( $attachments ) {
			add_action( 'phpmailer_init', $attach );
		}
		$ok = wp_mail( $to, $subject, $html, $headers );
		if ( $attachments ) {
			remove_action( 'phpmailer_init', $attach );
		}
		return $ok;
	}

	private static function mimeType( string $name ): string {
		return str_ends_with( strtolower( $name ), '.ics' ) ? 'text/calendar; charset=utf-8' : 'application/octet-stream';
	}
}
