<?php
/**
 * Settings storage and validation for Bonddesign Staging Media Bridge.
 *
 * @package RemoteMediaBridge
 */

namespace RemoteMediaBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes Bonddesign Staging Media Bridge settings.
 *
 * @package RemoteMediaBridge
 */
final class Settings {

	const OPTION_NAME = 'remote_media_bridge_settings';

	/**
	 * Return sanitized stored settings.
	 *
	 * Constants can override the database on environments where settings must
	 * live in deployment configuration:
	 * REMOTE_MEDIA_BRIDGE_ENABLED, REMOTE_MEDIA_BRIDGE_URL and
	 * REMOTE_MEDIA_BRIDGE_PREFER_LOCAL.
	 *
	 * @return array{enabled: bool, remote_url: string, prefer_local: bool}
	 */
	public static function get() {
		$stored = get_option( self::OPTION_NAME, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$settings = array(
			'enabled'      => ! empty( $stored['enabled'] ),
			'remote_url'   => isset( $stored['remote_url'] ) ? self::normalize_url( $stored['remote_url'] ) : '',
			'prefer_local' => ! isset( $stored['prefer_local'] ) || ! empty( $stored['prefer_local'] ),
		);

		if ( defined( 'REMOTE_MEDIA_BRIDGE_ENABLED' ) ) {
			$settings['enabled'] = self::to_bool( REMOTE_MEDIA_BRIDGE_ENABLED );
		}

		if ( defined( 'REMOTE_MEDIA_BRIDGE_URL' ) ) {
			$settings['remote_url'] = self::normalize_url( REMOTE_MEDIA_BRIDGE_URL );
		}

		if ( defined( 'REMOTE_MEDIA_BRIDGE_PREFER_LOCAL' ) ) {
			$settings['prefer_local'] = self::to_bool( REMOTE_MEDIA_BRIDGE_PREFER_LOCAL );
		}

		if ( '' === $settings['remote_url'] ) {
			$settings['enabled'] = false;
		}

		return $settings;
	}

	/**
	 * Sanitize Settings API input.
	 *
	 * @param mixed $input Raw submitted settings.
	 * @return array{enabled: bool, remote_url: string, prefer_local: bool}
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$url   = isset( $input['remote_url'] ) ? self::normalize_url( $input['remote_url'] ) : '';

		if ( isset( $input['remote_url'] ) && '' !== trim( (string) $input['remote_url'] ) && '' === $url ) {
			add_settings_error(
				self::OPTION_NAME,
				'invalid_remote_url',
				__( 'Enter a valid HTTP or HTTPS uploads URL.', 'bonddesign-staging-media-bridge' ),
				'error'
			);
		}

		return array(
			'enabled'      => ! empty( $input['enabled'] ),
			'remote_url'   => $url,
			'prefer_local' => ! empty( $input['prefer_local'] ),
		);
	}

	/**
	 * Normalize and validate a remote base URL.
	 *
	 * @param mixed $url URL value.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );

		if ( '' === $url || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || '' === (string) wp_parse_url( $url, PHP_URL_HOST ) ) {
			return '';
		}

		// A base URL cannot safely include credentials or URL components that
		// would be misplaced when attachment paths are appended.
		if ( null !== wp_parse_url( $url, PHP_URL_USER ) || null !== wp_parse_url( $url, PHP_URL_PASS ) || null !== wp_parse_url( $url, PHP_URL_QUERY ) || null !== wp_parse_url( $url, PHP_URL_FRAGMENT ) ) {
			return '';
		}

		return untrailingslashit( $url );
	}

	/**
	 * Convert constant values such as true, "1" or "yes" into a boolean.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function to_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
