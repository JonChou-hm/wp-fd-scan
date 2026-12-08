<?php
/**
 * Twelve Legs Marketing SSO
 *
 * @package TWL_SSO
 * @author Twelve Legs Marketing
 * @license GPL-2.0-or-later
 * @link https://twelvelegsmarketing.com
 *
 * Note: Comprehensive test suite (39 tests) is available in the plugin's
 * Git repository at https://github.com/twelvelegsmarketing/twelve-legs-marketing-sso
 */

/**
 * Plugin Name: Twelve Legs Marketing SSO
 * Description: Single Sign On for Twelve Legs Marketing employees for site management.
 * Author: Twelve Legs Marketing
 * Author URI: https://twelvelegsmarketing.com
 * Version: 2.2
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: twelve-legs-marketing-sso
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA 02110-1301 USA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** =================== CONFIG =================== */
// seconds of clock skew tolerance.
define( 'TWL_SSO_LEEWAY', 120 );
// Per-kid JWK options (immutable keys; no expiration). Option name: twl_sso_jwk_{kid}.
define( 'TWL_SSO_JWK_OPTION_PREFIX', 'twl_sso_jwk_' );
// Rate limit: max failed SSO attempts per IP in one minute before lockout.
define( 'TWL_SSO_RATE_LIMIT_MAX_ATTEMPTS', 3 );
define( 'TWL_SSO_RATE_LIMIT_WINDOW', MINUTE_IN_SECONDS );
define( 'TWL_SSO_RATE_LIMIT_LOCKOUT', 5 * MINUTE_IN_SECONDS );

/**
 * Get list of allowed JWT issuers based on WordPress environment
 * Production: allows sso.twelvelegsmarketing.com and wpsso.twelvelegsmarketing.com
 * Development/Staging: also allows localhost:8443
 */
function twl_sso_allowed_issuers(): array {
	$allowed_issuers = array(
		'https://sso.twelvelegsmarketing.com',
		'https://wpsso.twelvelegsmarketing.com',
	);

	// Add localhost for non-production environments.
	if ( function_exists( 'wp_get_environment_type' ) ) {
		$env_type = wp_get_environment_type();
		if ( 'production' !== $env_type ) {
			$allowed_issuers[] = 'https://localhost:8443';
		}
	}
	return apply_filters( 'twl_sso_allowed_issuers', $allowed_issuers );
}
/** ======================================================== */

/**
 * Client IP for rate limiting and logging (prefers REMOTE_ADDR).
 */
function twl_sso_get_client_ip(): string {
	if ( ! empty( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}
	}
	return '0.0.0.0';
}

/**
 * Path to today's JSONL log file under uploads.
 */
function twl_sso_get_log_file(): string {
	$upload_dir = wp_upload_dir();
	if ( ! empty( $upload_dir['error'] ) ) {
		return '';
	}
	$log_dir = $upload_dir['basedir'] . '/twelve-legs-marketing-sso';
	if ( ! is_dir( $log_dir ) ) {
		wp_mkdir_p( $log_dir );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $log_dir . '/.htaccess', "Deny from all\n" );
	}
	return $log_dir . '/' . gmdate( 'Y-m-d' ) . '.log';
}

/**
 * Append one JSONL security event.
 *
 * @param string $event_type Event name.
 * @param array  $data       Additional structured data.
 */
function twl_sso_log_event( string $event_type, array $data ): void {
	$log_file = twl_sso_get_log_file();
	if ( ! $log_file ) {
		return;
	}
	$entry = array(
		'timestamp' => gmdate( 'c' ),
		'event'     => $event_type,
		'ip'        => twl_sso_get_client_ip(),
		'data'      => $data,
	);
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	file_put_contents( $log_file, wp_json_encode( $entry ) . "\n", FILE_APPEND | LOCK_EX );
}

/**
 * Set which roles are allowed to be asserted by the SSO (defense-in-depth).
 * Any other role in the token will be ignored and fallback to default behavior.
 */
function twl_sso_allowed_roles(): array {
	$all_roles = array_keys( wp_roles()->roles );
	return apply_filters( 'twl_sso_allowed_roles', $all_roles );
}

/**
 * Validate that the referrer is from an allowed SSO domain
 * Uses the same environment-based configuration as JWT issuer validation
 */
