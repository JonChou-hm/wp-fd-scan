<?php
/**
 * Inboxy Security Handler
 *
 * Handles encryption and secure storage of API tokens
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts the API token and webhook secret this plugin stores
 * in `wp_options`, keyed from the site's own WordPress salts (or a
 * per-install random key when those salts are unusable — see WP-SEC-003).
 */
class Inboxy_Security {

	/**
	 * Option name for the encrypted token.
	 *
	 * `inboxy2_` and not `inboxy_wc_`: the old connector's uninstall.php
	 * deletes the `inboxy_wc_` name, and it is still installed on every store
	 * upgrading from it. See Inboxy_Options.
	 */
	const TOKEN_OPTION = 'inboxy2_api_token_encrypted';

	/**
	 * Option name for the encrypted webhook secret (the same per-company
	 * secret Inboxy hands out for the main WooCommerce webhooks; reused to
	 * sign the abandoned-cart sender's payloads).
	 */
	const WEBHOOK_SECRET_OPTION = 'inboxy2_webhook_secret_encrypted';

	/**
	 * Option name for the per-install random encryption key (non-autoloaded).
	 * Used only when WordPress salts are unavailable/default so we never fall
	 * back to a globally-known static key.
	 */
	const INSTALL_KEY_OPTION = 'inboxy2_encryption_key';

	/**
	 * WordPress' own placeholder value for unset salts.
	 */
	const SALT_PLACEHOLDER = 'put your unique phrase here';

	/**
	 * Get encryption key.
	 *
	 * WP-SEC-003: never fall back to a hard-coded static string. When the site
	 * has real AUTH_KEY/AUTH_SALT salts we derive from them (backward
	 * compatible with tokens encrypted before this fix). When salts are
	 * missing or still the WordPress placeholder, we use a per-install 256-bit
	 * random key stored in a non-autoloaded option, so every install has
	 * unique keying material regardless of wp-config.php state.
	 *
	 * @see Tickets/37-WordPress-Plugin/WP-SEC-003-encryption-key-fallback-static-default.md
	 */
	private function get_encryption_key() {
		if ( $this->salts_are_usable() ) {
			// Derive a 32-byte key from the site's real salts.
			return hash( 'sha256', AUTH_KEY . AUTH_SALT, true );
		}

		// No usable salts: use (or lazily generate) a per-install random key.
		return $this->get_install_key();
	}

	/**
	 * Whether AUTH_KEY and AUTH_SALT are defined with real (non-placeholder)
	 * values we can safely derive keying material from.
	 */
	private function salts_are_usable() {
		if ( ! defined( 'AUTH_KEY' ) || ! defined( 'AUTH_SALT' ) ) {
			return false;
		}
		if ( AUTH_KEY === '' || AUTH_SALT === '' ) {
			return false;
		}
		if ( AUTH_KEY === self::SALT_PLACEHOLDER || AUTH_SALT === self::SALT_PLACEHOLDER ) {
			return false;
		}
		return true;
	}

