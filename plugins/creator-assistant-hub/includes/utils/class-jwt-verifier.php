<?php
/**
 * Generic RS256/RS384/RS512 JWT verification, no external library — mirrors the
 * decode logic of a reference class the user provided (from an unrelated
 * Altervista-based project), stripped of that project's specifics. Knows nothing
 * about "authorized services": the caller supplies the public key to check against,
 * so this stays reusable by any future JWT-protected endpoint.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

/**
 * Stateless RS256/RS384/RS512 JWT verification helper.
 */
final class Jwt_Verifier {

	private const OPENSSL_ALGO_MAP = array(
		'RS256' => OPENSSL_ALGO_SHA256,
		'RS384' => OPENSSL_ALGO_SHA384,
		'RS512' => OPENSSL_ALGO_SHA512,
	);

	/** Maximum allowed token lifetime (exp - iat), in seconds. Limits the replay window. */
	private const MAX_LIFETIME_SECONDS = 300;

	/**
	 * Reads the "iss" claim without verifying the signature. Used to pick which
	 * public key to verify against, before the actual cryptographic check.
	 *
	 * @param string $token The raw JWT (header.payload.signature).
	 *
	 * @return string|null The issuer, or null if the token is malformed.
	 */
	public static function peek_issuer( string $token ): ?string {
		$parts = explode( '.', $token );

		if ( 3 !== count( $parts ) ) {
			return null;
		}

		$payload = self::base64url_decode_json( $parts[1] );

		return is_array( $payload ) ? ( $payload['iss'] ?? null ) : null;
	}

	/**
	 * Verifies signature and claims. Returns the decoded payload on success, or
	 * null on any failure (malformed token, wrong key, expired, wrong iss/aud,
	 * lifetime too long).
	 *
	 * @param string $token              The raw JWT (header.payload.signature).
	 * @param string $public_key_pem     PEM-encoded public key to verify the signature against.
	 * @param string $expected_issuer    The "iss" claim the token must carry.
	 * @param string $expected_audience  The "aud" claim the token must carry.
	 * @param string $algorithm          One of RS256, RS384, RS512.
	 *
	 * @return array|null The decoded payload, or null on any verification failure.
	 */
	public static function verify( string $token, string $public_key_pem, string $expected_issuer, string $expected_audience, string $algorithm = 'RS256' ): ?array {
		if ( ! array_key_exists( $algorithm, self::OPENSSL_ALGO_MAP ) ) {
			return null;
		}

		$key = openssl_pkey_get_public( $public_key_pem );

		if ( false === $key ) {
			return null;
		}

		$parts = explode( '.', $token );

		if ( 3 !== count( $parts ) ) {
			return null;
		}

		list( $header_b64, $payload_b64, $signature_b64 ) = $parts;

		$header = self::base64url_decode_json( $header_b64 );

		if ( ! $header || ( $header['alg'] ?? '' ) !== $algorithm ) {
			return null;
		}

		$signature = self::base64url_decode( $signature_b64 );

		if ( '' === $signature ) {
			return null;
		}

		$result = openssl_verify( $header_b64 . '.' . $payload_b64, $signature, $key, self::OPENSSL_ALGO_MAP[ $algorithm ] );

		if ( 1 !== $result ) {
			return null;
		}

		$payload = self::base64url_decode_json( $payload_b64 );

		if ( ! $payload ) {
			return null;
		}

		if ( ! isset( $payload['iat'] ) || $payload['iat'] > time() ) {
			return null;
		}

		if ( ! isset( $payload['exp'] ) || $payload['exp'] <= time() ) {
			return null;
		}

		if ( $payload['exp'] - $payload['iat'] > self::MAX_LIFETIME_SECONDS ) {
			return null;
		}

		if ( ( $payload['iss'] ?? '' ) !== $expected_issuer ) {
			return null;
		}

		if ( ( $payload['aud'] ?? '' ) !== $expected_audience ) {
			return null;
		}

		return $payload;
	}

	/**
	 * Decodes a base64url-encoded string (JWT segments use base64url, not
	 * plain base64).
	 *
	 * @param string $data The base64url-encoded input.
	 *
	 * @return string The decoded bytes, or an empty string if decoding failed.
	 */
	private static function base64url_decode( string $data ): string {
		$remainder = strlen( $data ) % 4;

		if ( $remainder ) {
			$data .= str_repeat( '=', 4 - $remainder );
		}

		$decoded = base64_decode( strtr( $data, '-_', '+/' ), true );

		return false !== $decoded ? $decoded : '';
	}

	/**
	 * Decodes a base64url-encoded JSON object (a JWT header or payload segment).
	 *
	 * @param string $data The base64url-encoded JSON input.
	 *
	 * @return array|null The decoded associative array, or null if decoding failed.
	 */
	private static function base64url_decode_json( string $data ): ?array {
		$decoded = self::base64url_decode( $data );

		if ( '' === $decoded ) {
			return null;
		}

		$result = json_decode( $decoded, true );

		return is_array( $result ) ? $result : null;
	}
}
