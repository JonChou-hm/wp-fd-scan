<?php
/**
 * Secure handling of the Anthropic API key (autoload off, optional at-rest encryption).
 *
 * Operational note: encryption is derived from `wp_salt( 'auth' )` and `wp_salt( 'secure_auth' )`. If you
 * rotate the WordPress salts in wp-config (e.g. AUTH_KEY, SECURE_AUTH_KEY), the stored key will no longer
 * be decryptable: re-enter the Anthropic API Key under Settings → Kinedio Chat.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Secrets
 */
class Kinedio_Secrets {

	/**
	 * Option name in wp_options.
	 */
	const OPTION_NAME = 'kinedio_anthropic_api_key';

	/**
	 * Encrypted value prefix (AES-256-GCM + IV + tag).
	 */
	const CIPHER_PREFIX = 'kinedio1:';

	/**
	 * Internal option: autoload + storage format migration (0 = not done, 2 = complete).
	 */
	const FORMAT_OPTION = 'kinedio_secrets_option_format';

	/**
	 * Plaintext API key for HTTP use (decrypts when needed).
	 *
	 * @return string
	 */
	public static function get_anthropic_api_key() {
		$raw = get_option( self::OPTION_NAME, '' );
		return self::decrypt_stored_secret( is_string( $raw ) ? $raw : '' );
	}

	/**
	 * Sanitize and encrypt before saving to wp_options (autoload = no on update_option).
	 *
	 * @param mixed $value POST value.
	 * @return string
	 */
	public static function sanitize_api_key_for_storage( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, self::CIPHER_PREFIX ) ) {
			return $value;
		}
		if ( self::openssl_ok() ) {
			$enc = self::encrypt_plaintext( $value );
			return '' !== $enc ? $enc : sanitize_text_field( $value );
		}
		return sanitize_text_field( $value );
	}

	/**
	 * One-time migration: autoload no for the key; encrypt any remaining plaintext values.
	 *
	 * @return void
	 */
	public static function maybe_upgrade_stored_api_key() {
		$step = (int) get_option( self::FORMAT_OPTION, 0 );
		if ( $step >= 2 ) {
			return;
		}

		if ( $step < 1 ) {
			self::force_option_autoload_no( self::OPTION_NAME );
			update_option( self::FORMAT_OPTION, 1, false );
		}

		$raw = get_option( self::OPTION_NAME, '' );
		if ( is_string( $raw ) && '' !== $raw && 0 !== strpos( $raw, self::CIPHER_PREFIX ) && self::openssl_ok() ) {
			$enc = self::encrypt_plaintext( $raw );
			if ( '' !== $enc ) {
				update_option( self::OPTION_NAME, $enc, false );
			}
		}

		update_option( self::FORMAT_OPTION, 2, false );
	}

	/**
	 * Decrypt the option value if encrypted, otherwise return the legacy plaintext.
	 *
	 * @param string $stored Option value.
	 * @return string
	 */
	private static function decrypt_stored_secret( $stored ) {
		$stored = trim( (string) $stored );
		if ( '' === $stored ) {
			return '';
		}
		if ( 0 !== strpos( $stored, self::CIPHER_PREFIX ) ) {
			return $stored;
		}
		if ( ! self::openssl_ok() ) {
			return '';
		}
		$b64 = substr( $stored, strlen( self::CIPHER_PREFIX ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- plugin encrypted payload.
		$bin = base64_decode( $b64, true );
		if ( false === $bin || strlen( $bin ) < 12 + 16 ) {
			return '';
		}
		$iv  = substr( $bin, 0, 12 );
		$tag = substr( $bin, 12, 16 );
		$ct  = substr( $bin, 28 );
		$key = self::derivation_key_32();
		$out = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		return false === $out ? '' : (string) $out;
	}

	/**
	 * Encrypt the API key with AES-256-GCM (random 12-byte IV, 16-byte tag).
	 *
	 * @param string $plain Plaintext.
	 * @return string Prefixed payload, or empty string on error.
	 */
	private static function encrypt_plaintext( $plain ) {
		$plain = trim( (string) $plain );
		if ( '' === $plain || ! self::openssl_ok() ) {
			return '';
		}
		if ( 0 === strpos( $plain, self::CIPHER_PREFIX ) ) {
			return $plain;
		}
		$key = self::derivation_key_32();
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
		if ( false === $ct || '' === $tag ) {
			return '';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- ciphertext serialization.
		return self::CIPHER_PREFIX . base64_encode( $iv . $tag . $ct );
	}

	/**
	 * Derive a 32-byte symmetric key from wp_salt (auth + secure_auth).
	 * Rotating the salts in wp-config requires re-entering the API key in settings (see file docblock).
	 *
	 * @return string 32-byte binary key (HMAC-SHA256 over WP salts).
	 */
	private static function derivation_key_32() {
		$material = wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		return hash_hmac( 'sha256', 'kinedio_anthropic_api_key_v1', $material, true );
	}

	/**
	 * Check OpenSSL availability and GCM cipher support.
	 *
	 * @return bool
	 */
	private static function openssl_ok() {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true );
	}

	/**
	 * Set autoload = no without changing the value (compat WP 6.0+).
	 *
	 * @param string $option_name Option name.
	 * @return void
	 */
	private static function force_option_autoload_no( $option_name ) {
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( $option_name, false );
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time autoload migration.
		$wpdb->update(
			$wpdb->options,
			array( 'autoload' => 'no' ),
			array(
				'option_name' => $option_name,
				'autoload'    => 'yes',
			),
			array( '%s' ),
			array( '%s', '%s' )
		);
		wp_cache_delete( $option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}
}
