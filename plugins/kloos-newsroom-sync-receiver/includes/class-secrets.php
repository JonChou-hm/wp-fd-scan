<?php
/**
 * Encryption of secrets at rest.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticated encryption (libsodium secretbox) for values stored in wp_options.
 *
 * The encryption key is derived from the optional KNSRCV_ENCRYPTION_KEY constant, or from the
 * site's AUTH_KEY/AUTH_SALT, and is never stored in the database next to the ciphertext.
 * A database dump alone therefore does not reveal the secret.
 */
final class Secrets {

	private const PREFIX = 'v1:';

	/**
	 * Encrypts a plaintext value.
	 *
	 * @param string $plain Plaintext.
	 * @return string Ciphertext, safe to store.
	 */
	public static function encrypt( string $plain ): string {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, self::key() );

		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-to-text for storage, not obfuscation.
	}

	/**
	 * Decrypts a value produced by encrypt().
	 *
	 * @param string $stored Stored ciphertext.
	 * @return string|null Plaintext, or null when it cannot be decrypted (tampered value or changed salts).
	 */
	public static function decrypt( string $stored ): ?string {
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return null;
		}

		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding our own storage format.

		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );

		return false === $plain ? null : $plain;
	}

	/**
	 * Derives the 32-byte key.
	 *
	 * @return string
	 */
	private static function key(): string {
		$material = defined( 'KNSRCV_ENCRYPTION_KEY' ) && '' !== (string) KNSRCV_ENCRYPTION_KEY
			? (string) KNSRCV_ENCRYPTION_KEY
			: wp_salt( 'auth' );

		return sodium_crypto_generichash( 'wns-receiver-secret-v1|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
