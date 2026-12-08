<?php
/**
 * Receiver API key management.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the Receiver's API key.
 *
 * The key is one string, `<key_id>.<secret>`, entered once in the Publisher:
 *  - the key ID is not secret and travels in the X-WNS-Key-Id header;
 *  - the secret NEVER travels; it only signs requests (HMAC-SHA256, see Auth);
 *  - the secret is stored encrypted (Secrets) in its own option, never in Settings, logs or exports.
 */
final class Credentials {

	/**
	 * Option storing array{key_id: string, secret: string (encrypted), created_at: string}.
	 */
	public const OPTION = 'knsrcv_credentials';

	/**
	 * Generates a new key, replacing any previous one (the old key stops working immediately).
	 *
	 * @return string The full key. This is the only moment it is available in clear text: show it once.
	 */
	public static function regenerate(): string {
		$key_id = 'k' . strtolower( wp_generate_password( 11, false, false ) );
		$secret = wp_generate_password( 48, false, false );

		update_option(
			self::OPTION,
			array(
				'key_id'     => $key_id,
				'secret'     => Secrets::encrypt( $secret ),
				'created_at' => Utils::now_gmt(),
			),
			false
		);

		return $key_id . '.' . $secret;
	}

	/**
	 * Whether a usable key exists (present and decryptable).
	 *
	 * @return bool
	 */
	public static function is_configured(): bool {
		return '' !== self::key_id() && null !== self::secret();
	}

	/**
	 * Public key identifier.
	 *
	 * @return string Empty when no key exists.
	 */
	public static function key_id(): string {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) && isset( $stored['key_id'] ) && is_string( $stored['key_id'] ) ? $stored['key_id'] : '';
	}

	/**
	 * Decrypted signing secret. Only Auth should call this.
	 *
	 * @return string|null Null when missing or undecryptable (for example after the site's salts changed).
	 */
	public static function secret(): ?string {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) || empty( $stored['secret'] ) || ! is_string( $stored['secret'] ) ) {
			return null;
		}

		return Secrets::decrypt( $stored['secret'] );
	}

	/**
	 * Masked representation safe to display in admin, for example `k3f9a1b2c…••••`.
	 *
	 * @return string Empty when no key exists.
	 */
	public static function masked(): string {
		$key_id = self::key_id();

		return '' === $key_id ? '' : $key_id . '.' . str_repeat( '•', 12 );
	}
}
