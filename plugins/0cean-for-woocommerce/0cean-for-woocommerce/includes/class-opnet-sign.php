<?php
/**
 * Signatures, exactly as the network makes and checks them (src/sign.ts, docs/DEALS.md of the network).
 *
 * One kind of key: Ed25519. A public key is its 32 raw bytes in base64url, a signature its 64 bytes in base64url.
 * What is signed is a JSON document in one fixed spelling: object keys in order, no spaces, strings and numbers as
 * JSON writes them. A store and the network that hold the same document then sign and check the same bytes.
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Opnet_Sign {

	const KEYS = 'opnet_keys';

	/** True when this server can sign. PHP's own sodium, or the copy WordPress ships. */
	public static function ready() {
		if ( ! function_exists( 'sodium_crypto_sign_detached' ) && file_exists( ABSPATH . WPINC . '/sodium_compat/autoload.php' ) ) {
			require_once ABSPATH . WPINC . '/sodium_compat/autoload.php';
		}
		return function_exists( 'sodium_crypto_sign_detached' ) && function_exists( 'sodium_crypto_sign_keypair' );
	}

	/**
	 * @param string $bytes Raw bytes.
	 */
	public static function b64u( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * @param mixed $text base64url text.
	 * @return string Raw bytes, or '' when it is not base64url.
	 */
	public static function bytes( $text ) {
		if ( ! is_string( $text ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $text ) ) {
			return '';
		}
		$padded = strtr( $text, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $text ) % 4 ) % 4 );
		$bytes  = base64_decode( $padded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return false === $bytes ? '' : $bytes;
	}

	/**
	 * The store's key pair. Made once; the private half never leaves the site.
	 *
	 * @param bool $make Make a pair when there is none.
	 * @return array{public:string,secret:string}|null
	 */
	public static function keys( $make = false ) {
		$keys = get_option( self::KEYS );
		if ( is_array( $keys ) && ! empty( $keys['public'] ) && ! empty( $keys['secret'] ) ) {
			return $keys;
		}
		if ( ! $make || ! self::ready() ) {
			return null;
		}
		$pair = sodium_crypto_sign_keypair();
		$keys = array(
			'public' => self::b64u( sodium_crypto_sign_publickey( $pair ) ),
			'secret' => self::b64u( sodium_crypto_sign_secretkey( $pair ) ),
		);
		update_option( self::KEYS, $keys, false );
		return $keys;
	}

	/** The store's public key, or '' when the store does not sign. */
	public static function public_key() {
		$keys = self::keys();
		return $keys ? $keys['public'] : '';
	}

	/**
	 * The one spelling of a JSON value that is signed. The same text JavaScript's JSON.stringify gives for the same
	 * value with its object keys in order.
	 *
	 * @param mixed $value A string, a number, true or false, null, a list or a map of these.
	 */
	public static function canonical( $value ) {
		if ( null === $value ) {
			return 'null';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( is_float( $value ) ) {
			if ( ! is_finite( $value ) ) {
				return 'null';
			}
			// A price: at most six decimals, no trailing zeros, "15" and not "15.0".
			$text = rtrim( rtrim( number_format( $value, 6, '.', '' ), '0' ), '.' );
			return ( '' === $text || '-0' === $text ) ? '0' : $text;
		}
		if ( is_string( $value ) ) {
			$text = json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			return false === $text ? '""' : $text;
		}
		if ( is_array( $value ) ) {
			if ( array_values( $value ) === $value ) {
				return '[' . implode( ',', array_map( array( __CLASS__, 'canonical' ), $value ) ) . ']';
			}
			ksort( $value, SORT_STRING );
			$parts = array();
			foreach ( $value as $key => $item ) {
				$parts[] = self::canonical( (string) $key ) . ':' . self::canonical( $item );
			}
			return '{' . implode( ',', $parts ) . '}';
		}
		return 'null';
	}

	/**
	 * A document's name: the SHA-256 of its canonical spelling, in base64url.
	 *
	 * @param array $doc The document.
	 */
	public static function id( array $doc ) {
		return self::b64u( hash( 'sha256', self::canonical( $doc ), true ) );
	}

	/**
	 * The store's signature of a document, or '' when the store cannot sign.
	 *
	 * @param array $doc The document.
	 */
	public static function sign( array $doc ) {
		$keys = self::keys( true );
		if ( ! $keys ) {
			return '';
		}
		try {
			return self::b64u( sodium_crypto_sign_detached( self::canonical( $doc ), self::bytes( $keys['secret'] ) ) );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * True when the signature is this public key's signature of exactly this document. Never throws.
	 *
	 * @param array $doc        The document.
	 * @param mixed $signature  base64url, 64 bytes.
	 * @param mixed $public_key base64url, 32 bytes.
	 */
	public static function verify( array $doc, $signature, $public_key ) {
		if ( ! self::ready() ) {
			return false;
		}
		$sig = self::bytes( $signature );
		$key = self::bytes( $public_key );
		if ( 64 !== strlen( $sig ) || 32 !== strlen( $key ) ) {
			return false;
		}
		try {
			return (bool) sodium_crypto_sign_verify_detached( $sig, self::canonical( $doc ), $key );
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}
