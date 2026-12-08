<?php
/**
 * Client for the public AstroBlob clubs endpoint.
 *
 * Only ever called from the admin settings page (server-side). The front end
 * renders banners from stored options and never reaches this class.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetches, validates and caches GET {api_base}/api/public/clubs.
 */
final class Astroblob_Api {

	/**
	 * Default API base URL.
	 */
	const DEFAULT_BASE = 'https://api-club.astroblob.com';

	/**
	 * Endpoint path.
	 */
	const ENDPOINT = '/api/public/clubs';

	/**
	 * Cache lifetime in seconds (12 hours).
	 */
	const CACHE_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * HTTP timeout in seconds.
	 */
	const TIMEOUT = 5;

	/**
	 * API base URL, overridable with the ASTROBLOB_API_BASE constant and the
	 * astroblob_api_base filter.
	 *
	 * @return string Base URL without trailing slash.
	 */
	public static function get_api_base() {
		$base = self::DEFAULT_BASE;
		if ( defined( 'ASTROBLOB_API_BASE' ) && is_string( ASTROBLOB_API_BASE ) && '' !== ASTROBLOB_API_BASE ) {
			$base = ASTROBLOB_API_BASE;
		}

		/**
		 * Filters the AstroBlob API base URL.
		 *
		 * @since 1.0.0
		 *
		 * @param string $base API base URL, e.g. https://api-club.astroblob.com.
		 */
		$base = (string) apply_filters( 'astroblob_api_base', $base );
		$base = esc_url_raw( $base, array( 'https', 'http' ) );

		return untrailingslashit( '' !== $base ? $base : self::DEFAULT_BASE );
	}

	/**
	 * Full endpoint URL.
	 *
	 * @return string
	 */
	public static function get_endpoint_url() {
		return self::get_api_base() . self::ENDPOINT;
	}

	/**
	 * Get the clubs directory, from cache when possible.
	 *
	 * Order: fresh transient -> remote request -> last good response -> empty.
	 *
	 * @param bool $force_refresh Skip the transient and query the API.
	 * @return array{default:array,clubs:array,fetched_at:int,source:string}
	 */
	public static function get_clubs( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( Astroblob_Options::CACHE_TRANSIENT );
			if ( is_array( $cached ) && isset( $cached['clubs'] ) ) {
				$cached['source'] = 'cache';
				return $cached;
			}
		}

		$fresh = self::fetch();
		if ( is_array( $fresh ) ) {
			set_transient( Astroblob_Options::CACHE_TRANSIENT, $fresh, self::CACHE_TTL );
			update_option( Astroblob_Options::LAST_GOOD_OPTION, $fresh, false );
			delete_transient( Astroblob_Options::ERROR_TRANSIENT );
			$fresh['source'] = 'remote';
			return $fresh;
		}

		$last_good = get_option( Astroblob_Options::LAST_GOOD_OPTION );
		if ( is_array( $last_good ) && isset( $last_good['clubs'] ) ) {
			// Avoid hammering an unreachable API on every page load: keep the stale copy for a while.
			set_transient( Astroblob_Options::CACHE_TRANSIENT, $last_good, HOUR_IN_SECONDS );
			$last_good['source'] = 'stale';
			return $last_good;
		}

