<?php
/**
 * The last good copy of each calendar.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Feeds;

use GruVer\Calendar\Ics\Event;

/**
 * One option per calendar, not autoloaded. Pages only ever read this copy; a failed refresh records the error and
 * keeps the events of the last successful one.
 */
final class Cache {

	private const PREFIX = 'gruver_calendar_cache_';

	/**
	 * The stored state of a calendar.
	 *
	 * @param string $key Feed key.
	 * @return array{name: string, events: list<Event>, fetched_at: ?int, checked_at: ?int, error: ?string}
	 */
	public static function get( string $key ): array {
		$data   = get_option( self::PREFIX . $key, array() );
		$data   = is_array( $data ) ? $data : array();
		$events = array();
		foreach ( is_array( $data['events'] ?? null ) ? $data['events'] : array() as $row ) {
			$event = Event::from_array( $row );
			if ( null !== $event ) {
				$events[] = $event;
			}
		}

		return array(
			'name'       => (string) ( $data['name'] ?? '' ),
			'events'     => $events,
			'fetched_at' => isset( $data['fetched_at'] ) ? (int) $data['fetched_at'] : null,
			'checked_at' => isset( $data['checked_at'] ) ? (int) $data['checked_at'] : null,
			'error'      => isset( $data['error'] ) ? (string) $data['error'] : null,
		);
	}

	/**
	 * Store a successful refresh.
	 *
	 * @param string  $key    Feed key.
	 * @param string  $name   Calendar name from the feed.
	 * @param Event[] $events Events.
	 * @param int     $time   Unix time of the refresh.
	 */
	public static function store( string $key, string $name, array $events, int $time ): void {
		update_option(
			self::PREFIX . $key,
			array(
				'name'       => $name,
				'events'     => array_map( static fn ( Event $event ): array => $event->to_array(), $events ),
				'fetched_at' => $time,
				'checked_at' => $time,
				'error'      => null,
			),
			false
		);
	}

	/**
	 * Record a failed refresh and keep the last good events.
	 *
	 * @param string $key   Feed key.
	 * @param string $error Message for the settings page.
	 * @param int    $time  Unix time of the attempt.
	 */
	public static function fail( string $key, string $error, int $time ): void {
		$data = get_option( self::PREFIX . $key, array() );
		$data = is_array( $data ) ? $data : array();
		update_option(
			self::PREFIX . $key,
			array_merge(
				$data,
				array(
					'checked_at' => $time,
					'error'      => $error,
				)
			),
			false
		);
	}

	/**
	 * Remove the copy of a calendar.
	 *
	 * @param string $key Feed key.
	 */
	public static function delete( string $key ): void {
		delete_option( self::PREFIX . $key );
	}

	/**
	 * Option name of a calendar, for uninstall.
	 *
	 * @param string $key Feed key.
	 */
	public static function option_name( string $key ): string {
		return self::PREFIX . $key;
	}
}
