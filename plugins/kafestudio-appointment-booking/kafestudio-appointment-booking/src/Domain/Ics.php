<?php
/**
 * iCalendar file (.ics) of an appointment: attached to the confirmation e-mail
 * (« add to my calendar ») and sent again, cancelled, when the appointment is cancelled.
 */

namespace KafeStudio\BookingDeposit\Domain;

defined( 'ABSPATH' ) || exit;

final class Ics {

	public static function event(
		string $uid,
		string $product,
		string $title,
		int $start,
		int $end,
		string $location = '',
		string $description = '',
		bool $cancelled = false,
		int $sequence = 0,
		?int $now = null
	): string {
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//' . self::escape( $product ) . '//FR',
			'CALSCALE:GREGORIAN',
			'METHOD:' . ( $cancelled ? 'CANCEL' : 'PUBLISH' ),
			'BEGIN:VEVENT',
			'UID:' . $uid,
			'SEQUENCE:' . $sequence,
			'DTSTAMP:' . self::time( $now ?? time() ),
			'DTSTART:' . self::time( $start ),
			'DTEND:' . self::time( $end ),
			'SUMMARY:' . self::escape( $title ),
		];
		if ( '' !== $location ) {
			$lines[] = 'LOCATION:' . self::escape( $location );
		}
		if ( '' !== $description ) {
			$lines[] = 'DESCRIPTION:' . self::escape( $description );
		}
		$lines[] = 'STATUS:' . ( $cancelled ? 'CANCELLED' : 'CONFIRMED' );
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( [ self::class, 'fold' ], $lines ) ) . "\r\n";
	}

	public static function time( int $ts ): string {
		return gmdate( 'Ymd\THis\Z', $ts );
	}

	public static function escape( string $s ): string {
		return str_replace( [ '\\', ';', ',', "\r\n", "\n", "\r" ], [ '\\\\', '\\;', '\\,', '\\n', '\\n', '\\n' ], $s );
	}

	/** Lines longer than 75 octets are folded (RFC 5545), without cutting a UTF-8 character. */
	public static function fold( string $line ): string {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out   = '';
		$chunk = '';
		$limit = 75;
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( strlen( $chunk ) + strlen( $char ) > $limit ) {
				$out  .= $chunk . "\r\n ";
				$chunk = '';
				$limit = 74;
			}
			$chunk .= $char;
		}
		return $out . $chunk;
	}
}
