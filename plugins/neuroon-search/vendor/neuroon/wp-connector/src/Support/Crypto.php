<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

final class Crypto {
	private const CIPHER           = 'aes-256-cbc';
	private const PREFIX           = 'enc:';
	private const SEALED_PREFIX    = 'enc:v2:';
	private const MAC_LABEL        = 'nrn-connector-mac';
	private const MAC_BYTES        = 32;
	private const FALLBACK_OPTION  = 'nrn_connector_encryption_key';
	private const LEGACY_OPTION    = 'neuroon_encryption_key';
	private const DEFAULT_SALT     = 'put your unique phrase here';

	public static function is_encrypted( string $value ): bool {
		return 0 === strpos( $value, self::PREFIX );
	}

	public static function encrypt( string $plain ): string {
		$key    = self::key( self::FALLBACK_OPTION, true );
		$legacy = self::encrypt_with( $plain, $key );
		if ( '' === $legacy ) {
			return '';
		}
		$body = (string) base64_decode( substr( $legacy, strlen( self::PREFIX ) ), true );
		return self::SEALED_PREFIX . base64_encode( $body . self::mac( $body, $key ) );
	}

	public static function encrypt_legacy_search( string $plain ): string {
		return self::encrypt_with( $plain, self::key( self::LEGACY_OPTION, true ) );
	}

	public static function decrypt( string $value ): string {
		if ( ! self::is_encrypted( $value ) ) {
			return $value;
		}
		if ( 0 !== strpos( $value, self::SEALED_PREFIX ) ) {
			return '';
		}
		$key  = self::key( self::FALLBACK_OPTION, false );
		$data = base64_decode( substr( $value, strlen( self::SEALED_PREFIX ) ), true );
		if ( false === $data || strlen( $data ) <= self::MAC_BYTES ) {
			return '';
		}
		$body = substr( $data, 0, -self::MAC_BYTES );
		if ( ! hash_equals( self::mac( $body, $key ), substr( $data, -self::MAC_BYTES ) ) ) {
			return '';
		}
		return self::decrypt_with( self::PREFIX . base64_encode( $body ), $key );
	}

	private static function mac( string $body, string $key ): string {
		return hash_hmac( 'sha256', $body, hash_hmac( 'sha256', self::MAC_LABEL, $key, true ), true );
	}

	public static function decrypt_legacy_search( string $value ): string {
		return self::decrypt_with( $value, self::key( self::LEGACY_OPTION, false ) );
	}

	private static function encrypt_with( string $plain, string $key ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			throw new \RuntimeException( 'the openssl extension is required to store the API key' );
		}
		$iv     = random_bytes( (int) openssl_cipher_iv_length( self::CIPHER ) );
		$cipher = openssl_encrypt( $plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $cipher ) {
			throw new \RuntimeException( 'the API key could not be encrypted' );
		}
		return self::PREFIX . base64_encode( $iv . $cipher );
	}

	private static function decrypt_with( string $value, string $key ): string {
		if ( ! self::is_encrypted( $value ) ) {
			return $value;
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$data = base64_decode( substr( $value, strlen( self::PREFIX ) ), true );
		$size = (int) openssl_cipher_iv_length( self::CIPHER );
		if ( false === $data || strlen( $data ) <= $size ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $data, $size ), self::CIPHER, $key, OPENSSL_RAW_DATA, substr( $data, 0, $size ) );
		return false === $plain ? '' : $plain;
	}

	private static function key( string $fallback_option, bool $create ): string {
		if ( defined( 'AUTH_KEY' ) && '' !== AUTH_KEY ) {
			return hash( 'sha256', AUTH_KEY, true );
		}
		$salt = (string) wp_salt( 'auth' );
		if ( '' !== $salt && self::DEFAULT_SALT !== $salt ) {
			return hash( 'sha256', $salt, true );
		}
		$stored = (string) get_option( $fallback_option, '' );
		if ( '' === $stored && $create ) {
			$stored = wp_generate_password( 64, true, true );
			update_option( $fallback_option, $stored, false );
		}
		return hash( 'sha256', $stored, true );
	}
}
