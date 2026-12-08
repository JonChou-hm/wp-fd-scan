<?php
/** Privacy-preserving, actionable publishing diagnostics. @package IaraNativeAISocialMediaAutoPoster */
namespace IaraNativeAISocialMediaAutoPoster\Support;

use Throwable;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Diagnostics {
	/** Translate a caught exception to an intentionally non-sensitive message. */
	public static function failure( Throwable $error ) {
		if ( $error instanceof RemoteException ) {
			if ( $error->is_uncertain() ) {
				return __( 'Publication outcome uncertain: the destination may have accepted the request. Check the network before manually requeuing.', 'iara-native-ai-social-media-auto-poster' );
			}
			$code = (int) $error->getCode();
			if ( 429 === $code ) {
				return __( 'Network rate limit (HTTP 429); waiting for the Retry-After interval when provided.', 'iara-native-ai-social-media-auto-poster' );
			}
			if ( 401 === $code || 403 === $code ) {
				return __( 'Network authorization or permissions rejected the request. Review the connection.', 'iara-native-ai-social-media-auto-poster' );
			}
			if ( $code >= 400 && $code < 500 ) {
				return sprintf( /* translators: %d: HTTP status code. */ __( 'The network rejected the request (HTTP %d). Check media, destination and platform requirements.', 'iara-native-ai-social-media-auto-poster' ), $code );
			}
			return __( 'A network or media-processing request failed. Check the connection and retry policy.', 'iara-native-ai-social-media-auto-poster' );
		}
		return __( 'Publishing could not finish. Check the selected network, post requirements and connection.', 'iara-native-ai-social-media-auto-poster' );
	}

	/** Protect older, potentially unfiltered queue messages at display time. */
	public static function stored( $message ) {
		$message = (string) $message;
		if ( preg_match( '~(bearer\s+|access[_-]?token|api[_-]?key|client[_-]?secret|password|oauth|eyJ[A-Za-z0-9_-]{15,}|AIza[A-Za-z0-9_-]+|https?://[^\s]+[?&])~i', $message ) ) {
			return __( 'An earlier error was suppressed to protect connection details. Review the network configuration.', 'iara-native-ai-social-media-auto-poster' );
		}
		return sanitize_text_field( function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 300 ) : substr( $message, 0, 300 ) );
	}
}
