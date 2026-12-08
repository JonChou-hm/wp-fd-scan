<?php
/**
 * Checks around the address the browser uploads to.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Api\Client;
use TagDuck\Site;

defined( 'ABSPATH' ) || exit;

/**
 * The API names the upload address; the plugin only hands it to the browser after checking it is the upload
 * route of this very job. It also notices site setups where TagDuck's Origin check cannot pass.
 */
final class UploadUrl {

	/**
	 * Validated upload URL, or null.
	 *
	 * @param mixed  $url           `uploadUrl` from the API.
	 * @param string $remote_job_id Remote job id.
	 * @return string|null
	 */
	public static function validate( $url, string $remote_job_id ): ?string {
		if ( ! is_string( $url ) || '' === $remote_job_id ) {
			return null;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return null;
		}
		$dev = defined( 'TAGDUCK_API_BASE' );
		if ( 'https' !== $parts['scheme'] && ! ( $dev && 'http' === $parts['scheme'] ) ) {
			return null;
		}
		// The token must only ever go to the TagDuck API host the plugin itself talks to.
		if ( self::host_of( $url, false ) !== self::host_of( Client::base_url(), false ) ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return null;
		}
		if ( ( $parts['path'] ?? '' ) !== '/api/v1/upload/jobs/' . rawurlencode( $remote_job_id ) . '/images' ) {
			return null;
		}

		return $url;
	}

	/**
	 * Whether the host of wp-admin differs from the site address the API key is bound to (TagDuck compares the
	 * browser's Origin with that site, so uploads from another host are refused and look like a network error).
	 * `www.`, scheme and default ports are ignored, like TagDuck does.
	 *
	 * @return bool
	 */
	public static function admin_host_differs(): bool {
		return self::host_of( admin_url() ) !== self::host_of( Site::url() );
	}

	/**
	 * Normalised `host[:port]`.
	 *
	 * @param string $url       URL.
	 * @param bool   $strip_www Ignore a leading `www.`.
	 * @return string
	 */
	public static function host_of( string $url, bool $strip_www = true ): string {
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( $strip_www && str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( $port > 0 && ! ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) ) {
			$host .= ':' . $port;
		}

		return $host;
	}
}