	/**
	 * Load, or lazily generate, the per-install 256-bit random encryption key.
	 * Stored base64-encoded in a non-autoloaded option so it is never exposed
	 * to autoloaded-option scrapers and is unique per site.
	 *
	 * @see Tickets/37-WordPress-Plugin/WP-SEC-003-encryption-key-fallback-static-default.md
	 */
	private function get_install_key() {
		$stored = Inboxy_Options::get( self::INSTALL_KEY_OPTION, '' );

		if ( ! empty( $stored ) ) {
			$decoded = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decodes our own stored encryption key, not obfuscated code.
			if ( false !== $decoded && 32 === strlen( $decoded ) ) {
				return $decoded;
			}
		}

		// Generate a fresh 256-bit key.
		if ( function_exists( 'random_bytes' ) ) {
			$key = random_bytes( 32 );
		} elseif ( function_exists( 'openssl_random_pseudo_bytes' ) ) {
			$key = openssl_random_pseudo_bytes( 32 );
		} else {
			// Extremely old PHP with no CSPRNG: still avoid a static default by
			// deriving from site-unique, hard-to-guess runtime values.
			$key = hash( 'sha256', wp_generate_password( 64, true, true ) . microtime( true ) . get_site_url(), true );
		}

		// Store without autoload so it is not bulk-loaded on every request.
		Inboxy_Options::set( self::INSTALL_KEY_OPTION, base64_encode( $key ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes raw key bytes for storage in a text option, not obfuscated code.

		return $key;
	}

	/**
	 * Encrypt data using sodium if available, otherwise OpenSSL.
	 *
	 * @param string $data Plaintext to encrypt — the API token or webhook secret.
	 * @return string Ciphertext, base64-encoded so it is safe to store in a text option.
	 */
	private function encrypt( $data ) {
		$key = $this->get_encryption_key();

		// Prefer sodium (PHP 7.2+).
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce     = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$encrypted = sodium_crypto_secretbox( $data, $nonce, $key );
			return base64_encode( $nonce . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes ciphertext for storage in a text option, not obfuscated code.
		}

		// Fallback to OpenSSL.
		if ( function_exists( 'openssl_encrypt' ) ) {
			$cipher    = 'aes-256-cbc';
			$iv_length = openssl_cipher_iv_length( $cipher );
			$iv        = openssl_random_pseudo_bytes( $iv_length );
			$encrypted = openssl_encrypt( $data, $cipher, $key, OPENSSL_RAW_DATA, $iv );
			return base64_encode( $iv . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes ciphertext for storage in a text option, not obfuscated code.
		}

		// Last resort: base64 encoding (not secure, but better than plaintext).
		return base64_encode( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- last-resort encoding for storage, not obfuscated code.
	}

	/**
	 * Decrypt data.
	 *
	 * @param string $encrypted_data Base64-encoded ciphertext previously produced by self::encrypt().
	 * @return string|null Decrypted plaintext, or null if the value is empty, malformed, or fails to decrypt/authenticate under the current key.
	 */
	private function decrypt( $encrypted_data ) {
		if ( empty( $encrypted_data ) ) {
			return null;
		}

		$key     = $this->get_encryption_key();
		$decoded = base64_decode( $encrypted_data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decodes our own stored ciphertext, not obfuscated code.

		if ( false === $decoded ) {
			return null;
		}

		// WP-SEC-003: sodium is AUTHENTICATED. If sodium is available and the
		// blob is a well-formed secretbox, a failed open means the wrong key or
		// corruption (e.g. ciphertext written under the old static key) — treat
		// it as "disconnected" (null) rather than falling through to
		// unauthenticated AES-CBC, which can return GARBAGE instead of failing.
		if ( function_exists( 'sodium_crypto_secretbox_open' ) ) {
			if ( strlen( $decoded ) >= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				$nonce      = substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$ciphertext = substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$decrypted  = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
				return false !== $decrypted ? $decrypted : null;
			}
			// Too short to be a sodium secretbox — not our ciphertext.
			return null;
		}

		// No libsodium on this host: legacy OpenSSL path (returns null on failure).
		return $this->decrypt_openssl( $decoded, $key );
	}

	/**
	 * Decrypt with OpenSSL.
	 *
	 * @param string $decoded Raw (already base64-decoded) blob: IV followed by ciphertext.
	 * @param string $key     32-byte key from self::get_encryption_key().
	 * @return string|null Decrypted plaintext, or null if OpenSSL is unavailable, the blob is too short to contain an IV, or decryption fails.
	 */
	private function decrypt_openssl( $decoded, $key ) {
		// WP-SEC-003: never return raw base64 garbage when OpenSSL is missing —
		// fail closed (null = disconnected) instead.
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}

		$cipher    = 'aes-256-cbc';
		$iv_length = openssl_cipher_iv_length( $cipher );

		if ( strlen( $decoded ) < $iv_length ) {
			return null;
		}

		$iv         = substr( $decoded, 0, $iv_length );
		$ciphertext = substr( $decoded, $iv_length );

		// openssl_decrypt returns false on padding/key failure — normalize to null.
		$result = openssl_decrypt( $ciphertext, $cipher, $key, OPENSSL_RAW_DATA, $iv );
		return false === $result ? null : $result;
	}

	/**
	 * Store API token securely.
	 *
	 * @param string $token Plaintext Inboxy API token to encrypt and persist in wp_options.
	 */
	public function store_api_token( $token ) {
		$encrypted = $this->encrypt( $token );
		Inboxy_Options::set( self::TOKEN_OPTION, $encrypted );
	}

	/**
	 * Get stored API token
	 */
	public function get_api_token() {
		$encrypted = Inboxy_Options::get( self::TOKEN_OPTION, '' );

		if ( empty( $encrypted ) ) {
			return null;
		}

		return $this->decrypt( $encrypted );
	}

	/**
	 * Delete stored API token
	 */
	public function delete_api_token() {
		Inboxy_Options::delete( self::TOKEN_OPTION );
	}

	/**
	 * Check if API token is stored
	 */
	public function has_api_token() {
		return ! empty( Inboxy_Options::get( self::TOKEN_OPTION, '' ) );
	}

	/**
	 * Whether a token is stored but can no longer be decrypted on this site.
	 *
	 * Fable-Review 09 P38: the key is derived from AUTH_KEY / AUTH_SALT (or the
	 * per-install key). When those change — a security plugin "regenerate
	 * salts" button, a host migration, a restored wp-config.php — every stored
	 * secret decrypts to null: orders, carts and WhatsApp login stop reaching
	 * Inboxy while the plugin still says Connected. The admin uses this to say
	 * so and ask for a reconnect.
	 *
	 * @return bool True when a stored token exists and does not decrypt.
	 */
	public function stored_token_unreadable() {
		return $this->has_api_token() && null === $this->get_api_token();
	}

	/**
	 * Store webhook secret securely (same encryption as the API token).
	 *
	 * @param string $secret Plaintext per-company HMAC secret to encrypt and persist in wp_options.
	 */
	public function store_webhook_secret( $secret ) {
		$encrypted = $this->encrypt( $secret );
		Inboxy_Options::set( self::WEBHOOK_SECRET_OPTION, $encrypted );
	}

	/**
	 * Get stored webhook secret
	 */
	public function get_webhook_secret() {
		$encrypted = Inboxy_Options::get( self::WEBHOOK_SECRET_OPTION, '' );

		if ( empty( $encrypted ) ) {
			return null;
		}

		return $this->decrypt( $encrypted );
	}

	/**
	 * Delete stored webhook secret
	 */
	public function delete_webhook_secret() {
		Inboxy_Options::delete( self::WEBHOOK_SECRET_OPTION );
	}

	/**
	 * Validate token format (basic check).
	 *
	 * @param string $token Candidate API token, as typed or pasted by the merchant, before it is ever sent to Inboxy for real validation.
	 * @return bool True if the token is a plausible shape (long enough, safe character set); false otherwise.
	 */
	public function validate_token_format( $token ) {
		// Token should be non-empty and at least 20 characters.
		if ( empty( $token ) || strlen( $token ) < 20 ) {
			return false;
		}

		// Should only contain alphanumeric, underscore, dash, or dots.
		if ( ! preg_match( '/^[a-zA-Z0-9_\-\.]+$/', $token ) ) {
			return false;
		}

		return true;
	}
}
