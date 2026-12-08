<?php
/**
 * The two CDNShark API calls the plugin makes.
 *
 * @package CDNShark_CDN
 */

defined( 'ABSPATH' ) || exit;

/**
 * CDNShark API client: token check and purge.
 */
class CDNShark_CDN_API {

	/** The API caps one purge request at this many URLs. */
	const MAX_URLS = 100;

	/**
	 * Which domains this token may purge: GET /api/purge/scope.
	 *
	 * @param string $token API token.
	 * @return array{ok: bool, status: int, domains?: string[], message: string}
	 */
	public static function scope( $token ) {
		$res = self::request( 'GET', '/api/purge/scope', $token );
		if ( $res['ok'] ) {
			$domains        = isset( $res['body']['domains'] ) && is_array( $res['body']['domains'] ) ? $res['body']['domains'] : array();
			$res['domains'] = array_values( array_filter( array_map( 'strval', $domains ) ) );
		}

		return $res;
	}

	/**
	 * Purge: {} = everything under the domain, {"urls": [...]} = exact URLs.
	 *
	 * @param string               $token  API token.
	 * @param string               $domain The CDNShark domain.
	 * @param array<string, mixed> $body   Request body.
	 * @return array{ok: bool, status: int, message: string}
	 */
	public static function purge( $token, $domain, array $body ) {
		return self::request( 'POST', '/api/domains/' . rawurlencode( $domain ) . '/purge', $token, $body );
	}

	/**
	 * Check the token and match it to this site; store the result.
	 *
	 * @return array{ok: bool, message: string, domain: string}
	 */
	public static function connect() {
		$token = CDNShark_CDN_Settings::token();
		if ( '' === $token ) {
			delete_option( CDNShark_CDN_Settings::CONNECTION );
			return array(
				'ok'      => false,
				'message' => '',
				'domain'  => '',
			);
		}

		$host   = CDNShark_CDN_Settings::site_host();
		$res    = self::scope( $token );
		$domain = '';

		if ( $res['ok'] ) {
			// The longest named domain this site's host is, or is under.
			foreach ( $res['domains'] as $d ) {
				$d = strtolower( $d );
				if ( ( $host === $d || substr( $host, -strlen( '.' . $d ) ) === '.' . $d ) && strlen( $d ) > strlen( $domain ) ) {
					$domain = $d;
				}
			}
			if ( '' !== $domain ) {
				/* translators: %s: domain name, e.g. example.com */
				$message = sprintf( __( 'Connected: this site is part of %s on CDNShark.', 'cdnshark-cdn' ), $domain );
			} elseif ( array() === $res['domains'] ) {
				$message = __( 'This token cannot purge any domain. In the CDNShark portal, edit the token and pick this site\'s domain.', 'cdnshark-cdn' );
			} else {
				$message = sprintf(
					/* translators: 1: this site's hostname, 2: list of domains */
					__( 'This token does not cover %1$s. It can purge: %2$s. Pick this site\'s domain on the token in the CDNShark portal.', 'cdnshark-cdn' ),
					$host,
					implode( ', ', $res['domains'] )
				);
			}
		} else {
			$message = $res['message'];
		}

		$result = array(
			'ok'         => '' !== $domain,
			'message'    => $message,
			'domain'     => $domain,
			'checked_at' => time(),
		);
		update_option( CDNShark_CDN_Settings::CONNECTION, $result, false );

		return $result;
	}

	/**
	 * One API call.
	 *
	 * @param string                    $method HTTP method.
	 * @param string                    $path   Path under the API URL.
	 * @param string                    $token  API token.
	 * @param array<string, mixed>|null $body   JSON body.
	 * @return array{ok: bool, status: int, body: array, message: string}
	 */
	private static function request( $method, $path, $token, $body = null ) {
		$args = array(
			'method'     => $method,
			'timeout'    => 20,
			'user-agent' => 'CDNShark-CDN-WordPress/' . CDNSHARK_CDN_VERSION,
			'headers'    => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( (object) $body );
		}

		$response = wp_remote_request( untrailingslashit( CDNSHARK_CDN_API_URL ) . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'body'    => array(),
				/* translators: %s: error from the HTTP library */
				'message' => sprintf( __( 'Could not reach CDNShark: %s', 'cdnshark-cdn' ), $response->get_error_message() ),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$json   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$json   = is_array( $json ) ? $json : array();
		$server = isset( $json['message'] ) ? (string) $json['message'] : '';

		if ( $status >= 200 && $status < 300 ) {
			return array(
				'ok'      => true,
				'status'  => $status,
				'body'    => $json,
				'message' => $server,
			);
		}

		switch ( $status ) {
			case 401:
				$message = __( 'CDNShark did not accept the token. It may have been revoked or expired: create a new one in the portal.', 'cdnshark-cdn' );
				break;
			case 403:
				/* translators: %s: reason from CDNShark */
				$message = sprintf( __( 'The token is not allowed to do this: %s', 'cdnshark-cdn' ), $server );
				break;
			case 429:
				$wait = (int) wp_remote_retrieve_header( $response, 'retry-after' );
				/* translators: %d: seconds */
				$message = sprintf( __( 'Too many purges at once. Try again in %d seconds.', 'cdnshark-cdn' ), max( 1, $wait ) );
				break;
			default:
				/* translators: 1: HTTP status code, 2: message from CDNShark */
				$message = trim( sprintf( __( 'CDNShark answered %1$d. %2$s', 'cdnshark-cdn' ), $status, $server ) );
		}

		return array(
			'ok'      => false,
			'status'  => $status,
			'body'    => $json,
			'message' => $message,
		);
	}
}
