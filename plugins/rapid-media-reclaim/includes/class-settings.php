<?php
/**
 * Plugin settings.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Settings service. */
final class Settings {

	const OPTION = 'safe_media_cleaner_settings';

	/**
	 * Return the default settings.
	 */
	public static function defaults(): array {
		return array(
			'quarantine_days' => 14,
			'include_drafts'  => true,
			'include_trash'   => false,
			'request_watch'   => false,
			'auto_restore'    => false,
			'frontend_crawl'  => false,
			'crawl_limit'     => 100,
			'upload_aliases'  => array(),
		);
	}

	/**
	 * Return the stored settings with defaults.
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Validate and persist settings.
	 *
	 * @param array $values Values.
	 */
	public static function update( array $values ): array {
		$settings = self::sanitize( array_merge( self::get(), $values ) );
		update_option( self::OPTION, $settings, true ); // Read on every front-end request.
		return $settings;
	}

	/**
	 * Normalize supported settings values.
	 *
	 * @param array $values Values.
	 */
	private static function sanitize( array $values ): array {
		$values = array_merge( self::defaults(), array_intersect_key( $values, self::defaults() ) );
		return array(
			'quarantine_days' => max( 14, min( 365, (int) $values['quarantine_days'] ) ),
			'include_drafts'  => (bool) $values['include_drafts'],
			'include_trash'   => (bool) $values['include_trash'],
			'request_watch'   => rest_sanitize_boolean( $values['request_watch'] ),
			'auto_restore'    => rest_sanitize_boolean( $values['auto_restore'] ),
			'frontend_crawl'  => rest_sanitize_boolean( $values['frontend_crawl'] ),
			'crawl_limit'     => max( 1, min( 500, (int) $values['crawl_limit'] ) ),
			'upload_aliases'  => self::aliases( $values['upload_aliases'] ),
		);
	}
	/**
	 * Validate explicit old/CDN upload roots; aliases never authorize network requests.
	 *
	 * @param mixed $values User-supplied roots.
	 */
	public static function aliases( $values ): array {
		$out = array();
		foreach ( is_array( $values ) ? array_slice( $values, 0, 10 ) : array() as $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > 2048 ) {
				continue;
			}
			$parts = wp_parse_url( $value );
			if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || preg_match( '~[\\\\\x00-\x20]|(?:^|/)\.{1,2}(?:/|$)~', $value ) ) {
				continue;
			}
			$out[] = rtrim( esc_url_raw( $value, array( 'http', 'https' ) ), '/' );
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}
}
