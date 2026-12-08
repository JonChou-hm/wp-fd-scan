<?php
/**
 * Encryption failure.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a secret cannot be encrypted or decrypted.
 *
 * This exception never crosses a pipeline boundary. Callers at a boundary, which in
 * practice means the repositories in {@see \OddevenLeadRouting\Data}, catch it and return a
 * failed {@see \OddevenLeadRouting\Support\Result} instead.
 *
 * Every failure here is loud on purpose. A decryption failure is not a corrupt row:
 * it is what a changed, missing or mistyped `LBSF_ENCRYPTION_KEY` looks like, and
 * returning an empty string would let that pass for "this connection has no secret".
 *
 * The messages never contain key material. A key fingerprint is a truncated hash and
 * is safe to show; it is the only thing that makes "wrong key" diagnosable.
 */
final class EncryptionException extends RuntimeException {

	/**
	 * Machine readable reason, for callers that branch on it.
	 *
	 * @var string
	 */
	private $reason;

	/**
	 * Constructor.
	 *
	 * @param string $reason  Machine readable reason.
	 * @param string $message Human readable message.
	 */
	private function __construct( string $reason, string $message ) {
		parent::__construct( $message );

		$this->reason = $reason;
	}

	/**
	 * Machine readable reason.
	 *
	 * @return string
	 */
	public function get_reason(): string {
		return $this->reason;
	}

	/**
	 * No usable key material is available.
	 *
	 * @return self
	 */
	public static function no_key_material(): self {
		return new self(
			'no_key_material',
			'No key material available: define LBSF_ENCRYPTION_KEY in wp-config.php.'
		);
	}

	/**
	 * The configured key is present but not a base64 encoded 32 byte key.
	 *
	 * @param string $detail What is wrong with it.
	 * @return self
	 */
	public static function malformed_key( string $detail ): self {
		return new self(
			'malformed_key',
			'LBSF_ENCRYPTION_KEY is not a valid key: ' . $detail . '. Generate one with: wp oddeven-lead-routing key:generate'
		);
	}

	/**
	 * The sodium extension is missing.
	 *
	 * @return self
	 */
	public static function sodium_unavailable(): self {
		return new self(
			'sodium_unavailable',
			'The PHP sodium extension is required to store Salesforce credentials.'
		);
	}

	/**
	 * The stored envelope is not in a format this plugin wrote.
	 *
	 * @return self
	 */
	public static function malformed_envelope(): self {
		return new self(
			'malformed_envelope',
			'Stored ciphertext is malformed or was written by another plugin version.'
		);
	}

	/**
	 * A passphrase too short for stretching to mean anything.
	 *
	 * @return self
	 */
	public static function portable_passphrase_too_short(): self {
		return new self(
			'portable_passphrase_too_short',
			'A passphrase for a portable export must be at least 12 characters. Below that, stretching it is decoration.'
		);
	}

	/**
	 * A portable envelope that is not in the format seal() writes.
	 *
	 * @return self
	 */
	public static function portable_envelope_malformed(): self {
		return new self(
			'portable_envelope_malformed',
			'A sealed secret in this file is malformed or was written by another plugin version.'
		);
	}

	/**
	 * A portable envelope that would not open.
	 *
	 * Reported as one reason whether the passphrase was wrong or the file was altered.
	 * Distinguishing them tells whoever is guessing which half they got right.
	 *
	 * @return self
	 */
	public static function portable_open_failed(): self {
		return new self(
			'portable_open_failed',
			'A sealed secret could not be opened: the passphrase is wrong, or the file has been altered.'
		);
	}

	/**
	 * Argon2id refused the parameters it was handed.
	 *
	 * @return self
	 */
	public static function portable_derive_failed(): self {
		return new self(
			'portable_derive_failed',
			'A key could not be derived from the passphrase. The sodium extension refused the cost parameters in the file.'
		);
	}

	/**
	 * The envelope was written with a different key.
	 *
	 * Both fingerprints are truncated hashes, not key material, so naming them is
	 * safe and is what turns an unexplainable failure into a solvable one.
	 *
	 * @param string $expected Fingerprint the envelope carries.
	 * @param string $actual   Fingerprint of the key currently configured.
	 * @return self
	 */
	public static function key_mismatch( string $expected, string $actual ): self {
		// Constrained to hex before interpolation. Both values are read back from the
		// database, and a message is not the place to trust a stored string.
		$expected = (string) preg_replace( '/[^a-f0-9]/', '', strtolower( $expected ) );
		$actual   = (string) preg_replace( '/[^a-f0-9]/', '', strtolower( $actual ) );

		return new self(
			'key_mismatch',
			sprintf(
				'Stored ciphertext was encrypted with key %1$s, but the configured key is %2$s. Restore the previous LBSF_ENCRYPTION_KEY, or re-key with: wp oddeven-lead-routing key:rotate --old-key=<base64>',
				$expected,
				$actual
			)
		);
	}

	/**
	 * The envelope failed its authentication check.
	 *
	 * @return self
	 */
	public static function authentication_failed(): self {
		return new self(
			'authentication_failed',
			'Stored ciphertext failed authentication: it was modified, or the key has changed.'
		);
	}
}
