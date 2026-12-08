<?php
/**
 * Secrets sealed under a passphrase, for carrying between sites.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Seals a secret under a passphrase rather than under the site's encryption key.
 *
 * Exported configuration is meant to leave the site it came from, which is exactly
 * what the site key cannot do: it is derived from a wp-config constant that the
 * destination does not have, and if it did have it the two sites would share a key,
 * which is worse than the problem being solved.
 *
 * So an export carrying secrets is sealed under a passphrase the operator supplies at
 * both ends. The key is stretched with Argon2id through `sodium_crypto_pwhash`, not
 * hashed -- a passphrase somebody can type has nowhere near 32 bytes of entropy, and
 * the stretch is the only thing standing between an exported file and an offline
 * guessing attack on it.
 *
 * The salt and the cost parameters travel in the envelope. They are not secret, and
 * recording them is what lets a file sealed today still open after the defaults are
 * raised.
 *
 * Envelope: `lbsfp1:<base64 salt>:<ops>:<mem>:<base64 nonce . ciphertext>`
 */
final class PortableSecret {

	/**
	 * Envelope prefix, versioned so the format can change without ambiguity.
	 */
	public const PREFIX = 'lbsfp1';

	/**
	 * Seal a secret under a passphrase.
	 *
	 * @param string $plaintext  Secret to seal.
	 * @param string $passphrase Operator-supplied passphrase.
	 * @return string Envelope.
	 * @throws EncryptionException When the passphrase is unusable or sodium fails.
	 */
	public static function seal( string $plaintext, string $passphrase ): string {
		self::require_passphrase( $passphrase );

		$salt = random_bytes( SODIUM_CRYPTO_PWHASH_SALTBYTES );
		$ops  = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE;
		$mem  = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE;

		$key   = self::derive( $passphrase, $salt, $ops, $mem );
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		$sealed = sodium_crypto_secretbox( $plaintext, $nonce, $key );

		sodium_memzero( $key );

		return implode(
			':',
			array(
				self::PREFIX,
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary salt and ciphertext have to survive JSON, which is text.
				base64_encode( $salt ),
				(string) $ops,
				(string) $mem,
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- As above.
				base64_encode( $nonce . $sealed ),
			)
		);
	}

	/**
	 * Open a sealed secret.
	 *
	 * @param string $envelope   Envelope produced by seal().
	 * @param string $passphrase Operator-supplied passphrase.
	 * @return string Plaintext.
	 * @throws EncryptionException When the envelope is malformed or the passphrase is wrong.
	 */
	public static function open( string $envelope, string $passphrase ): string {
		self::require_passphrase( $passphrase );

		$parts = explode( ':', $envelope );

		if ( 5 !== count( $parts ) || self::PREFIX !== $parts[0] ) {
			throw EncryptionException::portable_envelope_malformed();
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reversing our own envelope, not decoding untrusted code.
		$salt = base64_decode( $parts[1], true );
		$ops  = (int) $parts[2];
		$mem  = (int) $parts[3];
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- As above.
		$body = base64_decode( $parts[4], true );

		if ( ! is_string( $salt ) || ! is_string( $body ) || SODIUM_CRYPTO_PWHASH_SALTBYTES !== strlen( $salt ) ) {
			throw EncryptionException::portable_envelope_malformed();
		}

		if ( strlen( $body ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			throw EncryptionException::portable_envelope_malformed();
		}

		if ( $ops < 1 || $mem < 1 ) {
			throw EncryptionException::portable_envelope_malformed();
		}

		$key   = self::derive( $passphrase, $salt, $ops, $mem );
		$nonce = substr( $body, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$blob  = substr( $body, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		$plaintext = sodium_crypto_secretbox_open( $blob, $nonce, $key );

		sodium_memzero( $key );

		if ( ! is_string( $plaintext ) ) {
			// Indistinguishable from a tampered file, and deliberately reported as one
			// message: telling an attacker which of the two it was is free information.
			throw EncryptionException::portable_open_failed();
		}

		return $plaintext;
	}

	/**
	 * Whether a string looks like one of our sealed envelopes.
	 *
	 * @param string $candidate Candidate string.
	 * @return bool
	 */
	public static function is_sealed( string $candidate ): bool {
		return 0 === strpos( $candidate, self::PREFIX . ':' );
	}

	/**
	 * Stretch a passphrase into a secretbox key.
	 *
	 * @param string $passphrase Passphrase.
	 * @param string $salt       Salt.
	 * @param int    $ops        Operations limit.
	 * @param int    $mem        Memory limit in bytes.
	 * @return string 32 raw bytes.
	 * @throws EncryptionException When sodium refuses the parameters.
	 */
	private static function derive( string $passphrase, string $salt, int $ops, int $mem ): string {
		try {
			return sodium_crypto_pwhash(
				SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
				$passphrase,
				$salt,
				$ops,
				$mem,
				SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13
			);
		} catch ( \SodiumException $e ) {
			throw EncryptionException::portable_derive_failed();
		}
	}

	/**
	 * Refuse a passphrase too short to be worth stretching.
	 *
	 * Twelve characters is not a strong passphrase and is not claimed to be. It is the
	 * point below which Argon2id is decoration, and refusing is more honest than
	 * accepting `abc` and producing a file that looks encrypted.
	 *
	 * @param string $passphrase Passphrase.
	 * @return void
	 * @throws EncryptionException When it is too short.
	 */
	private static function require_passphrase( string $passphrase ): void {
		if ( strlen( $passphrase ) < 12 ) {
			throw EncryptionException::portable_passphrase_too_short();
		}
	}
}
