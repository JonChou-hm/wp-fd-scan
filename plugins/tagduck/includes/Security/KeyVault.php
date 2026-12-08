<?php
/**
 * Encryption of the API key at rest.
 *
 * @package TagDuck
 */

namespace TagDuck\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Wrapper around libsodium `secretbox`.
 *
 * Encryption key derivation (stable, documented here and in docs):
 *   key = BLAKE2b-256( "tagduck-api-key-v1|" . wp_salt('auth') . "|" . wp_salt('secure_auth') )
 * `wp_salt()` reads AUTH_KEY/AUTH_SALT/SECURE_AUTH_KEY/SECURE_AUTH_SALT from
 * wp-config.php. Changing those salts makes the stored key undecryptable,
 * which the plugin treats as "disconnected, ask the user to re-enter it".
 * Caveat: if wp-config.php defines no salts WordPress keeps generated ones
 * in the database, so the protection is then weaker (key next to ciphertext).
 *
 * Stored format: "v1:" . base64( nonce . ciphertext ) so the scheme can be
 * migrated later.
 */
final class KeyVault {

	private const VERSION_PREFIX = 'v1:';
	private const CONTEXT        = 'tagduck-api-key-v1';

	/**
	 * Encrypts a plaintext secret.
	 *
	 * @param string $plaintext Secret to protect.
	 * @return string Storable ciphertext.
	 */
	public function encrypt( string $plaintext ): string {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $this->derive_key() );

		return self::VERSION_PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-safe storage encoding, not obfuscation.
	}

	/**
	 * Decrypts a stored value.
	 *
	 * @param string $stored Value produced by encrypt().
	 * @return string|null Plaintext, or null when the value is malformed, tampered with or the salts changed.
	 */
	public function decrypt( string $stored ): ?string {
		if ( 0 !== strpos( $stored, self::VERSION_PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, strlen( self::VERSION_PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding our own storage format.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $this->derive_key() );

		return false === $plain ? null : $plain;
	}

	/**
	 * Derives the 32-byte secretbox key from the site's salts.
	 *
	 * @return string
	 */
	private function derive_key(): string {
		return sodium_crypto_generichash(
			self::CONTEXT . '|' . wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ),
			'',
			SODIUM_CRYPTO_SECRETBOX_KEYBYTES
		);
	}
}
