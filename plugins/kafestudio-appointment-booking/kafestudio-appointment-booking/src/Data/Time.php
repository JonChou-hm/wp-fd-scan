<?php
/**
 * Conversions between UTC timestamps, database DATETIME (UTC) and local display.
 */

namespace KafeStudio\BookingDeposit\Data;

defined( 'ABSPATH' ) || exit;

final class Time {

	public static function toDb( int $ts ): string {
		return gmdate( 'Y-m-d H:i:s', $ts );
	}

	public static function fromDb( ?string $s ): int {
		return $s ? (int) strtotime( $s . ' UTC' ) : 0;
	}

	public static function tz(): \DateTimeZone {
		return wp_timezone();
	}

	/** Local date Y-m-d of a timestamp. */
	public static function day( int $ts ): string {
		return wp_date( 'Y-m-d', $ts, self::tz() );
	}

	public static function today(): string {
		return self::day( time() );
	}

	/** « Tuesday, November 24, 2026 at 2:30 pm » — translated (fr: « mardi 24 novembre 2026 à 14 h 30 »). */
	public static function label( int $ts ): string {
		/* translators: PHP date format of an appointment, see https://www.php.net/manual/datetime.format.php */
		$label = self::format( __( 'l, F j, Y \a\t g:i a', 'kafestudio-appointment-booking' ), $ts );
		return self::polish( (string) $label );
	}

	/** French niceties: « 1er novembre », « à 14 h » rather than « à 14 h 00 ». */
	public static function polish( string $s ): string {
		$s = (string) preg_replace( '/(\d) h 00\b/u', '$1 h', $s );
		// « 1er novembre » in French only: Italian also writes « 1 novembre », and must keep it.
		/* translators: the first day of the month inside a date, written before the month name (fr: « 1er »). Keep « 1 » if your language writes it so. */
		$first = _x( '1', 'first day of the month in a date', 'kafestudio-appointment-booking' );
		if ( '1' === $first ) {
			return $s;
		}
		$months = implode( '|', array_map( static fn( $n ) => preg_quote( self::month( $n ), '/' ), range( 1, 12 ) ) );
		return (string) preg_replace( '/(?<!\d)1 (' . $months . ')(?!\w)/u', $first . ' $1', $s );
	}

	public static function dayLabel( string $day ): string {
		$ts = ( new \DateTimeImmutable( $day . ' 12:00:00', self::tz() ) )->getTimestamp();
		/* translators: PHP date format of a day, see https://www.php.net/manual/datetime.format.php */
		return self::polish( self::format( __( 'l, F j', 'kafestudio-appointment-booking' ), $ts ) );
	}

	public static function hour( int $ts ): string {
		/* translators: PHP time format, see https://www.php.net/manual/datetime.format.php */
		return self::polish( self::format( __( 'g:i a', 'kafestudio-appointment-booking' ), $ts ) );
	}

	/**
	 * Like wp_date(), but with the day and month names of the plugin language rather than
	 * those of the site: the plugin may be in French on an English site, or the reverse.
	 */
	public static function format( string $format, int $ts ): string {
		$dt  = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( self::tz() );
		$out = '';
		$len = strlen( $format );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $format[ $i ];
			if ( '\\' === $c ) {
				$i++;
				$out .= $format[ $i ] ?? '';
			} elseif ( 'l' === $c ) {
				$out .= self::weekday( (int) $dt->format( 'N' ) );
			} elseif ( 'F' === $c ) {
				$out .= self::month( (int) $dt->format( 'n' ) );
			} elseif ( preg_match( '/[A-Za-z]/', $c ) ) {
				$out .= $dt->format( $c );
			} else {
				$out .= $c; // Punctuation, spaces and the bytes of « à ».
			}
		}
		return $out;
	}

	/** 1 = Monday … 7 = Sunday, as written inside a date (fr: « lundi »). */
	public static function weekday( int $n ): string {
		$names = [
			1 => _x( 'Monday', 'day in a date', 'kafestudio-appointment-booking' ),
			2 => _x( 'Tuesday', 'day in a date', 'kafestudio-appointment-booking' ),
			3 => _x( 'Wednesday', 'day in a date', 'kafestudio-appointment-booking' ),
			4 => _x( 'Thursday', 'day in a date', 'kafestudio-appointment-booking' ),
			5 => _x( 'Friday', 'day in a date', 'kafestudio-appointment-booking' ),
			6 => _x( 'Saturday', 'day in a date', 'kafestudio-appointment-booking' ),
			7 => _x( 'Sunday', 'day in a date', 'kafestudio-appointment-booking' ),
		];
		return $names[ $n ] ?? '';
	}

	/** 1 = January … 12 = December, as written inside a date (fr: « janvier »). */
	public static function month( int $n ): string {
		$names = [
			1  => _x( 'January', 'month in a date', 'kafestudio-appointment-booking' ),
			2  => _x( 'February', 'month in a date', 'kafestudio-appointment-booking' ),
			3  => _x( 'March', 'month in a date', 'kafestudio-appointment-booking' ),
			4  => _x( 'April', 'month in a date', 'kafestudio-appointment-booking' ),
			5  => _x( 'May', 'month in a date', 'kafestudio-appointment-booking' ),
			6  => _x( 'June', 'month in a date', 'kafestudio-appointment-booking' ),
			7  => _x( 'July', 'month in a date', 'kafestudio-appointment-booking' ),
			8  => _x( 'August', 'month in a date', 'kafestudio-appointment-booking' ),
			9  => _x( 'September', 'month in a date', 'kafestudio-appointment-booking' ),
			10 => _x( 'October', 'month in a date', 'kafestudio-appointment-booking' ),
			11 => _x( 'November', 'month in a date', 'kafestudio-appointment-booking' ),
			12 => _x( 'December', 'month in a date', 'kafestudio-appointment-booking' ),
		];
		return $names[ $n ] ?? '';
	}

	/** « 19.50 » or « 19,50 », with the separators of the plugin language (not of the site). */
	public static function number( float $value, int $decimals = 0, bool $thousands = true ): string {
		return number_format(
			$value,
			$decimals,
			_x( '.', 'decimal separator', 'kafestudio-appointment-booking' ),
			// No thousands separator in form fields: what is shown must be read back as typed.
			$thousands ? _x( ',', 'thousands separator', 'kafestudio-appointment-booking' ) : ''
		);
	}

	/** « 1 h 30 », « 45 min ». */
	public static function duration( int $minutes ): string {
		$h = intdiv( $minutes, 60 );
		$m = $minutes % 60;
		if ( ! $h ) {
			/* translators: %d: minutes */
			return sprintf( __( '%d min', 'kafestudio-appointment-booking' ), $m );
		}
		if ( ! $m ) {
			/* translators: %d: hours */
			return sprintf( __( '%d h', 'kafestudio-appointment-booking' ), $h );
		}
		/* translators: 1: hours, 2: minutes */
		return sprintf( __( '%1$d h %2$02d', 'kafestudio-appointment-booking' ), $h, $m );
	}

	/** « 60,00 € » */
	public static function money( int $cents ): string {
		$decimals = 0 === $cents % 100 ? 0 : 2;
		/* translators: %s: amount in euros */
		return sprintf( __( '€%s', 'kafestudio-appointment-booking' ), self::number( $cents / 100, $decimals ) );
	}
}
