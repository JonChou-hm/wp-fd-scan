<?php
/**
 * Credential encryption helper.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Support;

use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Crypto {
	/**
	 * Derive a stable site-specific key from WordPress salts.
	 *
	 * @return string Binary key.
	 */
	private static function key() {
		return self::key_for( 'inaismap' );
	}

	/**
	 * Keep decryption compatible with credentials encrypted by the Yara release.
	 * New credentials always use the Iara derivation. The legacy key is never
	 * used for encryption or exposed outside this process.
	 *
	 * @param string $identifier Plugin identifier used for key derivation.
	 * @return string Binary key.
	 */
	private static function key_for( $identifier ) {
		$material = wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|' . $identifier;
		return hash( 'sha256', $material, true );
	}

	/**
	 * Whether this server can encrypt credentials locally.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'sodium_crypto_secretbox' ) || function_exists( 'openssl_encrypt' );
	}

	/**
	 * Encrypt a secret.
	 *
	 * @param string $plain Plain text secret.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( '' === $plain ) {
			return '';
		}

		try {
			if ( function_exists( 'sodium_crypto_secretbox' ) ) {
				$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$cipher = sodium_crypto_secretbox( $plain, $nonce, self::key() );
				return 's1:' . bin2hex( $nonce . $cipher );
			}

			if ( function_exists( 'openssl_encrypt' ) ) {
				$iv     = random_bytes( 12 );
				$tag    = '';
				$cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
				if ( false !== $cipher ) {
					return 'o1:' . bin2hex( $iv . $tag . $cipher );
				}
			}
		} catch ( Throwable $error ) {
			return '';
		}

		return '';
	}

	/**
	 * Decrypt a stored secret.
	 *
	 * @param string $encoded Encoded secret.
	 * @return string
	 */
	public static function decrypt( $encoded ) {
		if ( '' === $encoded ) {
			return '';
		}

		try {
			
			$keys = array( self::key(), self::key_for( 'ynaismap' ) );
			if ( 0 === strpos( $encoded, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
				$raw = hex2bin( substr( $encoded, 3 ) );
				if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
					return '';
				}
				$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				foreach ( $keys as $key ) {
					$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
					if ( false !== $plain ) {
						return $plain;
					}
				}
				return '';
			}

			if ( 0 === strpos( $encoded, 'o1:' ) && function_exists( 'openssl_decrypt' ) ) {
				$raw = hex2bin( substr( $encoded, 3 ) );
				if ( false === $raw || strlen( $raw ) < 29 ) {
					return '';
				}
				$iv     = substr( $raw, 0, 12 );
				$tag    = substr( $raw, 12, 16 );
				$cipher = substr( $raw, 28 );
				foreach ( $keys as $key ) {
					$plain = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
					if ( false !== $plain ) {
						return $plain;
					}
				}
				return '';
			}
		} catch ( Throwable $error ) {
			return '';
		}

		return '';
	}
}
