<?php
/**
 * Symmetric encryption for secrets stored in the database (API keys etc.).
 *
 * The key is derived from the site's AUTH salts, so a DB dump alone cannot decrypt them.
 * Changing the salts in wp-config.php makes existing secrets unreadable (they must be re-entered).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Support;

defined( 'ABSPATH' ) || exit;

final class Crypto {

	private const MARKER = 'fvenc1:';

	public function __construct( private string $context ) {}

	public function encrypt( string $plaintext ): string {
		if ( '' === $plaintext || $this->is_encrypted( $plaintext ) ) {
			return $plaintext;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::MARKER . base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $this->key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/** Returns '' when the value cannot be decrypted. Non-encrypted values are returned as-is. */
	public function decrypt( string $value ): string {
		if ( ! $this->is_encrypted( $value ) ) {
			return $value;
		}
		$raw = base64_decode( substr( $value, strlen( self::MARKER ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$this->key()
		);
		return false === $plain ? '' : $plain;
	}

	public function is_encrypted( string $value ): bool {
		return str_starts_with( $value, self::MARKER );
	}

	private function key(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . '|' . $this->context, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
