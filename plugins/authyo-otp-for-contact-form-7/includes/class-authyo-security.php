<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CF7_Authyo_Security {
	private static function key(): string {
		$base = wp_salt( 'secure_auth' ) . wp_salt( 'auth' );
		return hash( 'sha256', $base, true );
	}

	private static function iv(): string {
		$base = wp_salt( 'logged_in' );
		return substr( hash( 'sha256', $base, true ), 0, 16 );
	}

	public static function encrypt( string $plain ): string {
		if ( $plain === '' ) return '';
		if ( function_exists( 'openssl_encrypt' ) ) {
			$c = openssl_encrypt( $plain, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, self::iv() );
			return base64_encode( $c );
		}
		return base64_encode( $plain );
	}

	public static function decrypt( string $encoded ): string {
		if ( $encoded === '' ) return '';
		$raw = base64_decode( $encoded, true );
		if ( $raw === false ) return '';
		if ( function_exists( 'openssl_decrypt' ) ) {
			$p = openssl_decrypt( $raw, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, self::iv() );
			return $p !== false ? $p : '';
		}
		return $raw;
	}
}

if ( ! class_exists( 'AuthyoCF7\\Security' ) ) {
	class_alias( 'CF7_Authyo_Security', 'AuthyoCF7\\Security' );
}
