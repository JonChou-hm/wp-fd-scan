<?php
/**
 * Identity hashing key.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

use OddevenLeadRouting\Contracts\EncryptionInterface;

defined( 'ABSPATH' ) || exit;

/**
 * The key used to derive `subject_hash`, which makes GDPR erasure possible.
 *
 * ## Why this is not the encryption key
 *
 * The two keys have different lifecycles, and conflating them breaks one of them.
 *
 * The encryption key protects data at rest and **must** be rotatable: that is the
 * whole point of having a key. The identity key is a stable index. `subject_hash` is
 * a one-way HMAC of an email address, and the email itself is usually gone, because
 * payload logging is off by default. Rotate the key that produced those hashes and
 * every one becomes unmatchable, with no way to recompute them — which means an
 * erasure request can no longer be honoured. Being unable to honour an erasure
 * request is itself a compliance failure, so the fix cannot be "rotate carefully".
 *
 * So the identity key is generated once, stored **encrypted under the encryption
 * key**, and `key:rotate` re-wraps it rather than replacing it. Rotating the
 * encryption key therefore re-encrypts the identity key without changing its value,
 * and every existing `subject_hash` keeps matching.
 *
 * ## Why an HMAC and not a hash
 *
 * The set of email addresses is enumerable. A bare `sha256( email )` is reversible
 * by anyone with a word list, so it would be personal data wearing a disguise. A
 * keyed HMAC is not, as long as the key stays secret — which is why it lives
 * encrypted rather than in plaintext beside the hashes it produced.
 */
final class IdentityKey {

	/**
	 * Option holding the encrypted identity key.
	 */
	public const OPTION_KEY = 'lbsf_identity_key';

	/**
	 * Option holding the current identity key version.
	 */
	public const OPTION_VERSION = 'lbsf_identity_key_version';

	/**
	 * Length of the identity key in bytes.
	 */
	public const KEY_BYTES = 32;

	/**
	 * Return the raw identity key, creating it on first use.
	 *
	 * @param EncryptionInterface $encryption Encryption service holding the wrapping key.
	 * @return string Raw key bytes.
	 *
	 * @throws EncryptionException If the key cannot be unwrapped or created.
	 */
	public static function get( EncryptionInterface $encryption ): string {
		$stored = get_option( self::OPTION_KEY );

		if ( is_string( $stored ) && '' !== $stored ) {
			return $encryption->decrypt( $stored );
		}

		$raw = random_bytes( self::KEY_BYTES );

		// add_option() rather than update_option(): if two requests race here, the
		// loser must not overwrite the winner's key and orphan any hash already
		// derived from it.
		if ( ! add_option( self::OPTION_KEY, $encryption->encrypt( $raw ), '', false ) ) {
			$existing = get_option( self::OPTION_KEY );

			if ( is_string( $existing ) && '' !== $existing ) {
				return $encryption->decrypt( $existing );
			}
		}

		add_option( self::OPTION_VERSION, 1, '', false );

		return $raw;
	}

	/**
	 * Current identity key version, recorded on every row it hashed.
	 *
	 * Stored per row so that a future re-hash can be partial: rows at the old version
	 * can be identified rather than the whole table being written off.
	 *
	 * @return int
	 */
	public static function version(): int {
		$version = get_option( self::OPTION_VERSION, 1 );

		return is_numeric( $version ) ? (int) $version : 1;
	}

	/**
	 * Derive the searchable hash of an email address.
	 *
	 * Normalised by trimming and lowercasing, so that the address a visitor typed and
	 * the address in an erasure request produce the same hash.
	 *
	 * @param string              $email      Email address.
	 * @param EncryptionInterface $encryption Encryption service holding the wrapping key.
	 * @return string 64 hex characters, or an empty string for an empty address.
	 *
	 * @throws EncryptionException If the identity key cannot be unwrapped.
	 */
	public static function hash( string $email, EncryptionInterface $encryption ): string {
		$normalised = strtolower( trim( $email ) );

		if ( '' === $normalised ) {
			return '';
		}

		return hash_hmac( 'sha256', $normalised, self::get( $encryption ) );
	}

	/**
	 * Re-encrypt the identity key under a new encryption key, unchanged.
	 *
	 * This is what makes `key:rotate` safe. The identity key keeps its value, so every
	 * `subject_hash` written before the rotation still matches after it.
	 *
	 * @param EncryptionInterface $old         Encryption service holding the previous key.
	 * @param EncryptionInterface $replacement Encryption service holding the new key.
	 * @return bool True when a key was re-wrapped, false when there was none to wrap.
	 *
	 * @throws EncryptionException If the stored key cannot be unwrapped or re-wrapped.
	 */
	public static function rewrap( EncryptionInterface $old, EncryptionInterface $replacement ): bool {
		$stored = get_option( self::OPTION_KEY );

		if ( ! is_string( $stored ) || '' === $stored ) {
			return false;
		}

		update_option( self::OPTION_KEY, $replacement->encrypt( $old->decrypt( $stored ) ), false );

		return true;
	}

	/**
	 * Replace the identity key and bump its version.
	 *
	 * Destructive: every existing `subject_hash` becomes unmatchable, and can only be
	 * recomputed for rows whose payload was retained. Exists for the breach case, and
	 * callers must confirm how many rows they are about to strand before invoking it.
	 *
	 * @param EncryptionInterface $encryption Encryption service holding the wrapping key.
	 * @return int The new version number.
	 *
	 * @throws EncryptionException If the new key cannot be wrapped.
	 */
	public static function replace( EncryptionInterface $encryption ): int {
		$version = self::version() + 1;

		update_option( self::OPTION_KEY, $encryption->encrypt( random_bytes( self::KEY_BYTES ) ), false );
		update_option( self::OPTION_VERSION, $version, false );

		return $version;
	}
}
