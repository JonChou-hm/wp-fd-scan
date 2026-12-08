<?php
/**
 * The key pair: making it, sealing the private half, signing.
 *
 * Rules: the private key is never printed, logged, put in an exception text or
 * sent anywhere. Failures are values (empty string or false), not exceptions.
 * No filters or actions in this file.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Keys {

	const SEAL_PREFIX  = 's1.';
	const SELF_TEST_MS = 2000;

	/**
	 * Are the sodium functions we need there? (WordPress ships a polyfill.)
	 *
	 * @return bool
	 */
	public static function available() {
		$needed = array(
			'sodium_crypto_sign_keypair',
			'sodium_crypto_sign_secretkey',
			'sodium_crypto_sign_publickey',
			'sodium_crypto_sign_detached',
			'sodium_crypto_sign_verify_detached',
			'sodium_crypto_secretbox',
			'sodium_crypto_secretbox_open',
			'sodium_base642bin',
		);
		foreach ( $needed as $fn ) {
			if ( ! function_exists( $fn ) ) {
				return false;
			}
		}
		return defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_KEYBYTES' ) && defined( 'SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING' );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $raw Bytes.
	 * @return string
	 */
	public static function b64url_encode( $raw ) {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	/**
	 * Decode base64url. Returns false when the text is not base64url.
	 *
	 * @param string $text Base64url text.
	 * @return string|false
	 */
	public static function b64url_decode( $text ) {
		if ( ! is_string( $text ) || '' === $text || ! preg_match( '/^[A-Za-z0-9_-]+$/', $text ) ) {
			return false;
		}
		if ( 1 === strlen( $text ) % 4 || ! function_exists( 'sodium_base642bin' ) ) {
			return false;
		}
		// Sodium's decoder (also in WordPress's polyfill): no plain base64 decoder is used in this plugin.
		try {
			return sodium_base642bin( $text, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Make a key pair. Raw bytes: the secret is 64 bytes, the public 32.
	 *
	 * @return array{secret:string,public:string}|null
	 */
	public static function generate() {
		if ( ! self::available() ) {
			return null;
		}
		$pair = sodium_crypto_sign_keypair();
		return array(
			'secret' => sodium_crypto_sign_secretkey( $pair ),
			'public' => sodium_crypto_sign_publickey( $pair ),
		);
	}

	/**
	 * The key that seals the private key, from the wp-config salts.
	 *
	 * @return string 32 raw bytes.
	 */
	public static function seal_key() {
		return hash_hmac( 'sha256', 'alalvera-wc-seal-v1', wp_salt( 'auth' ), true );
	}

	/**
	 * Seal a raw private key for storage. Empty string on failure.
	 *
	 * @param string $secret Raw private key.
	 * @return string
	 */
	public static function seal( $secret ) {
		if ( ! self::available() || ! is_string( $secret ) || '' === $secret ) {
			return '';
		}
		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		} catch ( Exception $e ) {
			return '';
		}
		$box = sodium_crypto_secretbox( $secret, $nonce, self::seal_key() );
		return self::SEAL_PREFIX . self::b64url_encode( $nonce . $box );
	}

	/**
	 * Open a sealed key. Empty string when it cannot be opened (for example
	 * the salts changed): the plugin then asks the admin to connect again.
	 *
	 * @param string $sealed Value made by seal().
	 * @return string Raw private key or ''.
	 */
	public static function unseal( $sealed ) {
		if ( ! self::available() || ! is_string( $sealed ) || 0 !== strpos( $sealed, self::SEAL_PREFIX ) ) {
			return '';
		}
		$raw = self::b64url_decode( substr( $sealed, strlen( self::SEAL_PREFIX ) ) );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$open  = sodium_crypto_secretbox_open( $box, $nonce, self::seal_key() );
		return is_string( $open ) ? $open : '';
	}

	/**
	 * A short fingerprint of a public key for the settings page.
	 *
	 * @param string $public_b64 Public key, base64url.
	 * @return string
	 */
	public static function fingerprint( $public_b64 ) {
		$raw = self::b64url_decode( $public_b64 );
		if ( false === $raw ) {
			return '';
		}
		return strtoupper( implode( ' ', str_split( substr( hash( 'sha256', $raw ), 0, 16 ), 4 ) ) );
	}

	/**
	 * Is this text a base64url public key of exactly 32 bytes?
	 *
	 * @param string $public_b64 Text.
	 * @return bool
	 */
	public static function is_public_key( $public_b64 ) {
		$raw = self::b64url_decode( $public_b64 );
		return false !== $raw && 32 === strlen( $raw );
	}

	/**
	 * The signed string of a request (security contract 2.1).
	 *
	 * @param string $key_id    Key id, or 'new'.
	 * @param int    $timestamp Unix seconds.
	 * @param int    $counter   Counter.
	 * @param string $delivery  32 hex characters.
	 * @param string $method    HTTP method.
	 * @param string $path      Path and query exactly as sent.
	 * @param string $body      Raw body bytes ('' when none).
	 * @return string
	 */
	public static function request_string( $key_id, $timestamp, $counter, $delivery, $method, $path, $body ) {
		return implode(
			"\n",
			array(
				'alalvera-wc-v1',
				$key_id,
				(string) (int) $timestamp,
				(string) (int) $counter,
				$delivery,
				strtoupper( $method ),
				$path,
				hash( 'sha256', $body ),
			)
		);
	}

	/**
	 * The text our server asks the site to sign to prove the key lives there.
	 * Its first line differs from every request string, so one can never be
	 * mistaken for the other.
	 *
	 * @param string $integration_id Integration id.
	 * @param string $site_url       Site address as the link holds it.
	 * @param string $challenge      The server's challenge.
	 * @param string $run            Run id or '-'.
	 * @param string $known          'known', 'unknown' or '-'.
	 * @return string
	 */
	public static function proof_string( $integration_id, $site_url, $challenge, $run, $known ) {
		return implode( "\n", array( 'alalvera-wc-proof-v1', $integration_id, $site_url, $challenge, $run, $known ) );
	}

	/**
	 * The tag our server puts on an ask to the proof route (L11): an HMAC with
	 * the per-link proof key over a fixed prefix, the integration id, the
	 * challenge and the run id ('-' when none). It only says "this ask is from
	 * Alalvera"; it is not evidence of anything.
	 *
	 * @param string $proof_key      Raw proof key (32 bytes).
	 * @param string $integration_id Integration id.
	 * @param string $challenge      The challenge, exactly as sent.
	 * @param string $run            Run id or '-'.
	 * @return string base64url without padding.
	 */
	public static function ask_tag( $proof_key, $integration_id, $challenge, $run ) {
		$text = implode( "\n", array( 'alalvera-wc-ask-v1', $integration_id, $challenge, $run ) );
		return self::b64url_encode( hash_hmac( 'sha256', $text, $proof_key, true ) );
	}

	/**
	 * Read the proof key out of an exchange answer: 43 base64url characters
	 * that decode to 32 bytes. False when it is anything else.
	 *
	 * @param mixed $text The answer's proof_key.
	 * @return string|false Raw bytes.
	 */
	public static function read_proof_key( $text ) {
		if ( ! is_string( $text ) || 43 !== strlen( $text ) ) {
			return false;
		}
		$raw = self::b64url_decode( $text );
		return ( false !== $raw && 32 === strlen( $raw ) ) ? $raw : false;
	}

	/**
	 * The text the NEW key signs when a key is rotated.
	 *
	 * @param string $integration_id Integration id.
	 * @param string $old_key_id     Old key id.
	 * @param string $new_public     New public key, base64url.
	 * @return string
	 */
	public static function rotate_string( $integration_id, $old_key_id, $new_public ) {
		return implode( "\n", array( 'alalvera-wc-rotate-v1', $integration_id, $old_key_id, $new_public ) );
	}

	/**
	 * Sign a text. Returns base64url without padding, or '' on failure.
	 *
	 * @param string $text   Text.
	 * @param string $secret Raw private key.
	 * @return string
	 */
	public static function sign( $text, $secret ) {
		if ( ! self::available() || ! is_string( $secret ) || 64 !== strlen( $secret ) ) {
			return '';
		}
		return self::b64url_encode( sodium_crypto_sign_detached( $text, $secret ) );
	}

	/**
	 * A random delivery id: 32 hex characters.
	 *
	 * @return string
	 */
	public static function delivery_id() {
		try {
			return bin2hex( random_bytes( 16 ) );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * A random one-time value (32 random bytes, base64url). '' on failure.
	 *
	 * @return string
	 */
	public static function token() {
		try {
			return self::b64url_encode( random_bytes( 32 ) );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Make a key, sign, time it. The plugin refuses to connect if this fails.
	 *
	 * @return bool
	 */
	public static function self_test() {
		if ( ! self::available() ) {
			return false;
		}
		$start = microtime( true );
		$pair  = self::generate();
		if ( null === $pair ) {
			return false;
		}
		$sig = sodium_crypto_sign_detached( 'alalvera-self-test', $pair['secret'] );
		$ok  = sodium_crypto_sign_verify_detached( $sig, 'alalvera-self-test', $pair['public'] );
		if ( function_exists( 'sodium_memzero' ) ) {
			sodium_memzero( $pair['secret'] );
		}
		return $ok && ( ( microtime( true ) - $start ) * 1000 ) < self::SELF_TEST_MS;
	}
}
