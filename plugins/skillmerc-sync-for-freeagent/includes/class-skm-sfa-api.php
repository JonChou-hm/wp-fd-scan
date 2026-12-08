<?php
/**
 * FreeAgent API v2 client.
 *
 * @package SKM_SFA
 */

defined( 'ABSPATH' ) || exit;

/**
 * JSON requests with the bearer token.
 */
class SKM_SFA_API {

	/**
	 * Send a request.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path starting with a slash, or a full FreeAgent API URL returned by the API.
	 * @param array|null $body   JSON body.
	 * @param array      $query  Query args.
	 * @return array|WP_Error Decoded body. WP_Error data: status, retry, body.
	 */
	public static function request( $method, $path, $body = null, $query = array() ) {
		$base = SKM_SFA_OAuth::base();
		if ( 0 === strpos( $path, 'https://' ) ) {
			if ( 0 !== strpos( $path, $base . '/' ) ) {
				// Never send the token to a host other than the selected FreeAgent API.
				return new WP_Error( 'skm_sfa_url', 'Refused to call a URL outside the FreeAgent API.', array( 'retry' => false ) );
			}
			$url = $path;
		} else {
			$url = $base . $path;
		}
		$short = substr( $url, strlen( $base ) );
		if ( ! empty( $query ) ) {
			$url = add_query_arg( array_map( 'rawurlencode', $query ), $url );
		}
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$token = SKM_SFA_OAuth::access_token( $attempt > 0 );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$args = array(
				'method'     => $method,
				'timeout'    => 30,
				'user-agent' => 'skillmerc-sync-for-freeagent/' . SKM_SFA_VERSION,
				'headers'    => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
				),
			);
			if ( null !== $body ) {
				$args['body'] = wp_json_encode( $body );
			}
			$res = wp_remote_request( $url, $args );
			if ( is_wp_error( $res ) ) {
				SKM_SFA_Logger::log( $method . ' ' . $short . ' failed: ' . $res->get_error_message(), 'error' );
				return new WP_Error( 'skm_sfa_http', $res->get_error_message(), array( 'retry' => true ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 401 === $code && 0 === $attempt ) {
				continue;
			}
			$data = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( $code >= 200 && $code < 300 ) {
				SKM_SFA_Logger::log( $method . ' ' . $short . ' returned HTTP ' . $code, 'debug' );
				return is_array( $data ) ? $data : array();
			}
			$message = self::error_message( $data, $code );
			SKM_SFA_Logger::log( $method . ' ' . $short . ' returned HTTP ' . $code . ': ' . $message, 'error' );
			return new WP_Error(
				'skm_sfa_api',
				$message,
				array(
					'status' => $code,
					'retry'  => 408 === $code || 429 === $code || $code >= 500,
					'body'   => $data,
				)
			);
		}
		return new WP_Error( 'skm_sfa_auth', 'FreeAgent rejected the access token.', array( 'retry' => true ) );
	}

	/**
	 * Readable message from a FreeAgent error body. Seen shapes:
	 * {"errors":[{"message":".."}]}, {"errors":{"error":{"message":".."}}}, {"error":".."}.
	 *
	 * @param mixed $data Decoded body.
	 * @param int   $code HTTP status.
	 * @return string
	 */
	public static function error_message( $data, $code ) {
		$parts = array();
		if ( is_array( $data ) && isset( $data['errors'] ) && is_array( $data['errors'] ) ) {
			$list = isset( $data['errors']['error'] ) ? array( $data['errors']['error'] ) : $data['errors'];
			foreach ( $list as $err ) {
				if ( is_array( $err ) && isset( $err['message'] ) && is_string( $err['message'] ) ) {
					$parts[] = $err['message'];
				} elseif ( is_string( $err ) ) {
					$parts[] = $err;
				}
			}
		} elseif ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) {
			$parts[] = $data['error'];
		}
		return $parts ? implode( '; ', array_slice( $parts, 0, 5 ) ) : 'HTTP ' . $code;
	}
}