		return array(
			'default'    => self::default_entry(),
			'clubs'      => array(),
			'fetched_at' => 0,
			'source'     => 'none',
		);
	}

	/**
	 * Drop the cached response so the next read hits the API.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		delete_transient( Astroblob_Options::CACHE_TRANSIENT );
	}

	/**
	 * Last error message, or empty string when the last request succeeded.
	 *
	 * @return string
	 */
	public static function get_last_error() {
		$error = get_transient( Astroblob_Options::ERROR_TRANSIENT );

		return is_string( $error ) ? $error : '';
	}

	/**
	 * Find a club by subdomain in a directory returned by get_clubs().
	 *
	 * @param array  $directory Directory.
	 * @param string $subdomain Subdomain, or Astroblob_Options::DEFAULT_CLUB.
	 * @return array|null Club entry with name and links, or null.
	 */
	public static function find_club( array $directory, $subdomain ) {
		if ( Astroblob_Options::DEFAULT_CLUB === $subdomain ) {
			return isset( $directory['default'] ) ? $directory['default'] : self::default_entry();
		}
		if ( empty( $directory['clubs'] ) || ! is_array( $directory['clubs'] ) ) {
			return null;
		}
		foreach ( $directory['clubs'] as $club ) {
			if ( isset( $club['subdomain'] ) && $club['subdomain'] === $subdomain ) {
				return $club;
			}
		}

		return null;
	}

	/**
	 * Built-in entry for generic AstroBlob, used when the API never answered.
	 *
	 * @return array
	 */
	public static function default_entry() {
		return array(
			'subdomain' => null,
			'name'      => 'AstroBlob',
			'website'   => '',
			'links'     => array(
				'go'       => Astroblob_Options::FALLBACK_GO_URL,
				'register' => 'https://www.club.astroblob.com/register',
				'login'    => 'https://www.club.astroblob.com/login',
			),
		);
	}

	/**
	 * Perform the HTTP request and validate the payload.
	 *
	 * @return array|null Normalised directory, or null on failure.
	 */
	private static function fetch() {
		$response = wp_remote_get(
			self::get_endpoint_url(),
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/json' ),
				'user-agent'  => 'AstroBlobBanners/' . ASTROBLOB_BANNERS_VERSION . '; WordPress',
			)
		);

		if ( is_wp_error( $response ) ) {
			self::set_error( $response->get_error_message() );
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code. */
			self::set_error( sprintf( __( 'Unexpected HTTP status %d.', 'astroblob-banners' ), $code ) );
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['clubs'] ) || ! is_array( $data['clubs'] ) ) {
			self::set_error( __( 'The response is not in the expected format.', 'astroblob-banners' ) );
			return null;
		}

		$default = isset( $data['default'] ) && is_array( $data['default'] ) ? self::normalize_club( $data['default'], true ) : null;
		if ( null === $default ) {
			$default = self::default_entry();
		}

		$clubs = array();
		foreach ( $data['clubs'] as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$club = self::normalize_club( $raw, false );
			if ( null !== $club ) {
				$clubs[ $club['subdomain'] ] = $club;
			}
		}
		$clubs = array_values( $clubs );
		usort(
			$clubs,
			static function ( $a, $b ) {
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);

		return array(
			'default'    => $default,
			'clubs'      => $clubs,
			'fetched_at' => time(),
		);
	}

	/**
	 * Validate and sanitize one club entry from the API.
	 *
	 * @param array $raw        Raw entry.
	 * @param bool  $is_default Whether this is the "default" (no association) entry.
	 * @return array|null
	 */
	private static function normalize_club( array $raw, $is_default ) {
		$subdomain = null;
		if ( ! $is_default ) {
			$subdomain = isset( $raw['subdomain'] ) && is_string( $raw['subdomain'] ) ? strtolower( $raw['subdomain'] ) : '';
			if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $subdomain ) || Astroblob_Options::DEFAULT_CLUB === $subdomain ) {
				return null;
			}
		}

		$links = array();
		foreach ( array( 'go', 'register', 'login' ) as $key ) {
			$url           = isset( $raw['links'][ $key ] ) && is_string( $raw['links'][ $key ] ) ? $raw['links'][ $key ] : '';
			$links[ $key ] = esc_url_raw( $url, array( 'https', 'http' ) );
		}
		if ( '' === $links['go'] ) {
			return null;
		}

		$name = isset( $raw['name'] ) && is_string( $raw['name'] ) ? sanitize_text_field( $raw['name'] ) : '';
		if ( '' === $name ) {
			$name = $is_default ? 'AstroBlob' : $subdomain;
		}

		$website = isset( $raw['website'] ) && is_string( $raw['website'] ) ? esc_url_raw( $raw['website'], array( 'https', 'http' ) ) : '';

		return array(
			'subdomain' => $subdomain,
			'name'      => $name,
			'website'   => $website,
			'links'     => $links,
		);
	}

	/**
	 * Remember the last error for the admin notice.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	private static function set_error( $message ) {
		set_transient( Astroblob_Options::ERROR_TRANSIENT, sanitize_text_field( $message ), self::CACHE_TTL );
	}
}
