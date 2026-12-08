<?php
/**
 * Fixed configuration for the connector.
 *
 * These values are fixed in code and cannot be changed or extended on an
 * individual site.
 *
 * @package EmailSendCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fixed configuration for the connector.
 */
final class EmailSendCheck_Config {

	/** Name shown to site admins. */
	const SERVICE_NAME = 'EmailSendCheck.com';

	/**
	 * Service public keys: key id => base64-encoded Ed25519 public key (32 bytes).
	 * Keep the previous key listed for a release or two when rotating.
	 */
	const PUBLIC_KEYS = array(
		'live-2026a' => 'VRrVbuRgT1Rd0B+Dn7lISPMpkbzP8I8+/0krD42xQhM=',
		'live-2026b' => 'v+lfgwnZ27/WHu3UGsW0EPDhXIjAY59/AiBbk5DGX5M=',
	);

	/**
	 * Test emails may only be sent to addresses on these domains.
	 * This stops the plugin ever acting as an open mail relay.
	 */
	const ALLOWED_RECIPIENT_DOMAINS = array(
		'inbox.emailsendcheck.com',
		'inbox.emailsendcheck.co.uk',
	);

	/** Accepted clock difference between service and site, in seconds. */
	const TIMESTAMP_TOLERANCE = 300;

	/** How long a fresh install accepts its first connection request, in seconds (4 hours). */
	const PAIRING_WINDOW = 14400;

	/** Maximum test emails per hour. */
	const TESTS_PER_HOUR = 10;

	/** Maximum webhook body size in bytes. */
	const MAX_BODY_BYTES = 16384;

	/**
	 * Service public keys that decode to 32 bytes.
	 *
	 * @return array<string,string> Key id => base64 public key.
	 */
	public static function public_keys() {
		$valid = array();
		foreach ( self::PUBLIC_KEYS as $id => $b64 ) {
			$raw = base64_decode( (string) $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes a public key, not code.
			if ( false !== $raw && 32 === strlen( $raw ) ) {
				$valid[ (string) $id ] = (string) $b64;
			}
		}
		return $valid;
	}

	/**
	 * Allowed recipient domains, lowercased.
	 *
	 * @return string[]
	 */
	public static function recipient_domains() {
		return array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'trim', self::ALLOWED_RECIPIENT_DOMAINS ) ) ) ) );
	}

	/**
	 * Whether test emails may be sent to this address.
	 *
	 * @param string $email Recipient address.
	 * @return bool
	 */
	public static function recipient_allowed( $email ) {
		if ( ! is_email( $email ) ) {
			return false;
		}
		$domain = strtolower( substr( strrchr( $email, '@' ), 1 ) );
		return in_array( $domain, self::recipient_domains(), true );
	}

	/**
	 * Maximum test emails per hour.
	 *
	 * @return int
	 */
	public static function tests_per_hour() {
		return self::TESTS_PER_HOUR;
	}

	/**
	 * Whether Ed25519 signature verification is available.
	 *
	 * @return bool
	 */
	public static function crypto_available() {
		// WordPress 5.2+ bundles sodium_compat, so this is normally true.
		return function_exists( 'sodium_crypto_sign_verify_detached' );
	}

	/**
	 * Whether the plugin can receive webhooks.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return self::crypto_available() && ! empty( self::public_keys() ) && ! empty( self::recipient_domains() );
	}
}
