<?php
/**
 * Business hours, worked out in the site's own time zone.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Opening hours helper.
 */
class Magna_WSC_Hours {

	/**
	 * Whether the business is open at a moment.
	 *
	 * @param int|null $timestamp Unix time, or null for now.
	 * @return bool
	 */
	public static function is_open( $timestamp = null ) {
		$s = Magna_WSC_Settings::get();
		if ( empty( $s['use_hours'] ) ) {
			$open = true;
		} else {
			$now  = new DateTimeImmutable( '@' . ( null === $timestamp ? time() : (int) $timestamp ) );
			$now  = $now->setTimezone( wp_timezone() );
			$day  = (int) $now->format( 'w' );
			$mins = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
			$open = self::in_day( $s['hours'], $day, $mins ) || self::in_overnight( $s['hours'], ( $day + 6 ) % 7, $mins );
		}
		/**
		 * Filters whether the chat shows as open.
		 *
		 * @param bool     $open      Open now.
		 * @param int|null $timestamp Time checked.
		 */
		return (bool) apply_filters( 'magna_wsc_is_open', $open, $timestamp );
	}

	/**
	 * Minutes after midnight for HH:MM.
	 *
	 * @param string $time Time.
	 * @return int
	 */
	private static function minutes( $time ) {
		$parts = explode( ':', (string) $time );
		return (int) $parts[0] * 60 + ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
	}

	/**
	 * Open during a day's own hours.
	 *
	 * @param array $hours Week.
	 * @param int   $day   0 = Sunday.
	 * @param int   $mins  Minutes after midnight.
	 * @return bool
	 */
	private static function in_day( $hours, $day, $mins ) {
		if ( empty( $hours[ $day ]['on'] ) ) {
			return false;
		}
		$open  = self::minutes( $hours[ $day ]['open'] );
		$close = self::minutes( $hours[ $day ]['close'] );
		if ( $close <= $open ) {
			return $mins >= $open; // Closes after midnight.
		}
		return $mins >= $open && $mins < $close;
	}

	/**
	 * Still open after midnight from the day before.
	 *
	 * @param array $hours Week.
	 * @param int   $prev  Previous day.
	 * @param int   $mins  Minutes after midnight.
	 * @return bool
	 */
	private static function in_overnight( $hours, $prev, $mins ) {
		if ( empty( $hours[ $prev ]['on'] ) ) {
			return false;
		}
		$open  = self::minutes( $hours[ $prev ]['open'] );
		$close = self::minutes( $hours[ $prev ]['close'] );
		return $close <= $open && $mins < $close;
	}

	/**
	 * Day names, Sunday first, translated.
	 *
	 * @return array
	 */
	public static function day_names() {
		global $wp_locale;
		$names = array();
		for ( $day = 0; $day <= 6; $day++ ) {
			$names[ $day ] = $wp_locale ? $wp_locale->get_weekday( $day ) : gmdate( 'l', strtotime( 'Sunday +' . $day . ' days' ) );
		}
		return $names;
	}

	/**
	 * Formats HH:MM with the site's time format.
	 *
	 * @param string $time HH:MM.
	 * @return string
	 */
	private static function pretty( $time ) {
		if ( '24:00' === $time ) {
			$time = '00:00';
		}
		$date = DateTimeImmutable::createFromFormat( 'H:i', $time, wp_timezone() );
		return $date ? wp_date( get_option( 'time_format', 'g:i a' ), $date->getTimestamp() ) : $time;
	}

	/**
	 * Plain-text summary, one line per open day, Monday first.
	 *
	 * @return string
	 */
	public static function summary() {
		$s = Magna_WSC_Settings::get();
		if ( empty( $s['use_hours'] ) ) {
			return __( 'We answer chats whenever we can, and every message reaches our inbox.', 'magna-website-chat' );
		}
		$names = self::day_names();
		$lines = array();
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $day ) {
			$row = $s['hours'][ $day ];
			if ( empty( $row['on'] ) ) {
				/* translators: %s: day of the week. */
				$lines[] = sprintf( __( '%s: closed', 'magna-website-chat' ), $names[ $day ] );
			} else {
				/* translators: 1: day of the week, 2: opening time, 3: closing time. */
				$lines[] = sprintf( __( '%1$s: %2$s to %3$s', 'magna-website-chat' ), $names[ $day ], self::pretty( $row['open'] ), self::pretty( $row['close'] ) );
			}
		}
		return implode( "\n", $lines );
	}
}
