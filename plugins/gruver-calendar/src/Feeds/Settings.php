<?php
/**
 * Plugin settings: the calendars and display options.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Feeds;

/**
 * Two options: the list of calendars and the general options. Both are saved by the settings page through the
 * Settings API; the sanitize callbacks accept their own output again (WordPress runs them twice on the first save).
 */
final class Settings {

	public const FEEDS_OPTION   = 'gruver_calendar_feeds';
	public const OPTIONS_OPTION = 'gruver_calendar_options';
	public const GROUP          = 'gruver_calendar';

	public const VIEWS     = array( 'list', 'month' );
	public const INTERVALS = array( 'hourly', 'twicedaily', 'daily' );

	private const DEFAULT_OPTIONS = array(
		'view'     => 'list',
		'interval' => 'hourly',
		'credit'   => false,
	);

	/**
	 * All calendars by key, in the order of the settings page.
	 *
	 * @return array<string, Feed>
	 */
	public static function feeds(): array {
		$feeds = array();
		foreach ( self::rows( get_option( self::FEEDS_OPTION, array() ) ) as $row ) {
			$feeds[ $row['key'] ] = new Feed( $row['key'], $row['label'], $row['url'], $row['birthdays'] );
		}

		return $feeds;
	}

	/**
	 * A calendar by key; without key the first one.
	 *
	 * @param string $key Key, may be empty.
	 */
	public static function feed( string $key = '' ): ?Feed {
		$feeds = self::feeds();
		if ( '' === $key ) {
			return array_values( $feeds )[0] ?? null;
		}

		return $feeds[ sanitize_key( $key ) ] ?? null;
	}

	/**
	 * General options with defaults.
	 *
	 * @return array{view: string, interval: string, credit: bool}
	 */
	public static function options(): array {
		return self::sanitize_options( get_option( self::OPTIONS_OPTION, array() ) );
	}

	/**
	 * Sanitize callback for the general options.
	 *
	 * @param mixed $input Submitted or stored value.
	 * @return array{view: string, interval: string, credit: bool}
	 */
	public static function sanitize_options( mixed $input ): array {
		$input = is_array( $input ) ? $input : array();
		$view  = sanitize_key( (string) ( $input['view'] ?? '' ) );
		$every = sanitize_key( (string) ( $input['interval'] ?? '' ) );

		return array(
			'view'     => in_array( $view, self::VIEWS, true ) ? $view : self::DEFAULT_OPTIONS['view'],
			'interval' => in_array( $every, self::INTERVALS, true ) ? $every : self::DEFAULT_OPTIONS['interval'],
			'credit'   => ! empty( $input['credit'] ),
		);
	}

	/**
	 * Sanitize callback for the calendars: drops removed and empty rows, derives keys for new rows, keeps keys unique
	 * and accepts http(s) and webcal links only.
	 *
	 * @param mixed $input Submitted rows or the stored list.
	 * @return list<array{key: string, label: string, url: string, birthdays: bool}>
	 */
	public static function sanitize_feeds( mixed $input ): array {
		$rows = array();
		$keys = array();
		foreach ( is_array( $input ) ? $input : array() as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['remove'] ) ) {
				continue;
			}
			$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
			$raw   = trim( (string) ( $row['url'] ?? '' ) );
			if ( '' === $raw && '' === $label ) {
				continue;
			}
			$url = self::url( $raw );
			if ( '' === $url ) {
				add_settings_error(
					self::FEEDS_OPTION,
					'gruver-calendar-url',
					/* translators: %s: name of the calendar */
					sprintf( __( 'The calendar link of “%s” is not a valid web address. Copy it again from GruVer.', 'gruver-calendar' ), '' !== $label ? $label : $raw )
				);
				continue;
			}
			$label  = '' !== $label ? $label : __( 'Calendar', 'gruver-calendar' );
			$key    = sanitize_key( (string) ( $row['key'] ?? '' ) );
			$key    = self::unique_key( '' !== $key ? $key : sanitize_key( sanitize_title( $label ) ), $keys );
			$keys[] = $key;
			$rows[] = array(
				'key'       => $key,
				'label'     => $label,
				'url'       => $url,
				'birthdays' => ! empty( $row['birthdays'] ),
			);
		}

		return $rows;
	}

	/**
	 * Normalise a feed link: webcal:// becomes https://, anything but http(s) is rejected.
	 *
	 * @param string $url Link as pasted.
	 */
	public static function url( string $url ): string {
		$url = (string) preg_replace( '#^webcals?://#i', 'https://', trim( $url ) );
		if ( ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
			return '';
		}

		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Stored rows, tolerant of broken option values.
	 *
	 * @param mixed $stored Option value.
	 * @return list<array{key: string, label: string, url: string, birthdays: bool}>
	 */
	private static function rows( mixed $stored ): array {
		$rows = array();
		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( is_array( $row ) && isset( $row['key'], $row['url'] ) && '' !== $row['key'] && '' !== $row['url'] ) {
				$rows[] = array(
					'key'       => (string) $row['key'],
					'label'     => (string) ( $row['label'] ?? $row['key'] ),
					'url'       => (string) $row['url'],
					'birthdays' => (bool) ( $row['birthdays'] ?? true ),
				);
			}
		}

		return $rows;
	}

	/**
	 * Key not used yet: "calendar", "calendar-2", …
	 *
	 * @param string   $key  Wanted key.
	 * @param string[] $used Keys already taken.
	 */
	private static function unique_key( string $key, array $used ): string {
		$key       = '' !== $key ? substr( $key, 0, 40 ) : 'calendar';
		$candidate = $key;
		$i         = 2;
		while ( in_array( $candidate, $used, true ) ) {
			$candidate = $key . '-' . $i;
			++$i;
		}

		return $candidate;
	}
}
