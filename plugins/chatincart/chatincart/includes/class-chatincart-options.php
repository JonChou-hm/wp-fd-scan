<?php
/**
 * Settings storage and agent URL parsing.
 *
 * @package ChatInCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, defaults and sanitizes the plugin settings.
 */
class ChatInCart_Options {

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'agent_url'      => '',
			'enabled'        => 1,
			'visibility'     => 'everyone',
			'identify_users' => 0,
			'track_pages'    => 1,
			'position'       => '',
			'exclude_ids'    => '',
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get() {
		$saved = get_option( CHATINCART_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Whether an agent URL has been saved.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		$settings = self::get();
		return '' !== $settings['agent_url'];
	}

	/**
	 * Full URL of the embed script for the saved agent.
	 *
	 * @return string Empty string when not configured.
	 */
	public static function embed_script_url() {
		$settings = self::get();
		if ( '' === $settings['agent_url'] ) {
			return '';
		}
		return $settings['agent_url'] . '/embed/chatincart.js';
	}

	/**
	 * Turn what a user pastes into an agent origin such as https://bloom.chatincart.com.
	 *
	 * Accepts the embed snippet from the ChatInCart dashboard, a full URL,
	 * a bare host name, or just the agent's subdomain ("bloom").
	 *
	 * @param string $raw User input.
	 * @return string|false Origin without trailing slash, '' for empty input, false when invalid.
	 */
	public static function normalize_agent_url( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		// Pasted the whole <script src="..."> snippet.
		if ( preg_match( '/src\s*=\s*["\']([^"\']+)["\']/i', $raw, $m ) ) {
			$raw = trim( $m[1] );
		}

		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $raw ) ) {
			// Just the subdomain, e.g. "bloom".
			if ( preg_match( '/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?$/i', $raw ) ) {
				$raw .= '.chatincart.com';
			}
			$raw = 'https://' . ltrim( $raw, '/' );
		}

		$parts = wp_parse_url( $raw );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}

		$host = strtolower( $parts['host'] );
		if ( ! preg_match( '/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host ) ) {
			return false;
		}

		// The marketing site and dashboard are not agents.
		if ( in_array( $host, array( 'chatincart.com', 'www.chatincart.com', 'cdn.chatincart.com' ), true ) ) {
			return false;
		}

		$origin = 'https://' . $host;
		if ( ! empty( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin;
	}

	/**
	 * Parse a comma or space separated list of post IDs.
	 *
	 * @param string $raw User input.
	 * @return int[]
	 */
	public static function parse_ids( $raw ) {
		$ids = preg_split( '/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		$ids = array_map( 'absint', (array) $ids );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Set defaults on first activation and flag the redirect to settings.
	 */
	public static function activate() {
		if ( false === get_option( CHATINCART_OPTION ) ) {
			add_option( CHATINCART_OPTION, self::defaults() );
		}
		set_transient( 'chatincart_activation_redirect', 1, 30 );
	}
}
