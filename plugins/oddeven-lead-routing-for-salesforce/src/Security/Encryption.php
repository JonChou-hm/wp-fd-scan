<?php
/**
 * Secret encryption at rest.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

use OddevenLeadRouting\Contracts\EncryptionInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticated encryption of stored secrets using sodium_crypto_secretbox.
 *
 * Envelope format:
 *
 *     lbsf2:<fingerprint>:<base64( nonce[24] . secretbox_ciphertext )>
 *
 * The `lbsf2` prefix is a format version. The fingerprint is the first 8 bytes of a
 * BLAKE2b hash of the key, as 16 hex characters. It exists so a decrypt against the
 * wrong key fails with "this row was written with key a1b2..., the configured key is
 * c3d4..." rather than a generic authentication error. A truncated hash of a key is
 * not key material, so carrying it in the envelope costs nothing.
 *
 * ## Key material
 *
 * `LBSF_ENCRYPTION_KEY` must be a base64 encoded 32 byte key, which is exactly what
 * `wp oddeven-lead-routing key:generate` produces. It is **not** hashed to length: accepting an
 * arbitrary string and stretching it would silently accept "password123" as a key,
 * which is the opposite of what the constant is for.
 *
 * Two states, and there is deliberately no third:
 *
 * - **Defined and valid** — used, `key_source` is `constant`.
 * - **Anything else** — encryption is *unavailable*, and no secret is stored at all.
 *   Not defined, malformed and wrong length are reported separately, because "you have
 *   not set the key" and "your key is 31 bytes" need different instructions, but none
 *   of them causes a substitute key to be invented.
 *
 * **There is no fallback key, and WordPress's authentication salts are never read.**
 * An earlier design derived one from them so that a site could work with no
 * configuration at all. That was wrong twice over: those salts belong to WordPress,
 * and several security plugins rotate them on a schedule -- which would have silently
 * made every stored Salesforce credential permanently unreadable, with no way to get
 * any of them back. Refusing to store a secret is recoverable in a minute. Stranding
 * one is not recoverable at all.
 */
final class Encryption implements EncryptionInterface {

	/**
	 * Envelope format marker.
	 */
	public const ENVELOPE_PREFIX = 'lbsf2:';

	/**
	 * Name of the wp-config constant holding the key material.
	 */
	public const KEY_CONSTANT = 'LBSF_ENCRYPTION_KEY';

	/**
	 * Key came from LBSF_ENCRYPTION_KEY.
	 */
	public const SOURCE_CONSTANT = 'constant';

	/**
	 * Key was supplied directly, which only key rotation does.
	 */
	public const SOURCE_EXPLICIT = 'explicit';

	/**
	 * Length of the hex key fingerprint carried in the envelope.
	 */
	public const FINGERPRINT_LENGTH = 16;

	/**
	 * Raw 32 byte key, or null when none could be resolved.
	 *
	 * @var string|null
	 */
	private $key = null;

	/**
	 * Where the key came from, one of the SOURCE_* constants.
	 *
	 * @var string
	 */
	private $source = '';

	/**
	 * Why no key is available, empty when one is.
	 *
	 * @var string
	 */
	private $error = '';

	/**
	 * Whether the key has been resolved yet.
	 *
	 * @var bool
	 */
	private $resolved = false;

	/**
	 * Constructor.
	 *
	 * @param string|null $raw_key Raw 32 byte key. Only key rotation supplies one, so
	 *                             that secrets can be read with the previous key while
	 *                             being written with the current one.
	 */
	public function __construct( ?string $raw_key = null ) {
		if ( null !== $raw_key ) {
			$this->key      = $raw_key;
			$this->source   = self::SOURCE_EXPLICIT;
			$this->resolved = true;

			if ( SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== strlen( $raw_key ) ) {
				$this->key   = null;
				$this->error = 'wrong_length';
			}
		}
	}

