<?php
/**
 * Retryable and terminal failure classification.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Queue;

use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a failed delivery is worth trying again.
 *
 * The distinction is the difference between a queue that recovers from an outage and
 * one that hammers Salesforce with a payload it will never accept. A missing required
 * field will be missing on the fifth attempt too; a 503 will not.
 *
 * **Unknown failures are retried, not dead-lettered.** Attempts are bounded at five,
 * so the cost of retrying something hopeless is four wasted calls over fifteen hours,
 * while the cost of dead-lettering something transient is a lead that needed a human
 * to notice it. Given that asymmetry, the benefit of the doubt goes to the lead.
 */
final class ErrorClassifier {

	/**
	 * Worth trying again.
	 */
	public const RETRYABLE = 'retryable';

	/**
	 * Will fail identically forever. Dead-letter it and surface the reason.
	 */
	public const TERMINAL = 'terminal';

	/**
	 * Salesforce error codes that describe a temporary condition.
	 */
	private const RETRYABLE_SF_CODES = array(
		'REQUEST_LIMIT_EXCEEDED',
		'SERVER_UNAVAILABLE',
		'UNABLE_TO_LOCK_ROW',
		'QUERY_TIMEOUT',
		'INVALID_SESSION_ID',
		'OPERATION_TOO_LARGE',
	);

	/**
	 * Our own error codes that no retry can fix.
	 *
	 * All of these are configuration: retrying a feed with no connection produces the
	 * same missing connection, and only an administrator can change that.
	 */
	private const TERMINAL_CODES = array(
		'feed_misconfigured',
		'connection_missing',
		'connection_incomplete',
		'auth_flow_unsupported',
		'connection_web_to_lead_only',
		'auth_invalid_client',
		'auth_flow_not_enabled',
		'payload_empty',
		'payload_not_encodable',
		'invalid_url',
		'decrypt_failed',
		'key_mismatch',
		'malformed_envelope',
		'authentication_failed',
		'web_to_lead_required_field_missing',
	);

	/**
	 * Classify a failed Result.
	 *
	 * @param Result $failure Failed delivery result.
	 * @return string One of the class constants.
	 */
	public static function classify( Result $failure ): string {
		if ( $failure->is_ok() ) {
			return self::TERMINAL;
		}

		$code    = $failure->get_error_code();
		$context = $failure->get_context();

		if ( in_array( $code, self::TERMINAL_CODES, true ) ) {
			return self::TERMINAL;
		}

		// A request that never completed. The far end may simply be slow or briefly
		// unreachable, which is the definition of worth trying again.
		if ( 'http_transport_error' === $code ) {
			return self::RETRYABLE;
		}

		$sf_code = isset( $context['sf_error_code'] ) && is_string( $context['sf_error_code'] )
			? strtoupper( $context['sf_error_code'] )
			: '';

		if ( '' !== $sf_code ) {
			return in_array( $sf_code, self::RETRYABLE_SF_CODES, true ) ? self::RETRYABLE : self::TERMINAL;
		}

		$status = isset( $context['status'] ) && is_numeric( $context['status'] ) ? (int) $context['status'] : 0;

		if ( 429 === $status || $status >= 500 ) {
			return self::RETRYABLE;
		}

		// 401 without a Salesforce error code: the token was rejected. Refreshing it
		// is exactly what the next attempt does.
		if ( 401 === $status ) {
			return self::RETRYABLE;
		}

		if ( $status >= 400 ) {
			return self::TERMINAL;
		}

		return self::RETRYABLE;
	}

	/**
	 * Whether the failure should be retried.
	 *
	 * @param Result $failure Failed delivery result.
	 * @return bool
	 */
	public static function is_retryable( Result $failure ): bool {
		return self::RETRYABLE === self::classify( $failure );
	}

	/**
	 * Seconds Salesforce asked us to wait, if it did.
	 *
	 * @param Result $failure Failed delivery result.
	 * @return int|null
	 */
	public static function retry_after( Result $failure ): ?int {
		$context = $failure->get_context();
		$value   = $context['retry_after'] ?? null;

		return is_numeric( $value ) && (int) $value > 0 ? (int) $value : null;
	}

	/**
	 * Our own error codes that mean the connection itself is broken.
	 *
	 * Narrower than TERMINAL_CODES on purpose. A record Salesforce rejects for a bad
	 * picklist value is a mapping fault and says nothing about the credentials; these
	 * three say the credentials themselves will not authenticate until somebody acts.
	 *
	 * Encryption faults are deliberately absent. They fail every connection at once
	 * and the Dashboard reports the key directly, so attributing them to one
	 * connection would send the reader to test an org that is answering fine.
	 */
	private const CONNECTION_BROKEN_CODES = array(
		'reauthorization_required',
		'auth_invalid_client',
		'auth_flow_not_enabled',
	);

	/**
	 * Whether the failure means the connection needs an administrator.
	 *
	 * Distinct from invalidates_token(): a rejected access token is routine and the
	 * next attempt mints another, whereas these survive any number of attempts. This
	 * is what lets the Dashboard say a connection is broken rather than only counting
	 * the submissions it lost.
	 *
	 * @param Result $failure Failed delivery result.
	 * @return bool
	 */
	public static function breaks_connection( Result $failure ): bool {
		return in_array( $failure->get_error_code(), self::CONNECTION_BROKEN_CODES, true );
	}

	/**
	 * Whether the failure means the stored access token should be discarded.
	 *
	 * @param Result $failure Failed delivery result.
	 * @return bool
	 */
	public static function invalidates_token( Result $failure ): bool {
		$context = $failure->get_context();
		$status  = isset( $context['status'] ) && is_numeric( $context['status'] ) ? (int) $context['status'] : 0;
		$sf_code = isset( $context['sf_error_code'] ) && is_string( $context['sf_error_code'] )
			? strtoupper( $context['sf_error_code'] )
			: '';

		return 401 === $status || 'INVALID_SESSION_ID' === $sf_code;
	}
}
