<?php
/**
 * Server-side client for the photoproof.io API.
 *
 * The personal API token lives in the wp_options table and is only ever used here, on the server. It is never
 * printed into a page, a block, a script or a REST response.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * API client plus the small helpers every component shares (base URL, gallery link parsing).
 */
final class Photoproof_API {

	const OPTION_TOKEN   = 'photoproof_api_token';
	const CACHE_TTL      = 300; // Five minutes.
	const ERROR_CACHE    = 30;  // Failed lookups are remembered briefly so a broken token is not retried on every request.
	const SLUG_PATTERN   = '[a-z0-9][a-z0-9-]{1,119}';
	const DEFAULT_ORIGIN = 'https://photoproof.io';

	/**
	 * The photoproof.io origin. Override it in wp-config.php with PHOTOPROOF_BASE_URL (or the
	 * photoproof_base_url filter) to point at a preview deployment. Must be https (http only for localhost).
	 *
	 * @return string Origin without a trailing slash.
	 */
	public static function base_url() {
		$url = defined( 'PHOTOPROOF_BASE_URL' ) ? PHOTOPROOF_BASE_URL : self::DEFAULT_ORIGIN;
		/**
		 * Filters the photoproof.io origin.
		 *
		 * @param string $url Origin.
		 */
		$url   = (string) apply_filters( 'photoproof_base_url', $url );
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		$https = isset( $parts['scheme'] ) && 'https' === $parts['scheme'];
		$local = isset( $parts['scheme'] ) && 'http' === $parts['scheme'] && in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( '' === $host || ! ( $https || $local ) ) {
			return self::DEFAULT_ORIGIN;
		}
		$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		return $parts['scheme'] . '://' . $host . $port;
	}