	/**
	 * Build an instance from a base64 encoded key.
	 *
	 * @param string $base64_key Base64 encoded 32 byte key.
	 * @return self
	 *
	 * @throws EncryptionException If the value is not a valid key.
	 */
	public static function from_base64( string $base64_key ): self {
		$raw = self::decode_key( trim( $base64_key ) );

		if ( null === $raw ) {
			throw EncryptionException::malformed_key( 'expected base64 encoded 32 bytes' );
		}

		return new self( $raw );
	}

	/**
	 * Generate a new key, base64 encoded and ready to paste into wp-config.php.
	 *
	 * @return string
	 */
	public static function generate_key(): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A binary key has to be text to live in a PHP constant.
		return base64_encode( random_bytes( SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) );
	}

	/**
	 * Fingerprint of a raw key: the first 8 bytes of a BLAKE2b hash, as hex.
	 *
	 * @param string $raw_key Raw key bytes.
	 * @return string 16 hex characters.
	 */
	public static function fingerprint_of( string $raw_key ): string {
		// BLAKE2b will not produce fewer than 16 bytes, so hash to that minimum and
		// keep the first 8, which is what FINGERPRINT_LENGTH hex characters encode.
		$digest = sodium_crypto_generichash( $raw_key, '', SODIUM_CRYPTO_GENERICHASH_BYTES_MIN );

		return substr( sodium_bin2hex( $digest ), 0, self::FINGERPRINT_LENGTH );
	}

	/**
	 * Encrypt a plaintext secret for storage.
	 *
	 * @param string $plaintext Value to protect.
	 * @return string Versioned ciphertext envelope.
	 *
	 * @throws EncryptionException If no usable key is available.
	 */
	public function encrypt( string $plaintext ): string {
		$key   = $this->require_key();
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext needs a text safe encoding for a TEXT column.
		$payload = base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $key ) );

		return self::ENVELOPE_PREFIX . self::fingerprint_of( $key ) . ':' . $payload;
	}

	/**
	 * Decrypt a stored ciphertext envelope.
	 *
	 * @param string $ciphertext Envelope previously produced by encrypt().
	 * @return string The original plaintext.
	 *
	 * @throws EncryptionException If the envelope is malformed, was written with a
	 *                             different key, or fails authentication.
	 */
	public function decrypt( string $ciphertext ): string {
		$key = $this->require_key();

		if ( 0 !== strpos( $ciphertext, self::ENVELOPE_PREFIX ) ) {
			throw EncryptionException::malformed_envelope();
		}

		$parts = explode( ':', substr( $ciphertext, strlen( self::ENVELOPE_PREFIX ) ), 2 );

		if ( 2 !== count( $parts ) || self::FINGERPRINT_LENGTH !== strlen( $parts[0] ) ) {
			throw EncryptionException::malformed_envelope();
		}

		$fingerprint = self::fingerprint_of( $key );

		// Checked before the MAC so the failure names the cause. hash_equals because
		// this is still a comparison of key-derived material.
		if ( ! hash_equals( $parts[0], $fingerprint ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This exception is always caught at the repository boundary and converted to a Result; the factory also constrains both values to hex.
			throw EncryptionException::key_mismatch( $parts[0], $fingerprint );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reversing the encoding applied by encrypt().
		$binary = base64_decode( $parts[1], true );

		if ( false === $binary || strlen( $binary ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			throw EncryptionException::malformed_envelope();
		}

		$plaintext = sodium_crypto_secretbox_open(
			substr( $binary, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $binary, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$key
		);

		if ( false === $plaintext ) {
			throw EncryptionException::authentication_failed();
		}

		return $plaintext;
	}

	/**
	 * Whether encryption can currently be performed.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		$this->resolve();

		return null !== $this->key;
	}

	/**
	 * Where the current key came from, one of the SOURCE_* constants.
	 *
	 * Persisted on each connection row, so that defining the constant later does not
	 * disguise which rows were written under the fallback.
	 *
	 * @return string Empty when no key is available.
	 */
	public function get_key_source(): string {
		$this->resolve();

		return $this->source;
	}

	/**
	 * Why no key is available.
	 *
	 * One of `sodium_unavailable`, `missing`, `malformed`, `wrong_length`, or an
	 * empty string when a key is available. The distinction matters: "you have not
	 * set the key" and "your key is 31 bytes" need different instructions.
	 *
	 * @return string
	 */
	public function get_key_error(): string {
		$this->resolve();

		return $this->error;
	}

	/**
	 * Fingerprint of the key currently in use.
	 *
	 * @return string 16 hex characters, or an empty string when no key is available.
	 */
	public function get_key_fingerprint(): string {
		$this->resolve();

		return null === $this->key ? '' : self::fingerprint_of( $this->key );
	}

	/**
	 * Fingerprint an envelope declares it was written with.
	 *
	 * @param string $ciphertext Stored envelope.
	 * @return string 16 hex characters, or an empty string when unreadable.
	 */
	public static function fingerprint_in_envelope( string $ciphertext ): string {
		if ( 0 !== strpos( $ciphertext, self::ENVELOPE_PREFIX ) ) {
			return '';
		}

		$parts = explode( ':', substr( $ciphertext, strlen( self::ENVELOPE_PREFIX ) ), 2 );

		if ( 2 !== count( $parts ) || self::FINGERPRINT_LENGTH !== strlen( $parts[0] ) ) {
			return '';
		}

		return $parts[0];
	}

	/**
	 * Return the key, or fail loudly.
	 *
	 * @return string
	 *
	 * @throws EncryptionException If no usable key is available.
	 */
	private function require_key(): string {
		$this->resolve();

		if ( null !== $this->key ) {
			return $this->key;
		}

		if ( 'sodium_unavailable' === $this->error ) {
			throw EncryptionException::sodium_unavailable();
		}

		if ( 'malformed' === $this->error ) {
			throw EncryptionException::malformed_key( 'it is not valid base64' );
		}

		if ( 'wrong_length' === $this->error ) {
			throw EncryptionException::malformed_key( 'it does not decode to exactly 32 bytes' );
		}

		throw EncryptionException::no_key_material();
	}

	/**
	 * Resolve the key once per instance.
	 *
	 * @return void
	 */
	private function resolve(): void {
		if ( $this->resolved ) {
			return;
		}

		$this->resolved = true;

		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			$this->error = 'sodium_unavailable';

			return;
		}

		if ( defined( self::KEY_CONSTANT ) ) {
			$configured = constant( self::KEY_CONSTANT );

			if ( ! is_string( $configured ) || '' === trim( $configured ) ) {
				$this->error = 'malformed';

				return;
			}

			$raw = self::decode_key( trim( $configured ) );

			if ( null === $raw ) {
				// A bad key is reported, never worked around. Writing rows under some
				// substitute while the administrator believes their constant is in use
				// would strand exactly those rows the moment they fix the typo.
				$this->error = self::is_base64( trim( $configured ) ) ? 'wrong_length' : 'malformed';

				return;
			}

			$this->key    = $raw;
			$this->source = self::SOURCE_CONSTANT;

			return;
		}

		// No constant, no key. WordPress's own authentication salts are deliberately
		// not borrowed here: they belong to WordPress, and rotating one -- which
		// several security plugins do on a schedule -- would strand every secret
		// written under it, permanently and with no warning.
		$this->error = 'missing';
	}

	/**
	 * Decode a base64 key and verify its length.
	 *
	 * @param string $base64_key Candidate key.
	 * @return string|null Raw bytes, or null when invalid.
	 */
	private static function decode_key( string $base64_key ): ?string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the configured key, which is stored base64 encoded.
		$raw = base64_decode( $base64_key, true );

		if ( false === $raw || SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== strlen( $raw ) ) {
			return null;
		}

		return $raw;
	}

	/**
	 * Whether a string is syntactically valid base64, regardless of length.
	 *
	 * Used only to tell "not base64 at all" from "base64 of the wrong length", so the
	 * administrator gets the right instruction.
	 *
	 * @param string $value Candidate.
	 * @return bool
	 */
	private static function is_base64( string $value ): bool {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Validating the shape of a configured key.
		return false !== base64_decode( $value, true );
	}
}
