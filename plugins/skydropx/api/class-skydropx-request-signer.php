<?php
/**
 * HMAC signature of the plugin's requests to the platform.
 *
 * @package   Skydropx\Api
 * @since     2.1.5
 */

namespace Skydropx\Api;

use Skydropx\Includes\Skydropx_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Signs requests with the consumer secret the platform already holds: the one
 * of the newest read_write API key created by this plugin.
 *
 * Contract with the backend:
 *
 *     X-Skydropx-Timestamp: <timestamp>   (Unix time, seconds)
 *     X-Skydropx-Signature: base64( HMAC-SHA256( <canonical>, <consumer_secret> ) )   (raw digest)
 *     <canonical> = <timestamp> "\n" <METHOD> "\n" <path>[ "?" <query> ] "\n" <body>
 *
 * METHOD is uppercase; path ("/" when empty) and query are taken from the
 * request URL exactly as sent, without decoding; "?" only appears when there
 * is a query; body is the raw request body ("" for GET). The backend must
 * also bound |now - timestamp| (e.g. 300 seconds) to limit replays.
 *
 * Without a plugin key nothing is signed and the request goes out unsigned.
 *
 * @package Skydropx\Api
 * @since   2.1.5
 */
class Skydropx_Request_Signer {

	// Fixed for every brand: the platform behind all of them is Skydropx (like the woocommerce_api_skydropx-* hooks).
	public const TIMESTAMP_HEADER = 'X-Skydropx-Timestamp';
	public const SIGNATURE_HEADER = 'X-Skydropx-Signature';

	/**
	 * Repository holding the plugin API keys.
	 *
	 * @since 2.1.5
	 * @var Skydropx_Repository
	 */
	private $repository;

	/**
	 * Initialize the signer.
	 *
	 * @since 2.1.5
	 * @param Skydropx_Repository $repository Repository for the plugin API key.
	 */
	public function __construct( Skydropx_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Signature headers for a request.
	 *
	 * @since 2.1.5
	 * @param string   $method    HTTP method.
	 * @param string   $url       Request URL, as sent.
	 * @param string   $body      Raw request body.
	 * @param int|null $timestamp Unix time to sign; defaults to now.
	 * @return array<string, string> Timestamp and signature headers; empty when there is no plugin key.
	 */
	public function sign( string $method, string $url, string $body, ?int $timestamp = null ): array {
		$key    = $this->repository->fetch_plugin_api_key();
		$secret = isset( $key['consumer_secret'] ) ? (string) $key['consumer_secret'] : '';

		if ( '' === $secret ) {
			return array();
		}

		$timestamp = null === $timestamp ? time() : $timestamp;
		$canonical = $timestamp . "\n" . strtoupper( $method ) . "\n" . $this->path_and_query( $url ) . "\n" . $body;

		return array(
			self::TIMESTAMP_HEADER => (string) $timestamp,
			self::SIGNATURE_HEADER => base64_encode( hash_hmac( 'sha256', $canonical, $secret, true ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The signature is sent base64 encoded.
		);
	}

	/**
	 * Path and query string of a URL, as they appear in the request line.
	 *
	 * @since 2.1.5
	 * @param string $url Request URL.
	 * @return string Path ("/" when empty), plus "?" and the query when there is one.
	 */
	private function path_and_query( string $url ): string {
		$parts = wp_parse_url( $url );
		$path  = ! empty( $parts['path'] ) ? $parts['path'] : '/';

		return isset( $parts['query'] ) && '' !== $parts['query'] ? $path . '?' . $parts['query'] : $path;
	}
}
