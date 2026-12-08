<?php
/**
 * Fetches calendars from GruVer.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Feeds;

use GruVer\Calendar\Ics\ParseException;
use GruVer\Calendar\Ics\Parser;

/**
 * Runs from WP-Cron and from the "Refresh now" button, never while a visitor loads a page. Visitors therefore never
 * contact GruVer.
 */
final class Fetcher {

	/**
	 * Refresh every configured calendar.
	 */
	public static function refresh_all(): void {
		foreach ( Settings::feeds() as $feed ) {
			self::refresh( $feed );
		}
	}

	/**
	 * Fetch one calendar and store it; on failure keep the last good copy.
	 *
	 * @param Feed $feed Calendar.
	 * @return bool Whether the refresh succeeded.
	 */
	public static function refresh( Feed $feed ): bool {
		$now      = time();
		$response = wp_safe_remote_get(
			$feed->url,
			array(
				'timeout'             => 15,
				'redirection'         => 3,
				'limit_response_size' => 5 * MB_IN_BYTES,
				'headers'             => array( 'Accept' => 'text/calendar' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: technical error message */
			Cache::fail( $feed->key, sprintf( __( 'GruVer could not be reached: %s', 'gruver-calendar' ), $response->get_error_message() ), $now );

			return false;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $status || 410 === $status ) {
			Cache::fail( $feed->key, __( 'The calendar link is unknown. It may have been revoked in GruVer – copy the current link from GruVer.', 'gruver-calendar' ), $now );

			return false;
		}
		if ( 200 !== $status ) {
			/* translators: %d: HTTP status code */
			Cache::fail( $feed->key, sprintf( __( 'GruVer answered with error %d. The plugin will try again later.', 'gruver-calendar' ), $status ), $now );

			return false;
		}
		try {
			$calendar = ( new Parser( wp_timezone() ) )->parse( (string) wp_remote_retrieve_body( $response ) );
		} catch ( ParseException $e ) {
			Cache::fail( $feed->key, __( 'The link does not lead to a calendar. Check that you copied the calendar link from GruVer.', 'gruver-calendar' ), $now );

			return false;
		}
		Cache::store( $feed->key, $calendar['name'], $calendar['events'], $now );

		return true;
	}
}
