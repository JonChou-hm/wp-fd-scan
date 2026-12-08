<?php
/**
 * Secret redaction.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Removes secrets from anything about to be logged, displayed or returned.
 *
 * Encryption protects secrets at rest. This protects them everywhere else: log rows,
 * admin HTML, error messages, REST responses. Those are the places a credential
 * actually leaks from, because they are the places nobody thinks of as storage.
 *
 * Two layers, because either alone is insufficient:
 *
 * - **By key.** A context array entry whose key looks like a credential is masked
 *   whatever its value. Catches the common case of passing a whole request body.
 * - **By shape.** Free text is scanned for things that are recognisably secrets even
 *   when nobody labelled them: our own ciphertext envelopes, HTTP bearer tokens, and
 *   Salesforce session ids. Catches the case of a secret interpolated into a message.
 *
 * Everything written to the logs table goes through this. It is a backstop, not a
 * licence: code should not hand secrets to a logger in the first place.
 */
final class Redactor {

	/**
	 * Replacement written in place of a secret.
	 */
	public const MASK = '[redacted]';

	/**
	 * Context keys whose values are always masked, compared case insensitively.
	 */
	private const SENSITIVE_KEYS = array(
		'client_secret',
		'access_token',
		'refresh_token',
		'authorization',
		'password',
		'passwd',
		'secret',
		'token',
		'code_verifier',
		'code_challenge',
		'assertion',
		'session_id',
		'api_key',
		'private_key',
		'signature',
	);

	/**
	 * Whether a context key names something that must never be stored.
	 *
	 * Matches on substring, so `sf_access_token` and `oauth_client_secret` are caught
	 * as well as the bare names.
	 *
	 * @param string $key Context key.
	 * @return bool
	 */
	public static function is_sensitive( string $key ): bool {
		$normalised = strtolower( $key );

		foreach ( self::SENSITIVE_KEYS as $sensitive ) {
			if ( false !== strpos( $normalised, $sensitive ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Mask sensitive values in a context array, recursively.
	 *
	 * @param array<array-key, mixed> $context Structured metadata.
	 * @return array<array-key, mixed>
	 */
	public static function redact( array $context ): array {
		$clean = array();

		foreach ( $context as $key => $value ) {
			if ( is_string( $key ) && self::is_sensitive( $key ) ) {
				$clean[ $key ] = self::MASK;
				continue;
			}

			if ( is_array( $value ) ) {
				$clean[ $key ] = self::redact( $value );
				continue;
			}

			$clean[ $key ] = is_string( $value ) ? self::redact_text( $value ) : $value;
		}

		return $clean;
	}

	/**
	 * Mask anything secret-shaped in free text.
	 *
	 * @param string $text Text that may contain a secret.
	 * @return string
	 */
	public static function redact_text( string $text ): string {
		$patterns = array(
			// Our own ciphertext envelopes, in either format version.
			'/\blbsf[0-9]+:[A-Za-z0-9+\/=:]+/',
			// HTTP bearer tokens.
			'/\bBearer\s+[A-Za-z0-9._\-!]+/i',
			// Salesforce session ids, which carry an exclamation mark mid-token.
			'/\b00[A-Za-z0-9]{13,16}![A-Za-z0-9._\-]+/',
		);

		$redacted = preg_replace( $patterns, self::MASK, $text );

		return is_string( $redacted ) ? $redacted : $text;
	}
}