function twl_sso_validate_referrer(): bool {
	$referrer = wp_get_referer();
	if ( ! $referrer ) {
		return false;
	}

	// Get allowed issuers (which include the SSO domains).
	$allowed_issuers = twl_sso_allowed_issuers();

	foreach ( $allowed_issuers as $domain ) {
		if ( strpos( $referrer, $domain ) === 0 ) {
			return true;
		}
	}

	return false;
}
/**
 * Add SSO domains to allowed redirect hosts
 * This allows redirects back to the SSO service
 *
 * @param array $hosts Existing allowed hosts.
 */
function twl_sso_allowed_redirect_hosts( array $hosts ): array {
	$allowed_issuers = twl_sso_allowed_issuers();
	foreach ( $allowed_issuers as $issuer ) {
		$host = wp_parse_url( $issuer, PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
	}
	return array_unique( $hosts );
}
add_filter( 'allowed_redirect_hosts', 'twl_sso_allowed_redirect_hosts' );


/**
 * Option name for a cached JWK by kid.
 *
 * @param string $kid The key ID.
 * @return string
 */
function twl_sso_jwk_option_name( string $kid ): string {
	return TWL_SSO_JWK_OPTION_PREFIX . sanitize_key( $kid );
}

/**
 * Persist a single JWK in wp_options (no expiration; keys are immutable).
 *
 * @param array $jwk The JWK.
 */
function twl_sso_cache_jwk( array $jwk ): void {
	if ( empty( $jwk['kid'] ) || ! is_string( $jwk['kid'] ) ) {
		return;
	}
	update_option( twl_sso_jwk_option_name( $jwk['kid'] ), $jwk, false );
}

/**
 * Fetch JWKS from OIDC endpoint (uncached; callers cache per-kid).
 *
 * @return array The JWKS
 * @throws Exception If the JWKS fetch fails.
 */
function twl_sso_fetch_jwks(): array {
	$referrer = wp_get_referer();
	$jwks_url = null;

	if ( twl_sso_validate_referrer() ) {
		$jwks_url = add_query_arg( 'action', 'oidc.jwks', $referrer );
	}

	// Check if we have a valid JWKS URL.
	if ( ! $jwks_url ) {
		throw new Exception( 'No valid referrer for JWKS fetch' );
	}

	// Fetch JWKS.
	$response = wp_remote_get(
		$jwks_url,
		array(
			'timeout'   => 10,
			'sslverify' => true,
			'headers'   => array(
				'User-Agent' => 'TWL-SSO-WordPress-Plugin/2.0',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		throw new Exception( 'Failed to fetch JWKS: ' . esc_html( $response->get_error_message() ) );
	}

	$body = wp_remote_retrieve_body( $response );
	$jwks = json_decode( $body, true );

	if ( ! $jwks || ! isset( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) ) {
		throw new Exception( 'Invalid JWKS response' );
	}

	return $jwks;
}

/**
 * Get public key PEM from JWKS for a specific key ID.
 * Each kid is cached independently in wp_options so rotation can add keys without clearing others.
 *
 * @param string|null $kid The key ID.
 * @return string The public key PEM
 * @throws Exception If the key is not found in the JWKS.
 */
function twl_sso_get_public_key_from_jwks( ?string $kid = null ): string {
	if ( $kid ) {
		$cached = get_option( twl_sso_jwk_option_name( $kid ) );
		if ( is_array( $cached ) && isset( $cached['n'], $cached['e'] ) ) {
			return twl_sso_jwk_to_pem( $cached );
		}
	}

	$jwks = twl_sso_fetch_jwks();

	// Find the key with matching kid, or use the first key if no kid specified.
	$key = null;
	foreach ( $jwks['keys'] as $jwk ) {
		twl_sso_cache_jwk( $jwk );
		if ( null === $key && ( ! $kid || ( $jwk['kid'] ?? '' ) === $kid ) ) {
			$key = $jwk;
			break;
		}
	}

	if ( ! $key ) {
		throw new Exception( 'Key not found in JWKS' );
	}

	// Convert JWK to PEM.
	return twl_sso_jwk_to_pem( $key );
}

/**
 * Convert JWK to PEM format.
 *
 * @param array $jwk The JWK.
 * @return string The public key PEM
 * @throws Exception If the JWK is not an RSA key.
 * @throws Exception If the JWK is missing required components.
 */
function twl_sso_jwk_to_pem( array $jwk ): string {
	if ( ! isset( $jwk['kty'] ) || 'RSA' !== $jwk['kty'] ) {
		throw new Exception( 'Only RSA keys are supported' );
	}

	if ( ! isset( $jwk['n'] ) || ! isset( $jwk['e'] ) ) {
		throw new Exception( 'Missing required key components' );
	}

	// Decode base64url encoded values.
	$n = ltrim( twl_sso_b64url_decode( $jwk['n'] ), "\x00" ); // strip leading zeros.
	$e = ltrim( twl_sso_b64url_decode( $jwk['e'] ), "\x00" );

	// RSAPublicKey ::= SEQUENCE { modulus INTEGER, publicExponent INTEGER }.
	$rsa_pub = twl_sso_asn1_sequence(
		twl_sso_asn1_integer( $n ) .
		twl_sso_asn1_integer( $e )
	);

	// AlgorithmIdentifier for rsaEncryption: 1.2.840.113549.1.1.1 + NULL.
	$alg_id = hex2bin( '300d06092a864886f70d0101010500' );

	// SubjectPublicKeyInfo ::= SEQUENCE { algorithm AlgorithmIdentifier, subjectPublicKey BIT STRING }.
	$spki = twl_sso_asn1_sequence(
		$alg_id .
		twl_sso_asn1_bitstring( $rsa_pub )
	);

	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used for legitimate PEM key generation.
	$chunks = chunk_split( base64_encode( $spki ), 64, "\n" );
	$pem    = sprintf( "-----BEGIN PUBLIC KEY-----\n%s-----END PUBLIC KEY-----\n", $chunks );

	// Quick sanity check: can OpenSSL read it?
	if ( ! openssl_pkey_get_public( $pem ) ) {
		throw new Exception( 'Generated PEM failed to load in OpenSSL.' );
	}

	return $pem;
}

/**
 * Base64Url helpers.
 *
 * @param string $data The base64url encoded data to decode.
 * @return string The decoded data.
 */
function twl_sso_b64url_decode( string $data ): string {
	$remainder = strlen( $data ) % 4;
	if ( $remainder ) {
		$data .= str_repeat( '=', 4 - $remainder );
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Used for legitimate JWT token decoding
	$decoded = base64_decode( strtr( $data, '-_', '+/' ) );
	return $decoded ? $decoded : '';
}

/**
 * ASN.1 helper functions for PEM generation.
 */

/**
 * Generate ASN.1 length encoding.
 *
 * @param string $val The value to encode.
 * @return string The ASN.1 length encoding.
 */
function twl_sso_asn1_len( string $val ): string {
	$len = strlen( $val );
	if ( $len < 0x80 ) {
		return chr( $len );
	}
	$bytes = ltrim( pack( 'N', $len ), "\x00" );
	return chr( 0x80 | strlen( $bytes ) ) . $bytes;
}

/**
 * Generate ASN.1 integer encoding.
 *
 * @param string $big_endian The big-endian integer bytes.
 * @return string The ASN.1 integer encoding.
 */
function twl_sso_asn1_integer( string $big_endian ): string {
	// Ensure at least one byte.
	if ( '' === $big_endian ) {
		$big_endian = "\x00";
	}
	// If high bit set, prepend 0x00 for positive INTEGER.
	if ( ord( $big_endian[0] ) & 0x80 ) {
		$big_endian = "\x00" . $big_endian;
	}
	return "\x02" . twl_sso_asn1_len( $big_endian ) . $big_endian;
}

/**
 * Generate ASN.1 sequence encoding.
 *
 * @param string $payload The sequence payload.
 * @return string The ASN.1 sequence encoding.
 */
function twl_sso_asn1_sequence( string $payload ): string {
	return "\x30" . twl_sso_asn1_len( $payload ) . $payload;
}

/**
 * Generate ASN.1 bit string encoding.
 *
 * @param string $payload The bit string payload.
 * @return string The ASN.1 bit string encoding.
 */
function twl_sso_asn1_bitstring( string $payload ): string {
	// BIT STRING has "number of unused bits" byte first (0 here).
	$content = "\x00" . $payload;
	return "\x03" . twl_sso_asn1_len( $content ) . $content;
}

/**
 * Transient key for replay detection.
 *
 * @param string $jwt     Full JWT string.
 * @param array  $payload Decoded payload.
 */
function twl_sso_replay_transient_key( string $jwt, array $payload ): string {
	$jti = isset( $payload['jti'] ) && is_string( $payload['jti'] ) && '' !== $payload['jti']
		? $payload['jti']
		: hash( 'sha256', $jwt );
	return 'twl_sso_jti_' . hash( 'sha256', $jti );
}

/**
 * Verify RS256 JWT and return claims as array.
 *
 * @param string $jwt The JWT token to verify.
 * @param array  $allowed_issuers Array of allowed issuer URLs.
 * @param string $expected_aud Expected audience.
 * @return array The JWT claims
 * @throws Exception On any validation error.
 */
function twl_sso_verify_jwt( string $jwt, array $allowed_issuers, string $expected_aud ): array {
	$parts = explode( '.', $jwt );
	if ( count( $parts ) !== 3 ) {
		throw new Exception( 'Malformed token' );
	}

	[$h64, $p64, $s64] = $parts;
	$header            = json_decode( twl_sso_b64url_decode( $h64 ), true, 8 );
	$payload           = json_decode( twl_sso_b64url_decode( $p64 ), true, 8 );
	$sig               = twl_sso_b64url_decode( $s64 );

	if ( false === $header || false === $payload ) {
		throw new Exception( 'Malformed token' );
	}

	if ( ! isset( $header['alg'] ) || 'RS256' !== $header['alg'] ) {
		throw new Exception( 'Unsupported alg' );
	}

	// Get the key ID from the header.
	$kid = $header['kid'] ?? null;

	// Fetch the public key from JWKS.
	$public_key_pem = twl_sso_get_public_key_from_jwks( $kid );

	$data = $h64 . '.' . $p64;
	$pub  = openssl_pkey_get_public( $public_key_pem );
	if ( ! $pub ) {
		throw new Exception( 'Invalid public key' );
	}
	$verified = openssl_verify( $data, $sig, $pub, OPENSSL_ALGO_SHA256 );
	if ( 1 !== $verified ) {
		throw new Exception( 'Bad signature' );
	}

	$now    = time();
	$leeway = (int) TWL_SSO_LEEWAY;

	if ( ! empty( $payload['nbf'] ) && $payload['nbf'] > $now + $leeway ) {
		throw new Exception( 'Token not yet valid' );
	}
	if ( empty( $payload['exp'] ) || $payload['exp'] < $now - $leeway ) {
		throw new Exception( 'Token expired' );
	}
	if ( empty( $payload['iss'] ) ) {
		throw new Exception( 'Missing issuer' );
	}

	// Check if the token issuer is in the allowed issuers list.
	$token_issuer = rtrim( $payload['iss'], '/' );
	$issuer_valid = false;
	foreach ( $allowed_issuers as $allowed_issuer ) {
		if ( rtrim( $allowed_issuer, '/' ) === $token_issuer ) {
			$issuer_valid = true;
			break;
		}
	}

	if ( ! $issuer_valid ) {
		throw new Exception( 'Bad issuer: ' . esc_html( $payload['iss'] ) );
	}
	if ( empty( $payload['aud'] ) ) {
		throw new Exception( 'Missing aud' );
	}
	// Allow both home_url with and without trailing slash.
	$aud_norm   = rtrim( (string) $payload['aud'], '/' );
	$expect_aud = rtrim( $expected_aud, '/' );
	if ( $aud_norm !== $expect_aud ) {
		throw new Exception( 'Bad audience' );
	}

	$replay_key = twl_sso_replay_transient_key( $jwt, $payload );
	if ( get_transient( $replay_key ) ) {
		throw new Exception( 'Token already used' );
	}

	$ttl = (int) $payload['exp'] - $now + $leeway;
	if ( $ttl < 1 ) {
		$ttl = 1;
	}
	set_transient( $replay_key, 1, $ttl );

	return $payload;
}

/**
 * Enforce rate limits before processing SSO (3 failures/minute, 5-minute lockout).
 *
 * @param string $ip Client IP.
 */
function twl_sso_check_rate_limit( string $ip ): void {
	$lockout_key  = 'twl_sso_lockout_' . hash( 'sha256', $ip );
	$attempts_key = 'twl_sso_attempts_' . hash( 'sha256', $ip );

	if ( get_transient( $lockout_key ) ) {
		twl_sso_log_event(
			'rate_limit_lockout',
			array(
				'ip' => $ip,
			)
		);
		wp_die( 'Too many failed attempts. Please try again later.', 'SSO Error', array( 'response' => 429 ) );
	}

	$attempts = (int) get_transient( $attempts_key );
	if ( $attempts >= TWL_SSO_RATE_LIMIT_MAX_ATTEMPTS ) {
		set_transient( $lockout_key, 1, TWL_SSO_RATE_LIMIT_LOCKOUT );
		delete_transient( $attempts_key );
		twl_sso_log_event(
			'rate_limit_lockout',
			array(
				'ip' => $ip,
			)
		);
		wp_die( 'Too many failed attempts. Please try again later.', 'SSO Error', array( 'response' => 429 ) );
	}
}

/**
 * Record a failed SSO attempt for rate limiting.
 *
 * @param string $ip Client IP.
 */
function twl_sso_record_failed_attempt( string $ip ): void {
	$attempts_key = 'twl_sso_attempts_' . hash( 'sha256', $ip );
	$attempts     = (int) get_transient( $attempts_key );
	set_transient( $attempts_key, $attempts + 1, TWL_SSO_RATE_LIMIT_WINDOW );
}

/**
 * Clear rate-limit counters after successful login.
 *
 * @param string $ip Client IP.
 */
function twl_sso_clear_rate_limit( string $ip ): void {
	delete_transient( 'twl_sso_attempts_' . hash( 'sha256', $ip ) );
	delete_transient( 'twl_sso_lockout_' . hash( 'sha256', $ip ) );
}

/**
 * Generic SSO failure response; logs detailed reason internally.
 *
 * @param string $reason   Internal failure reason for logs.
 * @param int    $response HTTP status code.
 */
function twl_sso_auth_failed( string $reason, int $response = 403 ): void {
	twl_sso_log_event(
		'login_failed',
		array(
			'reason' => $reason,
		)
	);
	twl_sso_record_failed_attempt( twl_sso_get_client_ip() );
	wp_die( 'SSO authentication failed.', 'SSO Error', array( 'response' => $response ) );
}

/**
 * Handle inbound SSO: /wp-login.php?action=twl_sso&token=...
 */
/**
 * Extract the SSO token from the request (caller must verify action=twl_sso).
 */
function twl_sso_extract_token(): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- SSO token-based authentication doesn't use nonces
	return sanitize_text_field( wp_unslash( $_REQUEST['token'] ?? '' ) );
}

/**
 * Validate the SSO request and extract claims from JWT.
 *
 * @param string $token The JWT token to validate.
 * @return array The validated claims.
 */
function twl_sso_validate_request_and_extract_claims( string $token ): array {
	// Validate referrer for security.
	if ( ! twl_sso_validate_referrer() ) {
		twl_sso_auth_failed( 'Invalid referrer' );
	}

	$aud = home_url();
	try {
		$claims = twl_sso_verify_jwt( $token, twl_sso_allowed_issuers(), $aud );
	} catch ( Exception $e ) {
		twl_sso_auth_failed( $e->getMessage() );
	}

	return $claims;
}

/**
 * Extract and validate email from claims.
 *
 * @param array $claims The JWT claims.
 * @return string The validated email address.
 */
function twl_sso_extract_and_validate_email( array $claims ): string {
	$email = strtolower( $claims['email'] ?? $claims['sub'] ?? '' );
	if ( ! $email || ! is_email( $email ) ) {
		twl_sso_auth_failed( 'Invalid email in token' );
	}

	// Optional extra allowlist check to deny access to emails.
	$allow = apply_filters( 'twl_sso_allow_email', true, $email, $claims );
	if ( ! $allow ) {
		twl_sso_auth_failed( 'Email not allowed' );
	}

	return $email;
}

/**
 * Get or create a user for the given email.
 *
 * @param string $email The email address.
 * @param array  $claims The JWT claims.
 * @return WP_User The user object.
 */
function twl_sso_get_or_create_user( string $email, array $claims ): WP_User {
	$user = get_user_by( 'email', $email );
	if ( ! $user ) {
		$user = twl_sso_create_user( $email, $claims );
	}
	return $user;
}

/**
 * Create a new user with the given email and claims.
 *
 * @param string $email The email address.
 * @param array  $claims The JWT claims.
 * @return WP_User The created user object.
 */
function twl_sso_create_user( string $email, array $claims ): WP_User {
	$base = sanitize_user( preg_replace( '/@.*/', '', $email ), true );
	if ( ! $base ) {
		$base = 'user';
	}
	$login = $base;
	$i     = 1;
	while ( username_exists( $login ) ) {
		$login = $base . ( $i++ );
	}

	$pass = wp_generate_password( 24, true, true );
	$uid  = wp_create_user( $login, $pass, $email );

	if ( is_wp_error( $uid ) ) {
		twl_sso_auth_failed( 'Failed creating user: ' . $uid->get_error_message() );
	}

	wp_update_user(
		array(
			'ID'           => $uid,
			'display_name' => $claims['name'] ?? $login,
			'first_name'   => $claims['given_name'] ?? '',
			'last_name'    => $claims['family_name'] ?? '',
		)
	);

	return get_user_by( 'id', $uid );
}

/**
 * Assign role to user based on claims.
 *
 * @param WP_User $user The user object.
 * @param array   $claims The JWT claims.
 */
function twl_sso_assign_user_role( WP_User $user, array $claims ): void {
	// If the token carries a role and it's allowed, enforce it (create-or-update).
	$role    = $claims['wp_role'] ?? null;
	$allowed = twl_sso_allowed_roles();

	if ( $role && in_array( $role, $allowed, true ) && get_role( $role ) ) {
		// Set single role (common pattern). If you use caps, adjust as needed.
		$wu = new WP_User( $user->ID );
		$wu->set_role( $role );
	} elseif ( ! $user->roles ) {
		// Ensure at least default role.
		$def = get_option( 'default_role', 'subscriber' );
		if ( $def && get_role( $def ) ) {
			$wu = new WP_User( $user->ID );
			$wu->set_role( $def );
		}
	}
}

/**
 * Log in the user and redirect.
 *
 * @param WP_User $user The user object.
 * @param string  $ip    Client IP for clearing rate limits.
 */
function twl_sso_login_user_and_redirect( WP_User $user, string $ip ): void {
	if ( ! function_exists( 'wp_set_auth_cookie' ) ) {
		require_once ABSPATH . 'wp-includes/pluggable.php';
	}

	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true, is_ssl() );
	do_action( 'wp_login', $user->user_login, $user );

	twl_sso_clear_rate_limit( $ip );
	twl_sso_log_event(
		'login_success',
		array(
			'user_id' => $user->ID,
			'email'   => $user->user_email,
		)
	);

	$redirect_to = admin_url();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- SSO token-based authentication doesn't use nonces
	if ( ! empty( $_REQUEST['redirect_to'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- SSO token-based authentication doesn't use nonces
		$requested   = esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) );
		$redirect_to = wp_validate_redirect( $requested, $redirect_to );
	}
	wp_safe_redirect( $redirect_to );
	exit;
}

/**
 * Main SSO login handler - orchestrates the entire flow
 */
function twl_sso_handle_login(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- SSO token-based authentication doesn't use nonces
	$action = sanitize_text_field( wp_unslash( $_REQUEST['action'] ?? '' ) );
	if ( 'twl_sso' !== $action ) {
		return;
	}

	$ip = twl_sso_get_client_ip();
	twl_sso_check_rate_limit( $ip );

	$token = twl_sso_extract_token();
	if ( ! $token ) {
		twl_sso_auth_failed( 'Missing token' );
	}

	$claims = twl_sso_validate_request_and_extract_claims( $token );
	$email  = twl_sso_extract_and_validate_email( $claims );
	$user   = twl_sso_get_or_create_user( $email, $claims );
	twl_sso_assign_user_role( $user, $claims );
	twl_sso_login_user_and_redirect( $user, $ip );
}

add_action( 'login_init', 'twl_sso_handle_login' );
