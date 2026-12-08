<?php
/**
 * DFSMTP_Encryption — AES-256-GCM encryption for SMTP credentials (reads the older AES-256-CBC format too).
 *
 * Passwords are never stored in plain-text. They are encrypted with a
 * site-unique key derived from AUTH_KEY so they survive db backups safely.
 *
 * base64 here is binary-to-text encoding for the ciphertext and IV, and a
 * last-resort storage format when OpenSSL is unavailable. It is never used to
 * conceal code.
 *
 * phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
 * phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DFSMTP_Encryption {

	/**
	 * Current format. AES-256-GCM is authenticated: a tampered ciphertext fails
	 * to decrypt rather than silently producing altered plaintext, which CBC
	 * (used by versions up to 2.0.3) could not detect.
	 */
	private const ALGO_GCM = 'aes-256-gcm';
	private const PREFIX   = 'g1:';
	private const GCM_IV   = 12;
	private const GCM_TAG  = 16;

	/** Legacy format written by 2.0.3 and earlier. Still readable, never written. */
	private const ALGO_CBC = 'AES-256-CBC';
	private const CBC_IV   = 16;

	// ── Derive a 32-byte key from WordPress AUTH_KEY ─────────────────────────
	private static function site_key(): string {
		$base = defined( 'AUTH_KEY' ) && '' !== AUTH_KEY ? AUTH_KEY : wp_salt( 'auth' );
		return hash( 'sha256', 'dfsmtp:' . $base, true ); // raw 32 bytes
	}

	/**
	 * Encrypt a secret for storage.
	 *
	 * Returns an empty string if encryption is genuinely impossible. It never
	 * falls back to storing the plaintext or a base64 copy of it: a saved
	 * password that silently is not encrypted is worse than a password the user
	 * is asked to re-enter.
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( self::ALGO_GCM, array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true ) ) {
			return '';
		}

		$iv  = random_bytes( self::GCM_IV );
		$tag = '';
		$ct  = openssl_encrypt( $plain, self::ALGO_GCM, self::site_key(), OPENSSL_RAW_DATA, $iv, $tag, '', self::GCM_TAG );

		if ( false === $ct || '' === $tag ) {
			return '';
		}
		return self::PREFIX . base64_encode( $iv . $tag . $ct );
	}

	/**
	 * Decrypt a stored secret.
	 *
	 * Reads the current authenticated format and both legacy formats, so
	 * upgrading does not invalidate passwords already saved on a live site.
	 */
	public static function decrypt( string $blob ): string {
		if ( '' === $blob ) {
			return '';
		}

		// Current format: authenticated AES-256-GCM.
		if ( 0 === strpos( $blob, self::PREFIX ) ) {
			if ( ! function_exists( 'openssl_decrypt' ) ) {
				return '';
			}
			$raw = base64_decode( substr( $blob, strlen( self::PREFIX ) ), true );
			if ( false === $raw || strlen( $raw ) <= self::GCM_IV + self::GCM_TAG ) {
				return '';
			}
			$iv    = substr( $raw, 0, self::GCM_IV );
			$tag   = substr( $raw, self::GCM_IV, self::GCM_TAG );
			$ct    = substr( $raw, self::GCM_IV + self::GCM_TAG );
			$plain = openssl_decrypt( $ct, self::ALGO_GCM, self::site_key(), OPENSSL_RAW_DATA, $iv, $tag );
			return false === $plain ? '' : $plain;
		}

		// Legacy base64 fallback written when OpenSSL was unavailable.
		if ( 0 === strpos( $blob, 'b64:' ) ) {
			$out = base64_decode( substr( $blob, 4 ), true );
			return false === $out ? '' : $out;
		}

		// Legacy AES-256-CBC blob from 2.0.3 and earlier.
		if ( function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( $blob, true );
			if ( false !== $raw && strlen( $raw ) > self::CBC_IV ) {
				$plain = openssl_decrypt(
					substr( $raw, self::CBC_IV ),
					self::ALGO_CBC,
					self::site_key(),
					OPENSSL_RAW_DATA,
					substr( $raw, 0, self::CBC_IV )
				);
				if ( false !== $plain ) {
					return $plain;
				}
			}
		}

		// Not one of our formats — treat as a plaintext value saved elsewhere.
		return $blob;
	}

	/** True if the value is already in one of this plugin's stored formats. */
	public static function is_encrypted( string $value ): bool {
		if ( 0 === strpos( $value, self::PREFIX ) || 0 === strpos( $value, 'b64:' ) ) {
			return true;
		}
		if ( strlen( $value ) < self::CBC_IV * 2 ) {
			return false;
		}
		$raw = base64_decode( $value, true );
		return false !== $raw && strlen( $raw ) > self::CBC_IV;
	}

	/** True if a stored value predates the authenticated format and should be re-saved. */
	public static function needs_upgrade( string $value ): bool {
		return '' !== $value && 0 !== strpos( $value, self::PREFIX ) && self::is_encrypted( $value );
	}
}
