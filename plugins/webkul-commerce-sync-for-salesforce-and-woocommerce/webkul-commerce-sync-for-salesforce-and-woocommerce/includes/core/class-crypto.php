<?php
/**
 * Symmetric encryption for stored credentials.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Libsodium secretbox (XSalsa20-Poly1305) keyed from the site's secret salts.
 *
 * Format: "wksfc1:" . base64( nonce . ciphertext ).
 * If the salts change, stored credentials can no longer be decrypted and the
 * account must be reconnected (decrypt() returns null).
 */
class Crypto {

	const PREFIX = 'wksfc1:';

	/**
	 * Derived key.
	 *
	 * @return string 32 raw bytes.
	 */
	private function key() {
		$material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' );
		if ( '' === $material ) {
			$material = wp_salt( 'secure_auth' );
		}
		return sodium_crypto_generichash( 'wksfc-credentials|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Encrypt a string.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public function encrypt( $plain ) {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( (string) $plain, $nonce, $this->key() );
		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a string produced by encrypt().
	 *
	 * @param string $stored Stored value.
	 * @return string|null Null when the value cannot be decrypted.
	 */
	public function decrypt( $stored ) {
		if ( ! is_string( $stored ) || 0 !== strpos( $stored, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $this->key() );
		} catch ( \Throwable $e ) {
			return null;
		}
		return false === $plain ? null : $plain;
	}

	/**
	 * Encrypt an array as JSON.
	 *
	 * @param array $data Data.
	 * @return string
	 */
	public function encrypt_array( array $data ) {
		return $this->encrypt( wp_json_encode( $data ) );
	}

	/**
	 * Decrypt JSON array.
	 *
	 * @param string|null $stored Stored value.
	 * @return array
	 */
	public function decrypt_array( $stored ) {
		$plain = $this->decrypt( $stored );
		$data  = $plain ? json_decode( $plain, true ) : null;
		return is_array( $data ) ? $data : array();
	}
}
