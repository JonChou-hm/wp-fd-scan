<?php
/**
 * Widget Token Generator
 *
 * Generates HMAC-signed tokens for widget authentication.
 * Token format: Base64(shopId:timestamp:signature)
 *
 * The signature is calculated as: HMAC-SHA256(shopId:timestamp, apiKey)
 *
 * @package Neuroon_Search
 *
 * @note CACHING DESIGN DECISION (Fix #5 Documentation)
 *
 * This class uses static properties for per-request caching instead of WordPress
 * transients. This is intentional and safe because:
 *
 * 1. PHP Memory Model: Each PHP request runs in isolated memory space.
 *    Static properties are NOT shared between requests, even in PHP-FPM.
 *
 * 2. Concurrency Safety: Multiple concurrent requests each have their own
 *    copy of $cached_token and $cached_expiry. No race conditions possible.
 *
 * 3. Performance: Avoids database overhead from transients. Token generation
 *    is computationally cheap (single HMAC operation), so per-request regeneration
 *    is negligible. Caching prevents multiple regenerations within the SAME request
 *    (e.g., multiple widgets on one page).
 *
 * 4. Edge Cases Considered:
 *    - opcache preloading: Only preloads code, not runtime state
 *    - persistent connections: Still isolated per-request
 *    - shared memory extensions (APCu, etc.): Not used here
 *
 * If future requirements need cross-request caching (e.g., high-traffic sites
 * wanting to reduce HMAC computations), consider WordPress transients or object cache.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Widget_Token {

	/**
	 * Token lifetime in seconds (24 hours)
	 */
	const TOKEN_LIFETIME = 86400;

	/**
	 * Cache TTL - tokens are cached for 23 hours to reduce computation
	 * but refreshed well before expiry
	 */
	const CACHE_TTL = 82800;

	/**
	 * Cached token data
	 *
	 * Note: Static variables are intentionally used instead of WordPress transients.
	 * Each PHP request has its own memory space, so this is per-request caching.
	 * This prevents regenerating the token multiple times within the same page load
	 * (e.g., when multiple widgets are rendered). Using transients would add
	 * unnecessary database overhead since token generation is cheap (just HMAC).
	 */
	private static $cached_token = null;
	private static $cached_expiry = 0;
	private static $cached_key = null;

	/**
	 * Generate a signed widget token
	 *
	 * @param string|null $shop_id Shop ID (optional, uses stored value if null)
	 * @param string|null $api_key API Key (optional, uses stored value if null)
	 * @return string|WP_Error Token string or WP_Error on failure
	 */
	public static function generate( $shop_id = null, $api_key = null ) {
		if ( null === $shop_id ) {
			$shop_id = get_option( 'neuroon_shop_id', '' );
		}

		if ( null === $api_key ) {
			$api_key = function_exists( 'neuroon_get_api_key' ) ? neuroon_get_api_key() : get_option( 'neuroon_api_key', '' );
		}

		if ( empty( $shop_id ) || empty( $api_key ) ) {
			self::log_error( 'generation_failed', 'Shop ID or API Key not configured', array(
				'has_shop_id' => ! empty( $shop_id ),
				'has_api_key' => ! empty( $api_key ),
			) );
			return new WP_Error(
				'neuroon_token_error',
				__( 'Shop ID or API Key not configured', 'neuroon-search' )
			);
		}

		// Validate shop_id format
		if ( ! self::is_valid_shop_id( $shop_id ) ) {
			self::log_error( 'invalid_shop_id', 'Invalid shop ID format', array(
				'shop_id' => substr( $shop_id, 0, 20 ) . '...',
			) );
			return new WP_Error(
				'neuroon_token_error',
				__( 'Invalid Shop ID format', 'neuroon-search' )
			);
		}

		$now       = time();
		$cache_key = hash( 'sha256', $shop_id . ':' . $api_key );

		if ( self::$cached_token && self::$cached_key === $cache_key && self::$cached_expiry > ( $now + self::CACHE_TTL ) ) {
			return self::$cached_token;
		}

		$timestamp = $now;
		$expiry    = $now + self::TOKEN_LIFETIME;

		// Payload format expected by backend: shop_id:timestamp
		$payload   = $shop_id . ':' . $timestamp;
		$signature = hash_hmac( 'sha256', $payload, $api_key );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HMAC-SHA256 token (shop_id:timestamp:signature) serialized to base64 for widget auth, JWT-style. The API key NEVER leaves the server.
		$token     = base64_encode( $shop_id . ':' . $timestamp . ':' . $signature );

		self::$cached_token  = $token;
		self::$cached_expiry = $expiry;
		self::$cached_key    = $cache_key;

		do_action( 'neuroon_widget_token_generated', $token, $shop_id, $expiry );

		return apply_filters( 'neuroon_widget_token', $token, $shop_id );
	}

	/**
	 * Get token expiry timestamp
	 *
	 * Returns the expiry time of the current cached token, or generates
	 * a new token and returns its expiry.
	 *
	 * @return int Unix timestamp when token expires
	 */
	public static function get_expiry() {
		if ( ! self::$cached_expiry ) {
			self::generate();
		}
		return self::$cached_expiry;
	}

	/**
	 * Check if a token is expired
	 *
	 * Backend validates tokens using tokenValiditySeconds (default 300s).
	 * Plugin uses TOKEN_LIFETIME for cache coherence.
	 *
	 * @param string $token The token to check
	 * @return bool True if expired, false if valid
	 */
	public static function is_expired( $token ) {
		$parts = self::decode_token( $token );
		if ( ! $parts ) {
			return true;
		}

		return time() > ( (int) $parts['timestamp'] + self::TOKEN_LIFETIME );
	}

	/**
	 * Decode a token into its components
	 *
	 * @param string $token The token to decode
	 * @return array|false Array with shop_id, timestamp, signature or false on failure
	 */
	public static function decode_token( $token ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reverse of generate_token() above. Strict mode (true) returns false on invalid base64.
		$decoded = base64_decode( $token, true );
		if ( false === $decoded ) {
			return false;
		}

		$parts = explode( ':', $decoded );
		if ( count( $parts ) !== 3 ) {
			return false;
		}

		return array(
			'shop_id'   => $parts[0],
			'timestamp' => (int) $parts[1],
			'signature' => $parts[2],
		);
	}

	/**
	 * Clear the token cache
	 *
	 * Call this when shop settings change (shop_id, api_key, verification status)
	 */
	public static function clear_cache() {
		self::$cached_token  = null;
		self::$cached_expiry = 0;
		self::$cached_key    = null;
	}

	/**
	 * Check if widget configuration is valid
	 *
	 * @return bool True if all required configuration is present
	 */
	public static function is_valid_config() {
		$shop_id  = get_option( 'neuroon_shop_id', '' );
		$api_key  = function_exists( 'neuroon_get_api_key' ) ? neuroon_get_api_key() : get_option( 'neuroon_api_key', '' );
		$verified = get_option( 'neuroon_verified', false );

		$is_valid = ! empty( $shop_id ) && ! empty( $api_key ) && $verified;

		if ( ! $is_valid && function_exists( 'wp_get_current_user' ) && current_user_can( 'manage_options' ) ) {
			self::log_debug( 'config_check', 'Invalid widget configuration', array(
				'has_shop_id'  => ! empty( $shop_id ),
				'has_api_key'  => ! empty( $api_key ),
				'is_verified'  => (bool) $verified,
			) );
		}

		return $is_valid;
	}

	public static function store_has_no_gem() {
		if ( ! get_option( 'neuroon_verified', false ) ) {
			return false;
		}

		if ( 'inactive' !== get_option( 'neuroon_gem_last_state', '' ) ) {
			return false;
		}

		if ( class_exists( 'Neuroon_Cron_Manager' ) ) {
			Neuroon_Cron_Manager::request_gem_observation();
		}

		return true;
	}

	/**
	 * Validate shop ID format
	 *
	 * Accepts multiple formats for flexibility:
	 * - shop_{uuid} (e.g., shop_550e8400-e29b-41d4-a716-446655440000)
	 * - shop_{short-id} (e.g., shop_abc123)
	 * - Standard UUID without prefix (e.g., 550e8400-e29b-41d4-a716-446655440000)
	 *
	 * @param string $shop_id The shop ID to validate
	 * @return bool True if valid format
	 */
	private static function is_valid_shop_id( $shop_id ) {
		// Empty check
		if ( empty( $shop_id ) || ! is_string( $shop_id ) ) {
			return false;
		}

		// Format 1: shop_ prefix followed by alphanumeric and hyphens (8-58 chars)
		// Covers UUIDs with and without hyphens, and shorter IDs
		if ( preg_match( '/^shop_[a-f0-9\-]{8,58}$/i', $shop_id ) ) {
			return true;
		}

		// Format 2: Standard UUID without prefix (for backwards compatibility)
		// Pattern: 8-4-4-4-12 hex digits with hyphens
		if ( preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $shop_id ) ) {
			return true;
		}

		// Format 3: UUID without hyphens (32 hex chars)
		if ( preg_match( '/^[a-f0-9]{32}$/i', $shop_id ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Log an error message
	 *
	 * @param string $context Error context identifier
	 * @param string $message Error message
	 * @param array  $data    Additional data to log
	 */
	private static function log_error( $context, $message, $data = array() ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			neuroon_log( sprintf(
				'Neuroon Widget Token: [%s] %s %s',
				$context,
				$message,
				! empty( $data ) ? wp_json_encode( $data ) : ''
			) );
		}
	}

	/**
	 * Log a debug message (only when debug mode enabled)
	 *
	 * @param string $context Debug context identifier
	 * @param string $message Debug message
	 * @param array  $data    Additional data to log
	 */
	private static function log_debug( $context, $message, $data = array() ) {
		$debug_mode = get_option( 'neuroon_widget_debug', false );

		if ( $debug_mode || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			neuroon_log( sprintf(
				'Neuroon Widget Token: [DEBUG:%s] %s %s',
				$context,
				$message,
				! empty( $data ) ? wp_json_encode( $data ) : ''
			) );
		}
	}
}
