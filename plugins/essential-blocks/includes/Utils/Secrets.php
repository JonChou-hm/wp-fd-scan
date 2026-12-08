<?php
/**
 * At-rest protection for third-party API secrets stored in options.
 *
 * Values are encrypted with libsodium secretbox (WordPress ships sodium_compat, so it is always
 * available) using a key derived from the site's auth salts. Encrypted values carry the prefix
 * `ebenc:v1:`; anything else is treated as legacy plaintext and migrated on the next save.
 * If the salts change, decryption fails and the secret reads as empty (the owner re-enters it).
 *
 * @package EssentialBlocks
 */

namespace EssentialBlocks\Utils;

defined( 'ABSPATH' ) || exit;

class Secrets {

	const PREFIX = 'ebenc:v1:';
	const MASK   = '••••••••';

	/** @return string 32-byte key */
	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|essential-blocks-secrets', true );
	}

	/**
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_encrypted( $value ) {
		return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
	}

	/**
	 * @param string $plain Plaintext.
	 * @return string Ciphertext with prefix ('' for empty input).
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || self::is_encrypted( $plain ) ) {
			return $plain;
		}
		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$box   = sodium_crypto_secretbox( $plain, $nonce, self::key() );
			return self::PREFIX . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		} catch ( \Throwable $e ) {
			return $plain; // Never lose the secret; it stays plaintext until the next successful save.
		}
	}

	/**
	 * @param string $stored Stored value (ciphertext or legacy plaintext).
	 * @return string Plaintext ('' when undecryptable).
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( ! self::is_encrypted( $stored ) ) {
			return $stored; // Legacy plaintext.
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		try {
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
			return false === $plain ? '' : $plain;
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Display form for the browser: never the full secret.
	 *
	 * @param string $plain Plaintext.
	 * @return string
	 */
	public static function mask( $plain ) {
		$plain = (string) $plain;
		return '' === $plain ? '' : self::MASK . substr( $plain, -4 );
	}

	/**
	 * @param string $value Incoming value.
	 * @return bool True when the browser sent back the masked placeholder unchanged.
	 */
	public static function is_mask( $value ) {
		// Only the unchanged mask (dots + last 4 characters); anything typed
		// over or after it is a new value.
		return is_string( $value ) && (bool) preg_match( '/^' . preg_quote( self::MASK, '/' ) . '.{0,4}$/u', $value );
	}
}
