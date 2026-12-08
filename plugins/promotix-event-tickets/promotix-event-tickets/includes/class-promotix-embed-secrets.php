<?php

defined( 'ABSPATH' ) || exit;

final class PromoTix_Embed_Secrets {
	private const OPTION = 'promotix_embed_connection';

	public static function save( string $token, string $user_id, string $environment, string $auth_mode = 'legacy' ): bool {
		if ( 'production' !== $environment || '' === $token || '' === $user_id ) return false;
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) return false;
		$key = self::key();
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$ciphertext = sodium_crypto_secretbox( $token, $nonce, $key );
		$value = array(
			'v' => 1,
			'token' => base64_encode( $nonce . $ciphertext ),
			'user_id' => sanitize_text_field( $user_id ),
			'environment' => 'production',
			'connected_at' => time(),
			'auth_mode' => 'cms_gateway' === $auth_mode ? 'cms_gateway' : 'legacy',
		);
		update_option( self::OPTION, $value, false );
		return is_array( get_option( self::OPTION ) );
	}

	public static function load(): ?array {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) return null;
		$value = get_option( self::OPTION );
		if ( ! is_array( $value ) || 'production' !== ( $value['environment'] ?? '' ) || empty( $value['token'] ) || empty( $value['user_id'] ) ) return null;
		$packed = base64_decode( (string) $value['token'], true );
		if ( false === $packed || strlen( $packed ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;
		$nonce = substr( $packed, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $packed, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
		if ( false === $plain ) return null;
		return array( 'token' => $plain, 'user_id' => (string) $value['user_id'], 'environment' => 'production', 'auth_mode' => (string) ( $value['auth_mode'] ?? 'legacy' ) );
	}

	public static function delete(): void {
		delete_option( self::OPTION );
	}

	private static function key(): string {
		$material = wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) . home_url( '/' );
		return sodium_crypto_generichash( $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
