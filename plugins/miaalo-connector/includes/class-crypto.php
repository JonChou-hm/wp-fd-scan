<?php
/**
 * Authenticated encryption (AES-256-GCM with AES-256-CBC+HMAC fallback) for API keys and retry queue items.
 * PHP 7.4 through PHP 8.4+ strict-type safe.
 *
 * @package FairShare\MiaaloConnector
 */

namespace FairShare\MiaaloConnector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Crypto {

	public static function get_cipher_label() {
		if ( defined( 'MIAALO_API_KEY' ) && is_string( MIAALO_API_KEY ) && '' !== trim( MIAALO_API_KEY ) ) {
			return 'wp-config.php Constant';
		}
		if ( function_exists( 'openssl_get_cipher_methods' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods( true ), true ) ) {
			return 'AES-256-GCM (AEAD)';
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			return 'AES-256-CBC + HMAC';
		}
		return 'Fallback';
	}

	/**
	 * Resolve active Endpoint URL (supports MIAALO_ENDPOINT_URL constant in wp-config.php or DB setting).
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	public static function get_endpoint_url( array $settings ) {
		if ( defined( 'MIAALO_ENDPOINT_URL' ) && is_string( MIAALO_ENDPOINT_URL ) && '' !== trim( MIAALO_ENDPOINT_URL ) ) {
			return esc_url_raw( trim( MIAALO_ENDPOINT_URL ) );
		}
		return isset( $settings['endpoint_url'] ) ? esc_url_raw( trim( (string) $settings['endpoint_url'] ) ) : '';
	}

	/**
	 * Resolve active API key (supports MIAALO_API_KEY constant in wp-config.php or encrypted DB setting).
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	public static function get_api_key( array $settings ) {
		if ( defined( 'MIAALO_API_KEY' ) && is_string( MIAALO_API_KEY ) && '' !== trim( MIAALO_API_KEY ) ) {
			return trim( MIAALO_API_KEY );
		}

		if ( empty( $settings['api_key_encrypted'] ) ) {
			return '';
		}

		return self::decrypt( (string) $settings['api_key_encrypted'] );
	}

	private static function derive_key() {
		return hash( 'sha256', 'miaalo-v5|' . wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ), true );
	}

	public static function encrypt( $plaintext ) {
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'b64:' . base64_encode( $plaintext );
		}

		$key     = self::derive_key();
		$methods = openssl_get_cipher_methods( true );

		if ( in_array( 'aes-256-gcm', $methods, true ) ) {
			$iv  = random_bytes( 12 );
			$tag = '';
			$raw = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
			if ( false !== $raw && 16 === strlen( $tag ) ) {
				return 'gcm:' . base64_encode( $iv . $tag . $raw );
			}
		}

		$iv_len = openssl_cipher_iv_length( 'aes-256-cbc' );
		$iv     = random_bytes( $iv_len );
		$raw    = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $raw ) {
			return '';
		}
		$hmac = hash_hmac( 'sha256', $iv . $raw, $key, true );
		return 'cbc:' . base64_encode( $iv . $hmac . $raw );
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored ) {
			return '';
		}

		if ( 0 === strpos( $stored, 'b64:' ) ) {
			$raw = base64_decode( substr( $stored, 4 ), true );
			return ( false !== $raw ) ? $raw : '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$key = self::derive_key();

		if ( 0 === strpos( $stored, 'gcm:' ) ) {
			$decoded = base64_decode( substr( $stored, 4 ), true );
			if ( false === $decoded || strlen( $decoded ) <= 28 ) {
				return '';
			}
			$iv         = substr( $decoded, 0, 12 );
			$tag        = substr( $decoded, 12, 16 );
			$ciphertext = substr( $decoded, 28 );
			$plain      = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return ( false !== $plain ) ? $plain : '';
		}

		if ( 0 === strpos( $stored, 'cbc:' ) ) {
			$decoded = base64_decode( substr( $stored, 4 ), true );
			$iv_len  = openssl_cipher_iv_length( 'aes-256-cbc' );
			if ( false === $decoded || strlen( $decoded ) <= ( $iv_len + 32 ) ) {
				return '';
			}
			$iv         = substr( $decoded, 0, $iv_len );
			$hmac       = substr( $decoded, $iv_len, 32 );
			$ciphertext = substr( $decoded, $iv_len + 32 );
			$calc       = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );
			if ( ! hash_equals( $hmac, $calc ) ) {
				return '';
			}
			$plain = openssl_decrypt( $ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			return ( false !== $plain ) ? $plain : '';
		}

		return '';
	}

	public static function mask_key( $plaintext ) {
		$len = strlen( $plaintext );
		if ( $len <= 4 ) {
			return str_repeat( '•', $len );
		}
		return str_repeat( '•', 12 ) . substr( $plaintext, -4 );
	}
}
