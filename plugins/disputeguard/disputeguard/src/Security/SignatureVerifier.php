<?php
/**
 * Verifies X-DisputeGuard-Signature headers (connect-protocol.md §5).
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Security;

defined( 'ABSPATH' ) || exit;

/**
 * HMAC-SHA256 signature verification:
 *
 *     X-DisputeGuard-Signature: t={unix},v1={hex(hmac_sha256(secret, "{t}.{raw_body}"))}[,v1=…]
 *
 * Pure PHP (no WordPress dependencies) so it can be unit tested in isolation.
 */
final class SignatureVerifier {

	const HEADER            = 'X-DisputeGuard-Signature';
	const DEFAULT_TOLERANCE = 300;
	const SCHEME            = 'v1';

	/**
	 * Signing secret (whsec_…), used verbatim as the HMAC key.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Allowed clock skew in seconds.
	 *
	 * @var int
	 */
	private $tolerance;

	/**
	 * Constructor.
	 *
	 * @param string $secret    Signing secret.
	 * @param int    $tolerance Tolerance in seconds.
	 */
	public function __construct( string $secret, int $tolerance = self::DEFAULT_TOLERANCE ) {
		$this->secret    = $secret;
		$this->tolerance = $tolerance;
	}

	/**
	 * Verify a payload; throws on failure.
	 *
	 * @param string      $payload Raw request body, exactly as received.
	 * @param string|null $header  X-DisputeGuard-Signature header value.
	 * @param int|null    $now     Current unix time (injectable for tests).
	 *
	 * @throws InvalidSignature When the signature is missing, malformed, expired or does not match.
	 */
	public function verify( string $payload, ?string $header, ?int $now = null ): void {
		if ( '' === $this->secret ) {
			throw new InvalidSignature( InvalidSignature::NO_SECRET, 'No signing secret is configured.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- logged, never printed; the REST reply is a fixed message.
		}
		if ( null === $header || '' === trim( $header ) ) {
			throw new InvalidSignature( InvalidSignature::MISSING_HEADER, 'Missing signature header.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- logged, never printed; the REST reply is a fixed message.
		}

		$parsed = self::parse_header( $header );
		if ( null === $parsed['timestamp'] || empty( $parsed['signatures'] ) ) {
			throw new InvalidSignature( InvalidSignature::MALFORMED, 'Malformed signature header.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- logged, never printed; the REST reply is a fixed message.
		}

		$now = null === $now ? time() : $now;
		if ( abs( $now - $parsed['timestamp'] ) > $this->tolerance ) {
			throw new InvalidSignature( InvalidSignature::EXPIRED, 'Signature timestamp is outside the tolerance window.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- logged, never printed; the REST reply is a fixed message.
		}

		$expected = self::compute( $payload, $this->secret, $parsed['timestamp'] );
		$matched  = false;
		foreach ( $parsed['signatures'] as $candidate ) {
			// Check every candidate (no early exit) to keep timing uniform.
			if ( hash_equals( $expected, strtolower( $candidate ) ) ) {
				$matched = true;
			}
		}

		if ( ! $matched ) {
			throw new InvalidSignature( InvalidSignature::MISMATCH, 'No signature matches the payload.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- logged, never printed; the REST reply is a fixed message.
		}
	}

	/**
	 * Boolean convenience wrapper around verify().
	 *
	 * @param string      $payload Raw body.
	 * @param string|null $header  Signature header.
	 * @param int|null    $now     Current unix time.
	 */
	public function is_valid( string $payload, ?string $header, ?int $now = null ): bool {
		try {
			$this->verify( $payload, $header, $now );
			return true;
		} catch ( InvalidSignature $e ) {
			return false;
		}
	}

	/**
	 * Parse "t=…,v1=…,v1=…". Unknown schemes are ignored.
	 *
	 * @param string $header Header value.
	 * @return array{timestamp: int|null, signatures: string[]}
	 */
	public static function parse_header( string $header ): array {
		$timestamp  = null;
		$signatures = array();

		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			$key   = trim( $pair[0] );
			$value = trim( $pair[1] );

			if ( 't' === $key && null === $timestamp && ctype_digit( $value ) ) {
				$timestamp = (int) $value;
			} elseif ( self::SCHEME === $key && '' !== $value && ctype_xdigit( $value ) ) {
				$signatures[] = $value;
			}
		}

		return array(
			'timestamp'  => $timestamp,
			'signatures' => $signatures,
		);
	}

	/**
	 * Compute the hex signature for a payload.
	 *
	 * @param string $payload   Raw body.
	 * @param string $secret    Signing secret.
	 * @param int    $timestamp Unix timestamp.
	 */
	public static function compute( string $payload, string $secret, int $timestamp ): string {
		return hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
	}

	/**
	 * Build a complete header value (useful for tests and tooling).
	 *
	 * @param string $payload   Raw body.
	 * @param string $secret    Signing secret.
	 * @param int    $timestamp Unix timestamp.
	 */
	public static function sign( string $payload, string $secret, int $timestamp ): string {
		return 't=' . $timestamp . ',' . self::SCHEME . '=' . self::compute( $payload, $secret, $timestamp );
	}
}
