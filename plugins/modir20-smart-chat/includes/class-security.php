<?php
/**
 * Security helpers: secret storage, hashing, rate limiting, input guards.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Security
 */
class Modir20_SC_Security {

	const SECRET_PREFIX = 'm20sc1:';

	/**
	 * Derive the encryption key from WordPress salts.
	 *
	 * @return string 32 raw bytes.
	 */
	private static function encryption_key() {
		$material = wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|m20sc-secret';
		return hash( 'sha256', $material, true );
	}

	/**
	 * Encrypt a secret for storage.
	 *
	 * Returns an empty string when no cipher is available so callers can fall
	 * back to refusing to store the secret instead of storing it in plain text.
	 *
	 * @param string $plain Plain text secret.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return '';
		}
		$key = self::encryption_key();

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plain, $nonce, $key );
			return self::SECRET_PREFIX . 'sodium:' . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		if ( function_exists( 'openssl_encrypt' ) ) {
			$cipher_name = 'aes-256-gcm';
			if ( in_array( $cipher_name, openssl_get_cipher_methods(), true ) ) {
				$iv  = random_bytes( 12 );
				$tag = '';
				$ct  = openssl_encrypt( $plain, $cipher_name, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
				if ( false !== $ct ) {
					return self::SECRET_PREFIX . 'openssl:' . base64_encode( $iv . $tag . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				}
			}
		}

		return '';
	}

	/**
	 * Decrypt a stored secret.
	 *
	 * @param string $payload Stored payload.
	 * @return string Empty string when unreadable.
	 */
	public static function decrypt( $payload ) {
		$payload = (string) $payload;
		if ( '' === $payload || 0 !== strpos( $payload, self::SECRET_PREFIX ) ) {
			return '';
		}

		$rest = substr( $payload, strlen( self::SECRET_PREFIX ) );
		$parts = explode( ':', $rest, 2 );
		if ( 2 !== count( $parts ) ) {
			return '';
		}

		$scheme = $parts[0];
		$raw    = base64_decode( $parts[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw ) {
			return '';
		}

		$key = self::encryption_key();

		if ( 'sodium' === $scheme && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$nonce_len = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
			if ( strlen( $raw ) <= $nonce_len ) {
				return '';
			}
			$nonce = substr( $raw, 0, $nonce_len );
			$ct    = substr( $raw, $nonce_len );
			$plain = sodium_crypto_secretbox_open( $ct, $nonce, $key );
			return is_string( $plain ) ? $plain : '';
		}

		if ( 'openssl' === $scheme && function_exists( 'openssl_decrypt' ) ) {
			if ( strlen( $raw ) <= 28 ) {
				return '';
			}
			$iv  = substr( $raw, 0, 12 );
			$tag = substr( $raw, 12, 16 );
			$ct  = substr( $raw, 28 );
			$out = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return is_string( $out ) ? $out : '';
		}

		return '';
	}

	/**
	 * Last four characters of a secret, safe to render in the admin UI.
	 *
	 * @param string $secret Plain secret.
	 * @return string
	 */
	public static function secret_hint( $secret ) {
		$secret = (string) $secret;
		if ( '' === $secret ) {
			return '';
		}
		return substr( $secret, -4 );
	}

	/**
	 * Random opaque identifier.
	 *
	 * @param int $bytes Entropy bytes.
	 * @return string Hex string.
	 */
	public static function random_id( $bytes = 16 ) {
		try {
			return bin2hex( random_bytes( $bytes ) );
		} catch ( Exception $e ) {
			return substr( hash( 'sha256', uniqid( (string) wp_rand(), true ) . microtime( true ) ), 0, $bytes * 2 );
		}
	}

	/**
	 * Hash a visitor session key before storing it.
	 *
	 * @param string $session_key Raw key.
	 * @return string
	 */
	public static function hash_session_key( $session_key ) {
		return hash_hmac( 'sha256', (string) $session_key, wp_salt( 'nonce' ) );
	}

	/**
	 * Constant time comparison for visitor session keys.
	 *
	 * @param string $provided Raw key from the client.
	 * @param string $stored   Stored hash.
	 * @return bool
	 */
	public static function verify_session_key( $provided, $stored ) {
		$provided = (string) $provided;
		$stored   = (string) $stored;
		if ( '' === $provided || '' === $stored ) {
			return false;
		}
		return hash_equals( $stored, self::hash_session_key( $provided ) );
	}

	/**
	 * Anonymised visitor IP (never stored raw).
	 *
	 * @return string
	 */
	public static function visitor_ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $ip ) {
			return '';
		}
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/**
	 * Truncated, sanitised user agent.
	 *
	 * @return string
	 */
	public static function visitor_user_agent() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return Modir20_SC_Text::substr( $ua, 0, 250 );
	}

	/**
	 * Increment a rate-limit counter.
	 *
	 * @param string $bucket Logical bucket name.
	 * @param int    $limit  Maximum hits allowed in the window.
	 * @param int    $window Window length in seconds.
	 * @return bool True when the caller is still within the limit.
	 */
	public static function rate_limit( $bucket, $limit, $window ) {
		$limit  = max( 1, (int) $limit );
		$window = max( 1, (int) $window );
		$key    = 'm20sc_rl_' . md5( $bucket );

		$data = get_transient( $key );
		if ( ! is_array( $data ) || ! isset( $data['count'], $data['start'] ) ) {
			$data = array(
				'count' => 0,
				'start' => time(),
			);
		}

		$elapsed = time() - (int) $data['start'];
		if ( $elapsed >= $window ) {
			$data = array(
				'count' => 0,
				'start' => time(),
			);
		}

		++$data['count'];
		set_transient( $key, $data, $window );

		return $data['count'] <= $limit;
	}

	/**
	 * Seconds until the caller may retry the bucket.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $window Window in seconds.
	 * @return int
	 */
	public static function retry_after( $bucket, $window ) {
		$data = get_transient( 'm20sc_rl_' . md5( $bucket ) );
		if ( ! is_array( $data ) || empty( $data['start'] ) ) {
			return (int) $window;
		}
		return max( 1, (int) $window - ( time() - (int) $data['start'] ) );
	}

	/**
	 * Per-IP bucket key for anonymous visitors.
	 *
	 * @param string $suffix Suffix.
	 * @return string
	 */
	public static function ip_bucket( $suffix ) {
		$hash = self::visitor_ip_hash();
		if ( '' === $hash ) {
			$hash = 'unknown';
		}
		return 'ip_' . substr( $hash, 0, 24 ) . '_' . $suffix;
	}

	/**
	 * Whether the current request comes from the same origin as the site.
	 *
	 * Used for anonymous mutations in addition to the visitor session key.
	 *
	 * @return bool
	 */
	public static function is_same_origin() {
		$origin = '';
		if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
			$origin = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$origin = sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		}

		if ( '' === $origin ) {
			// Some privacy browsers strip both headers; fall back to the session key alone.
			return true;
		}

		$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
		$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( ! $origin_host ) {
			return true;
		}

		return strtolower( (string) $origin_host ) === strtolower( (string) $site_host );
	}

	/**
	 * Detect obviously abusive repetition (same text sent many times quickly).
	 *
	 * @param string $conversation_id Conversation identifier.
	 * @param string $text            Message text.
	 * @return bool True when the message should be rejected.
	 */
	public static function is_repeated_flood( $conversation_id, $text ) {
		$key  = 'm20sc_flood_' . md5( $conversation_id . '|' . md5( $text ) );
		$hits = (int) get_transient( $key );
		set_transient( $key, $hits + 1, 5 * MINUTE_IN_SECONDS );
		return $hits >= 3;
	}

	/**
	 * Validate an uploaded file is really a PDF and within the size limit.
	 *
	 * @param string $path     Absolute path.
	 * @param int    $max_mb   Maximum size in megabytes.
	 * @return true|WP_Error
	 */
	public static function validate_pdf_file( $path, $max_mb = 10 ) {
		$path = (string) $path;

		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'm20sc_pdf_missing', __( 'فایل انتخاب‌شده در دسترس نیست.', 'modir20-smart-chat' ) );
		}

		$max_bytes = max( 1, (int) $max_mb ) * MB_IN_BYTES;
		if ( filesize( $path ) > $max_bytes ) {
			return new WP_Error(
				'm20sc_pdf_too_large',
				sprintf(
					/* translators: %d: maximum size in megabytes. */
					__( 'حجم فایل بیشتر از حد مجاز (%d مگابایت) است.', 'modir20-smart-chat' ),
					(int) $max_mb
				)
			);
		}

		$mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$mime = (string) finfo_file( $finfo, $path );
				finfo_close( $finfo );
			}
		}
		// Some hosts disable ext-fileinfo; the %PDF- signature check below still applies.
		if ( '' !== $mime && 'application/pdf' !== $mime ) {
			return new WP_Error( 'm20sc_pdf_mime', __( 'فقط فایل PDF مجاز است (نوع فایل شناسایی‌شده معتبر نیست).', 'modir20-smart-chat' ) );
		}

		// The 5-byte signature is read directly: WP_Filesystem is not guaranteed
		// to be available this early, and a partial read of the magic bytes has
		// no side effects on the uploaded file.
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return new WP_Error( 'm20sc_pdf_unreadable', __( 'خواندن فایل ممکن نشد.', 'modir20-smart-chat' ) );
		}
		$magic = fread( $handle, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( '%PDF-' !== $magic ) {
			return new WP_Error( 'm20sc_pdf_signature', __( 'امضای فایل PDF معتبر نیست.', 'modir20-smart-chat' ) );
		}

		return true;
	}
}
