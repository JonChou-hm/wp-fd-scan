<?php
/**
 * Contract for secret encryption at rest.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts secrets stored in the database.
 *
 * Everything written to a `*_enc` column passes through this interface: client
 * secrets, access tokens, refresh tokens and, when payload logging is explicitly
 * enabled, submission payloads.
 *
 * Implementations use authenticated encryption. Failures are exceptional rather
 * than a return value, so callers at a layer boundary catch
 * {@see \OddevenLeadRouting\Security\EncryptionException} and convert it into a failed
 * {@see \OddevenLeadRouting\Support\Result}.
 */
interface EncryptionInterface {

	/**
	 * Encrypt a plaintext secret for storage.
	 *
	 * @param string $plaintext Value to protect. May be an empty string.
	 * @return string Self describing, versioned ciphertext envelope, safe for a
	 *                TEXT column.
	 *
	 * @throws \OddevenLeadRouting\Security\EncryptionException If no key material is
	 *                                                  available or the sodium
	 *                                                  extension is missing.
	 */
	public function encrypt( string $plaintext ): string;

	/**
	 * Decrypt a stored ciphertext envelope.
	 *
	 * @param string $ciphertext Envelope previously produced by encrypt().
	 * @return string The original plaintext.
	 *
	 * @throws \OddevenLeadRouting\Security\EncryptionException If the envelope is malformed,
	 *                                                  truncated, or fails its
	 *                                                  authentication check, which
	 *                                                  is what a rotated or wrong
	 *                                                  key looks like.
	 */
	public function decrypt( string $ciphertext ): string;

	/**
	 * Whether encryption can currently be performed.
	 *
	 * False means the sodium extension is unavailable or no key material could be
	 * derived. Callers must surface this to the administrator rather than storing
	 * secrets in plaintext.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Where the key currently in use came from.
	 *
	 * Recorded on every row written, so that defining the configured key later does
	 * not disguise which rows were written under a fallback.
	 *
	 * @return string Implementation defined identifier, empty when unavailable.
	 */
	public function get_key_source(): string;

	/**
	 * Short, non-secret identifier of the key currently in use.
	 *
	 * A truncated hash of the key, never key material. Stored per row so a failed
	 * decrypt can say which key the row expects instead of failing generically.
	 *
	 * @return string Empty when no key is available.
	 */
	public function get_key_fingerprint(): string;
}