	/**
	 * Hosts whose gallery links we accept from a visitor or an editor.
	 *
	 * @return string[]
	 */
	public static function allowed_hosts() {
		$hosts = array( 'photoproof.io', 'www.photoproof.io' );
		$host  = wp_parse_url( self::base_url(), PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = strtolower( $host );
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Turn a gallery link, a /g/slug path or a bare code into a validated slug.
	 *
	 * @param mixed $input Whatever the editor or the client typed.
	 * @return string Lowercase slug, or an empty string when it is not a gallery.
	 */
	public static function parse_gallery( $input ) {
		if ( ! is_scalar( $input ) ) {
			return '';
		}
		$input = trim( (string) $input );
		if ( '' === $input || strlen( $input ) > 300 ) {
			return '';
		}
		if ( preg_match( '#^' . self::SLUG_PATTERN . '$#i', $input ) ) {
			return strtolower( $input );
		}
		if ( 0 === strpos( $input, '/' ) ) {
			$path = $input;
		} else {
			if ( false === strpos( $input, '://' ) ) {
				$input = 'https://' . $input;
			}
			$parts = wp_parse_url( $input );
			if ( empty( $parts['host'] ) || ! in_array( strtolower( $parts['host'] ), self::allowed_hosts(), true ) ) {
				return '';
			}
			$path = isset( $parts['path'] ) ? $parts['path'] : '';
		}
		$path = (string) wp_parse_url( $path, PHP_URL_PATH );
		if ( preg_match( '#^/g/(' . self::SLUG_PATTERN . ')(?:/password)?/?$#i', $path, $m ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}

	/**
	 * The client-facing URL of a gallery.
	 *
	 * @param string $slug Validated slug.
	 * @return string
	 */
	public static function gallery_url( $slug ) {
		return self::base_url() . '/g/' . rawurlencode( $slug );
	}

	/**
	 * The saved token (empty string when none).
	 *
	 * @return string
	 */
	public static function token() {
		$token = get_option( self::OPTION_TOKEN, '' );
		return is_string( $token ) ? $token : '';
	}

	/**
	 * Is a token saved?
	 *
	 * @return bool
	 */
	public static function has_token() {
		return '' !== self::token();
	}

	/**
	 * Does this look like a photoproof.io personal token?
	 *
	 * @param string $token Candidate.
	 * @return bool
	 */
	public static function is_valid_token_format( $token ) {
		return (bool) preg_match( '/^ppk_[A-Za-z0-9]{20,80}$/', $token );
	}

	/**
	 * Cache key for the gallery list. The token hash is part of it, so changing the token drops the old list.
	 *
	 * @return string
	 */
	private static function cache_key() {
		return 'photoproof_galleries_' . substr( hash( 'sha256', self::token() . wp_salt( 'auth' ) ), 0, 20 );
	}

	/**
	 * Forget the cached gallery list.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		delete_transient( self::cache_key() );
	}

	/**
	 * GET a path from the API with the saved token.
	 *
	 * @param string $path Path and query, starting with /api/.
	 * @return array|WP_Error Decoded JSON.
	 */
	private static function get( $path ) {
		$token = self::token();
		if ( '' === $token ) {
			return new WP_Error( 'photoproof_no_token', __( 'No API token saved yet.', 'proovora-client-galleries' ) );
		}
		$response = wp_remote_get(
			self::base_url() . $path,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
					'User-Agent'    => 'photoproof-wordpress/' . PHOTOPROOF_VERSION . '; ' . home_url(),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'photoproof_unreachable', __( 'Could not reach photoproof.io. Check that your server can make outgoing HTTPS requests.', 'proovora-client-galleries' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code ) {
			return new WP_Error( 'photoproof_unauthorized', __( 'photoproof.io did not accept this token. Check that you copied all of it, and that it has not been revoked.', 'proovora-client-galleries' ) );
		}
		if ( 429 === $code ) {
			return new WP_Error( 'photoproof_rate_limited', __( 'photoproof.io says too many requests. Try again in a minute.', 'proovora-client-galleries' ) );
		}
		if ( 503 === $code ) {
			return new WP_Error( 'photoproof_unavailable', __( 'API tokens are not enabled on photoproof.io yet.', 'proovora-client-galleries' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			return new WP_Error( 'photoproof_bad_response', __( 'photoproof.io sent an unexpected answer. Try again later.', 'proovora-client-galleries' ) );
		}
		return $data;
	}

	/**
	 * Check the token and describe its account.
	 *
	 * @return array|WP_Error Array with name and plan.
	 */
	public static function test_connection() {
		$data = self::get( '/api/v1/me' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array(
			'name' => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
			'plan' => isset( $data['plan'] ) ? sanitize_key( (string) $data['plan'] ) : '',
		);
	}

	/**
	 * The account's galleries, newest first, cached for a few minutes.
	 *
	 * Each item holds only public facts: slug, title, status, photos.
	 *
	 * @param bool $force Skip the cache.
	 * @return array[]|WP_Error
	 */
	public static function galleries( $force = false ) {
		if ( ! self::has_token() ) {
			return new WP_Error( 'photoproof_no_token', __( 'No API token saved yet.', 'proovora-client-galleries' ) );
		}
		$key = self::cache_key();
		if ( ! $force ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				if ( isset( $cached['error'] ) ) {
					return new WP_Error( $cached['error']['code'], $cached['error']['message'] );
				}
				return $cached['items'];
			}
		}
		$data = self::get( '/api/v1/galleries?limit=100' );
		if ( is_wp_error( $data ) ) {
			set_transient(
				$key,
				array(
					'error' => array(
						'code'    => $data->get_error_code(),
						'message' => $data->get_error_message(),
					),
				),
				self::ERROR_CACHE
			);
			return $data;
		}
		$items = array();
		foreach ( isset( $data['galleries'] ) && is_array( $data['galleries'] ) ? $data['galleries'] : array() as $g ) {
			if ( ! is_array( $g ) || empty( $g['client_link'] ) ) {
				continue;
			}
			$slug = self::parse_gallery( (string) $g['client_link'] );
			if ( '' === $slug ) {
				continue;
			}
			$items[] = array(
				'slug'   => $slug,
				'title'  => isset( $g['title'] ) ? sanitize_text_field( (string) $g['title'] ) : $slug,
				'status' => isset( $g['status'] ) ? sanitize_key( (string) $g['status'] ) : '',
				'photos' => isset( $g['photos'] ) ? (int) $g['photos'] : 0,
			);
		}
		set_transient( $key, array( 'items' => $items ), self::CACHE_TTL );
		return $items;
	}
}
