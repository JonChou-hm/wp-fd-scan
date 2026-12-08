<?php
/**
 * 应用密码等敏感字段的对称加密（OpenSSL AES-256-GCM，兼容旧 CBC 密文）。
 *
 * @package Lesending
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lesending_Crypto {

	const PREFIX_GCM = 'v2:';

	/**
	 * @param string $plain 明文。
	 * @return string 可存入数据库的密文，失败返回空字符串。
	 */
	public static function encrypt( $plain ) {
		if ( $plain === '' || ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}
		$key = self::key();
		if ( in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			$iv = openssl_random_pseudo_bytes( 12 );
			if ( false === $iv ) {
				return '';
			}
			$tag = '';
			$raw = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
			if ( false === $raw || strlen( $tag ) !== 16 ) {
				return '';
			}
			return self::PREFIX_GCM . base64_encode( $iv . $tag . $raw );
		}

		// 回退：无 GCM 时使用 CBC + HMAC。
		$iv = openssl_random_pseudo_bytes( 16 );
		if ( false === $iv ) {
			return '';
		}
		$raw = openssl_encrypt( $plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $raw ) {
			return '';
		}
		$mac = hash_hmac( 'sha256', $iv . $raw, $key, true );
		return 'v1:' . base64_encode( $mac . $iv . $raw );
	}

	/**
	 * @param string $encoded 密文。
	 * @return string 明文，失败返回空字符串。
	 */
	public static function decrypt( $encoded ) {
		if ( $encoded === '' || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$key = self::key();

		if ( 0 === strpos( $encoded, self::PREFIX_GCM ) ) {
			$bin = base64_decode( substr( $encoded, strlen( self::PREFIX_GCM ) ), true );
			if ( false === $bin || strlen( $bin ) < 29 ) {
				return '';
			}
			$iv  = substr( $bin, 0, 12 );
			$tag = substr( $bin, 12, 16 );
			$raw = substr( $bin, 28 );
			$out = openssl_decrypt( $raw, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false === $out ? '' : $out;
		}

		if ( 0 === strpos( $encoded, 'v1:' ) ) {
			$bin = base64_decode( substr( $encoded, 3 ), true );
			if ( false === $bin || strlen( $bin ) < 49 ) {
				return '';
			}
			$mac = substr( $bin, 0, 32 );
			$iv  = substr( $bin, 32, 16 );
			$raw = substr( $bin, 48 );
			$calc = hash_hmac( 'sha256', $iv . $raw, $key, true );
			if ( ! hash_equals( $mac, $calc ) ) {
				return '';
			}
			$out = openssl_decrypt( $raw, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
			return false === $out ? '' : $out;
		}

		// 旧版无前缀 CBC（无 MAC），仅兼容历史数据。
		$bin = base64_decode( $encoded, true );
		if ( false === $bin || strlen( $bin ) < 17 ) {
			return '';
		}
		$iv  = substr( $bin, 0, 16 );
		$raw = substr( $bin, 16 );
		$out = openssl_decrypt( $raw, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
		return false === $out ? '' : $out;
	}

	/**
	 * @return string 32 字节密钥。
	 */
	private static function key() {
		$base = wp_salt( 'auth' );
		return substr( hash( 'sha256', $base, true ), 0, 32 );
	}
}
