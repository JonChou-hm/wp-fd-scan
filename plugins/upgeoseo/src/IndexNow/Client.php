<?php
/**
 * The IndexNow HTTP client.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\IndexNow;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one batch of URLs to the IndexNow endpoint, which shares it with every participating search engine.
 */
final class Client {

	/**
	 * The shared IndexNow endpoint (readme.txt, External services).
	 */
	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * Posts a batch of at most 10,000 URLs of this site.
	 *
	 * @param string[] $urls URLs on this site's host.
	 */
	public static function submit( array $urls ): Result {
		$endpoint = (string) apply_filters( 'upgeoseo_indexnow_endpoint', self::ENDPOINT );
		$payload  = array(
			'host'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'key'         => Key::get(),
			'keyLocation' => Key::url(),
			'urlList'     => array_values( $urls ),
		);
		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout'    => 20,
				'headers'    => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'       => (string) wp_json_encode( $payload ),
				'user-agent' => 'UPGeoSEO/' . UPGEOSEO_VERSION . '; ' . home_url( '/' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new Result(
				0,
				/* translators: %s: the HTTP error message. */
				sprintf( __( 'No response from IndexNow: %s', 'upgeoseo' ), $response->get_error_message() ),
				'',
				count( $urls )
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		return new Result( $status, self::describe( $status ), (string) wp_remote_retrieve_body( $response ), count( $urls ) );
	}

	/**
	 * What an IndexNow status code means, for the log.
	 *
	 * @param int $status HTTP status code.
	 */
	public static function describe( int $status ): string {
		switch ( $status ) {
			case 200:
				return __( 'Submitted.', 'upgeoseo' );
			case 202:
				return __( 'Accepted. The search engines are still validating the key.', 'upgeoseo' );
			case 400:
				return __( 'Bad request: the submission was malformed.', 'upgeoseo' );
			case 403:
				return __( 'Key not valid: the key file could not be read or does not match.', 'upgeoseo' );
			case 422:
				return __( 'Rejected: the URLs do not belong to this site, or the key does not match.', 'upgeoseo' );
			case 429:
				return __( 'Too many requests: the plugin will retry later.', 'upgeoseo' );
			default:
				return $status >= 500
					/* translators: %d: HTTP status code. */
					? sprintf( __( 'IndexNow server error (HTTP %d): the plugin will retry later.', 'upgeoseo' ), $status )
					/* translators: %d: HTTP status code. */
					: sprintf( __( 'Unexpected answer (HTTP %d).', 'upgeoseo' ), $status );
		}
	}
}
