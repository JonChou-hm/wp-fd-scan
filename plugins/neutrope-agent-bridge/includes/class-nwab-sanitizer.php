<?php
/**
 * Privacy helpers.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Protect sensitive token, IP and display data.
 */
final class NWAB_Sanitizer {

	/**
	 * Return a salted digest without storing the client IP.
	 *
	 * @return string First 32 hexadecimal HMAC characters for the validated address.
	 */
	public static function client_ip_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = sanitize_text_field( (string) apply_filters( 'nwab_client_ip', $ip ) );
		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Remove possible token and IP literals from free text.
	 *
	 * @param string $value Value to process.
	 *
	 * @return string Text with possible token and IP literals replaced by fixed markers.
	 */
	public static function redact( string $value ): string {
		$value = sanitize_text_field( $value );
		$value = preg_replace( '/nwab_[^\s<>"\x27]+/i', '[redacted-token]', $value );
		$value = preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[redacted-ip]', $value );
		// Deliberately broad: do not retain possible IPv6 literals in free text.
		$value = preg_replace( '/[a-f0-9:]*:[a-f0-9:]*:[a-f0-9:.%_-]*/i', '[redacted-ip]', $value );
		return $value;
	}

	/**
	 * Limit display text while preserving valid UTF-8.
	 *
	 * @param string $value Value to process.
	 * @param int    $length Maximum text length.
	 *
	 * @return string Bounded valid UTF-8 text.
	 */
	public static function truncate( string $value, int $length ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : wp_check_invalid_utf8( substr( $value, 0, $length ), true );
	}

	/**
	 * Read a bounded and redacted user-agent value.
	 *
	 * @return string Redacted user-agent text bounded to 191 characters or bytes.
	 */
	public static function user_agent(): string {
		$value = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return self::truncate( self::redact( $value ), 191 );
	}

	/**
	 * Omit user-controlled path suffixes and query values from logs.
	 *
	 * @param string $route REST route without query parameters.
	 *
	 * @return string Known namespace route or the fixed unmatched marker.
	 */
	public static function log_route( string $route ): string {
		if ( NWAB_Pages::route( $route ) ) {
			return $route;
		}
		$base = '/' . NWAB_REST_Controller::NWAB_REST_NAMESPACE;
		foreach ( array( '/health', '/site', '/plugins', '/theme', '/cron', '/options', '/posts' ) as $endpoint ) {
			if ( untrailingslashit( $route ) === $base . $endpoint ) {
				return $base . $endpoint;
			}
		}
		if ( preg_match( '#^' . preg_quote( $base, '#' ) . '/posts/[1-9][0-9]{0,9}(/meta)?/?$#D', $route, $matches ) ) {
			return $base . '/posts/[id]' . ( ! empty( $matches[1] ) ? '/meta' : '' );
		}
		return $base . '/[unmatched]';
	}

	/**
	 * Encrypt a token for temporary one-time display storage.
	 *
	 * @param string $token Plaintext token handled only in process memory.
	 *
	 * @return array|WP_Error Encrypted display envelope, or a safe error.
	 */
	public static function encrypt_token( string $token ) {
		$key = hash( 'sha256', wp_salt( 'auth' ) . 'nwab_one_time_token', true );
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return array(
				'type'   => 'sodium',
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Represent binary authenticated-encryption nonce, tag or ciphertext in the display envelope.
				'nonce'  => base64_encode( $nonce ),
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Represent binary authenticated-encryption nonce, tag or ciphertext in the display envelope.
				'cipher' => base64_encode( sodium_crypto_secretbox( $token, $nonce, $key ) ),
			);
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$nonce  = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $token, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );
			if ( false !== $cipher ) {
				return array(
					'type'   => 'openssl',
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Represent binary authenticated-encryption nonce, tag or ciphertext in the display envelope.
					'nonce'  => base64_encode( $nonce ),
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Represent binary authenticated-encryption nonce, tag or ciphertext in the display envelope.
					'tag'    => base64_encode( $tag ),
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Represent binary authenticated-encryption nonce, tag or ciphertext in the display envelope.
					'cipher' => base64_encode( $cipher ),
				);
			}
		}
		return new WP_Error( 'nwab_crypto_unavailable', __( 'Sodium or OpenSSL encryption is required to issue tokens.', 'neutrope-agent-bridge' ) );
	}

	/**
	 * Decrypt a validated display envelope without exposing failure details.
	 *
	 * @param array $payload Encrypted display envelope.
	 *
	 * @return string Validated plaintext token, or an empty string on any failure.
	 */
	public static function decrypt_token( array $payload ): string {
		// Reject malformed field types before calling crypto/base64 functions.
		foreach ( array( 'type', 'nonce', 'cipher' ) as $field ) {
			if ( ! isset( $payload[ $field ] ) || ! is_string( $payload[ $field ] ) ) {
				return '';
			}
		}
		if ( 'openssl' === $payload['type'] && ( ! isset( $payload['tag'] ) || ! is_string( $payload['tag'] ) ) ) {
			return '';
		}
		$key = hash( 'sha256', wp_salt( 'auth' ) . 'nwab_one_time_token', true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Strictly decode validated encryption-envelope fields; decoded bytes are never executed.
		$nonce = base64_decode( $payload['nonce'], true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Strictly decode validated encryption-envelope fields; decoded bytes are never executed.
		$cipher = base64_decode( $payload['cipher'], true );
		if ( false === $nonce || false === $cipher ) {
			return '';
		}
		$token = '';
		try {
			if ( 'sodium' === $payload['type'] && function_exists( 'sodium_crypto_secretbox_open' ) && SODIUM_CRYPTO_SECRETBOX_NONCEBYTES === strlen( $nonce ) && SODIUM_CRYPTO_SECRETBOX_MACBYTES <= strlen( $cipher ) ) {
				$token = (string) sodium_crypto_secretbox_open( $cipher, $nonce, $key );
			} elseif ( 'openssl' === $payload['type'] && function_exists( 'openssl_decrypt' ) && 12 === strlen( $nonce ) ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Strictly decode validated encryption-envelope fields; decoded bytes are never executed.
				$tag = base64_decode( $payload['tag'], true );
				if ( false !== $tag && 16 === strlen( $tag ) ) {
					$token = (string) openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );
				}
			}
		} catch ( Throwable $exception ) {
			// Never include token material or crypto exception details in an error.
			return '';
		}
		return 1 === preg_match( '/\Anwab_[a-z0-9]{12}_[A-Za-z0-9_-]{43}\z/', $token ) ? $token : '';
	}
}
