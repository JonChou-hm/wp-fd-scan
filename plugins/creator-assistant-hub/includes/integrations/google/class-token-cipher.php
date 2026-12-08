<?php
/**
 * Encrypts and decrypts the Google refresh_token before it is saved in an option.
 *
 * No encryption exists anywhere else in the plugin (the OpenAI/Qdrant keys
 * are stored in clear text): the refresh_token is the only secret that lives
 * in the database of a publicly distributed site, so it earns this extra layer.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Integrations\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AES-256-CBC encryption of the stored Google tokens.
 */
final class Token_Cipher {

	private const CIPHER_METHOD = 'aes-256-cbc';
	private const IV_LENGTH     = 16;

	/**
	 * Encrypts a value with a fresh random IV.
	 *
	 * @param string $plaintext Value to protect.
	 * @param string $key       Binary key, see derive_key().
	 *
	 * @return string Base64 of the IV followed by the ciphertext.
	 */
	public static function encrypt( string $plaintext, string $key ): string {
		$iv        = openssl_random_pseudo_bytes( self::IV_LENGTH );
		$encrypted = openssl_encrypt( $plaintext, self::CIPHER_METHOD, $key, OPENSSL_RAW_DATA, $iv );

		return base64_encode( $iv . $encrypted );
	}

	/**
	 * Decrypts a value produced by encrypt().
	 *
	 * @param string $ciphertext Output of encrypt().
	 * @param string $key        The key it was encrypted with.
	 *
	 * @return string|null The original value, or null when the input is not
	 *                     valid or the key is different (for example after the
	 *                     site's salts were rotated).
	 */
	public static function decrypt( string $ciphertext, string $key ): ?string {
		$raw = base64_decode( $ciphertext, true );

		if ( false === $raw || strlen( $raw ) <= self::IV_LENGTH ) {
			return null;
		}

		$iv        = substr( $raw, 0, self::IV_LENGTH );
		$encrypted = substr( $raw, self::IV_LENGTH );
		$decrypted = openssl_decrypt( $encrypted, self::CIPHER_METHOD, $key, OPENSSL_RAW_DATA, $iv );

		return false === $decrypted ? null : $decrypted;
	}

	/**
	 * Derives the encryption key from the site's own salt.
	 *
	 * @return string Binary key (SHA-256 of the "auth" salt).
	 */
	public static function derive_key(): string {
		return hash( 'sha256', wp_salt( 'auth' ), true );
	}
}
