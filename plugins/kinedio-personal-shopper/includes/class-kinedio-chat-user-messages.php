<?php
/**
 * Error messages shown in chat (plain language, no technical jargon).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Chat_User_Messages
 */
class Kinedio_Chat_User_Messages {

	/**
	 * Stale page session or invalid request (nonce).
	 *
	 * @return string
	 */
	public static function nonce_invalid() {
		return __( 'This page has been open for too long or the session is no longer valid. Please reload the page and try again.', 'kinedio-personal-shopper' );
	}

	/**
	 * Empty message submitted.
	 *
	 * @return string
	 */
	public static function empty_message() {
		return __( 'Please write a message before sending.', 'kinedio-personal-shopper' );
	}

	/**
	 * Rate limit: too many requests in the time window.
	 *
	 * @param int $retry_after Suggested seconds before retrying.
	 * @return string
	 */
	public static function rate_limited( $retry_after ) {
		$n = max( 1, (int) $retry_after );
		if ( 1 === $n ) {
			return sprintf(
				/* translators: %d: seconds (1) */
				__( 'You have sent too many requests in a short time. Try again in %d second.', 'kinedio-personal-shopper' ),
				$n
			);
		}
		return sprintf(
			/* translators: %d: seconds */
			__( 'You have sent too many requests in a short time. Try again in %d seconds.', 'kinedio-personal-shopper' ),
			$n
		);
	}

	/**
	 * Message to show in chat for a turn WP_Error (server log stays technical).
	 *
	 * @param \WP_Error $error Error.
	 * @return string
	 */
	public static function for_wp_error( WP_Error $error ) {
		$code = (string) $error->get_error_code();
		$raw  = trim( (string) $error->get_error_message() );

		$friendly = self::map_code_to_message( $code, $raw, $error );

		/**
		 * Chat error message shown to the user (after mapping).
		 * Return plain text only; HTML is not supported.
		 *
		 * @param string    $friendly Already-mapped message.
		 * @param string    $code     WP_Error code.
		 * @param string    $raw      Original message (may be technical).
		 * @param \WP_Error $error    Full error.
		 */
		return sanitize_text_field( (string) apply_filters( 'kinedio_chat_user_error_message', $friendly, $code, $raw, $error ) );
	}

	/**
	 * Pick the message based on the internal error code.
	 *
	 * @param string    $code Error code.
	 * @param string    $raw  Original message (used for sub-cases).
	 * @param \WP_Error $error Full error.
	 * @return string
	 */
	private static function map_code_to_message( $code, $raw, WP_Error $error ) {
		switch ( $code ) {
			case 'kinedio_no_key':
				return __( 'The assistant is not properly configured on this store at the moment. Please try again later or contact us for support.', 'kinedio-personal-shopper' );

			case 'kinedio_json_encode':
				return __( 'We could not send the request. Please reload the page and try again.', 'kinedio-personal-shopper' );

			case 'kinedio_api':
				return self::friendly_api_failure( $raw );

			case 'kinedio_invalid':
				return __( 'The service response could not be parsed. Please try again in a moment.', 'kinedio-personal-shopper' );

			case 'kinedio_turn_time_exhausted':
			case 'kinedio_http_timeout':
				return __( 'This request is taking too long on this server. Try a shorter question or try again shortly.', 'kinedio-personal-shopper' );

			case 'http_request_failed':
				if ( Kinedio_Turn_Time_Budget::is_timeout_error( $error ) ) {
					return __( 'The assistant service did not respond in time. Please try again with a shorter question.', 'kinedio-personal-shopper' );
				}
				break;

			case 'kinedio_no_tool':
			case 'kinedio_unknown_tool':
				return __( 'A requested function is not available. Try rephrasing your question or try again soon.', 'kinedio-personal-shopper' );

			case 'kinedio_tool_exception':
				return __( 'Something went wrong while processing the operation. Please try again; if it continues, reload the page.', 'kinedio-personal-shopper' );

			default:
				return __( 'We could not complete the request. Please try again in a moment.', 'kinedio-personal-shopper' );
		}
	}

	/**
	 * Human-friendly message starting from the API error text (rate limit, billing, overload).
	 *
	 * @param string $raw API message or fallback.
	 * @return string
	 */
	private static function friendly_api_failure( $raw ) {
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $raw, 'UTF-8' ) : strtolower( $raw );

		if ( false !== strpos( $lower, 'rate_limit' ) || false !== strpos( $lower, '429' ) ) {
			return __( 'The service is temporarily overloaded. Please wait a few minutes and try again.', 'kinedio-personal-shopper' );
		}

		if ( false !== strpos( $lower, 'credit' ) || false !== strpos( $lower, 'billing' ) || false !== strpos( $lower, 'payment' ) ) {
			return __( 'The assistance service is not available at the moment. Please contact the store if the problem persists.', 'kinedio-personal-shopper' );
		}

		if ( false !== strpos( $lower, 'overloaded' ) || false !== strpos( $lower, 'try again' ) ) {
			return __( 'The service is busy. Please try again in a few seconds.', 'kinedio-personal-shopper' );
		}

		return __( 'We could not get a reply from the assistant. Please try again; if the problem persists, reload the page.', 'kinedio-personal-shopper' );
	}
}
