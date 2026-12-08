<?php
/**
 * HTTP helper using the WordPress HTTP API.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Support;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Http {
	/**
	 * Execute a safe outbound request.
	 *
	 * @param string $method HTTP method.
	 * @param string $url    URL.
	 * @param array  $args   WordPress HTTP API arguments.
	 * @return array
	 * @throws RemoteException On remote failures.
	 */
	public static function request( $method, $url, $args = array() ) {
		ExecutionBudget::require_time( 3 );
		// This private flag is not forwarded to the WordPress HTTP transport.
		$publication_request = ! empty( $args['inaismap_publication_request'] );
		unset( $args['inaismap_publication_request'] );
		$args = wp_parse_args(
			$args,
			array(
				'method'      => strtoupper( $method ),
				'timeout'     => 25,
				'redirection' => 3,
				'headers'     => array(),
				'user-agent'  => 'Iara-Native-AI-Social-Media-Auto-Poster/' . INAISMAP_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
			)
		);

		$response = wp_safe_remote_request( $url, $args );
		if ( $response instanceof WP_Error ) {
			throw new RemoteException( 'Network transport failed.', 0, ! $publication_request, 0, $publication_request ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$body    = (string) wp_remote_retrieve_body( $response );
		$decoded = json_decode( $body, true );
		$data    = is_array( $decoded ) ? $decoded : array( 'raw' => $body );

		if ( $code < 200 || $code >= 300 ) {
			$message     = self::extract_error( $data );
			$retryable   = self::is_retryable_error( $code, $data, $message );
			$retry_after = self::retry_after_seconds( wp_remote_retrieve_headers( $response ) );
			throw new RemoteException( $message ? $message : sprintf( 'HTTP %d', $code ), $code, $retryable, $retry_after, $publication_request && ( 408 === $code || $code >= 500 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		return array(
			'code'    => $code,
			'body'    => $data,
			'headers' => wp_remote_retrieve_headers( $response ),
		);
	}

	/**
	 * Decide whether a remote failure is safe to retry later.
	 *
	 * The HTTP status alone is not enough for social APIs. Meta, for example,
	 * can return HTTP 400 while a freshly-created media container is still being
	 * processed. Treat only well-known transient signals as retryable so genuine
	 * validation/authentication errors still fail fast.
	 *
	 * @param int    $code    HTTP response code.
	 * @param array  $data    Decoded response body.
	 * @param string $message Extracted error message.
	 * @return bool
	 */
	private static function is_retryable_error( $code, $data, $message ) {
		if ( 408 === $code || 425 === $code || 429 === $code || $code >= 500 ) {
			return true;
		}

		$error = isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();
		if ( ! empty( $error['is_transient'] ) && false !== filter_var( $error['is_transient'], FILTER_VALIDATE_BOOLEAN ) ) {
			return true;
		}

		$error_code = isset( $error['code'] ) ? (int) $error['code'] : 0;
		$subcode    = isset( $error['error_subcode'] ) ? (int) $error['error_subcode'] : 0;

		if ( in_array( $error_code, array( 1, 2, 4, 17, 32, 341, 613, 9007 ), true ) || 2207027 === $subcode ) {
			return true;
		}

		$normalized = strtolower( trim( (string) $message ) );
		if ( '' === $normalized ) {
			return false;
		}

		$transient_phrases = array(
			'media id is not available',
			'media is not ready',
			'not ready for publishing',
			'please wait a moment',
			'temporarily unavailable',
			'temporary error',
			'try again later',
			'please try again',
			'request timed out',
			'connection timed out',
			'too many requests',
			'rate limit',
			'service unavailable',
		);
		foreach ( $transient_phrases as $phrase ) {
			if ( false !== strpos( $normalized, $phrase ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Read Retry-After when a provider supplies one.
	 *
	 * @param mixed $headers WordPress response headers.
	 * @return int Delay in seconds, or 0 when unavailable.
	 */
	private static function retry_after_seconds( $headers ) {
		$value = '';
		if ( is_array( $headers ) ) {
			foreach ( $headers as $key => $header_value ) {
				if ( 0 === strcasecmp( (string) $key, 'retry-after' ) ) {
					$value = is_scalar( $header_value ) ? trim( (string) $header_value ) : '';
					break;
				}
			}
		} elseif ( is_object( $headers ) && method_exists( $headers, 'offsetGet' ) ) {
			$header_value = $headers->offsetGet( 'retry-after' );
			$value        = is_scalar( $header_value ) ? trim( (string) $header_value ) : '';
		}

		if ( '' === $value ) {
			return 0;
		}
		if ( ctype_digit( $value ) ) {
			return max( 0, min( 7 * DAY_IN_SECONDS, (int) $value ) );
		}

		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return 0;
		}
		return max( 0, min( 7 * DAY_IN_SECONDS, $timestamp - time() ) );
	}

	/**
	 * Extract a useful error string from common API response shapes.
	 *
	 * @param array $data Decoded response.
	 * @return string
	 */
	private static function extract_error( $data ) {
		if ( isset( $data['error']['message'] ) ) {
			return sanitize_text_field( (string) $data['error']['message'] );
		}
		if ( ! empty( $data['error'] ) && is_string( $data['error'] ) ) {
			return sanitize_text_field( $data['error'] );
		}
		if ( ! empty( $data['detail'] ) && is_string( $data['detail'] ) ) {
			return sanitize_text_field( $data['detail'] );
		}
		if ( isset( $data['message'] ) ) {
			return sanitize_text_field( (string) $data['message'] );
		}
		if ( isset( $data['error_description'] ) ) {
			return sanitize_text_field( (string) $data['error_description'] );
		}
		if ( ! empty( $data['errors'][0] ) && is_array( $data['errors'][0] ) ) {
			$error = $data['errors'][0];
			return sanitize_text_field( (string) ( isset( $error['detail'] ) ? $error['detail'] : ( isset( $error['message'] ) ? $error['message'] : ( isset( $error['title'] ) ? $error['title'] : '' ) ) ) );
		}
		if ( ! empty( $data['title'] ) && is_string( $data['title'] ) ) {
			return sanitize_text_field( $data['title'] );
		}
		return '';
	}
}
