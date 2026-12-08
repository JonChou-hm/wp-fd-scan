<?php
/**
 * Encrypts the connection secret before it is stored.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Secret box with a key derived from the salts in wp-config.php.
 *
 * A copy of the database alone is then not enough to change or end the
 * connection at the gateway. When the salts change, the secret can no longer
 * be read; the plugin still deletes the shop's key on Disconnect.
 */
final class Secret_Box {

	private const VERSION = 'v1:';

	private const CONTEXT = 'solution25-ai-connector/connection-secret';

	/**
	 * Encrypts a secret.
	 *
	 * @param string $secret Plain secret.
	 */
	public static function seal( string $secret ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return self::VERSION . sodium_bin2hex( $nonce . sodium_crypto_secretbox( $secret, $nonce, self::key() ) );
	}

	/**
	 * Decrypts a secret, or returns null when it cannot be read.
	 *
	 * @param string $sealed Encrypted secret.
	 */
	public static function open( string $sealed ): ?string {
		if ( ! str_starts_with( $sealed, self::VERSION ) ) {
			return null;
		}

		try {
			$raw = sodium_hex2bin( substr( $sealed, strlen( self::VERSION ) ) );
		} catch ( \SodiumException $error ) {
			return null;
		}

		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$secret = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key()
		);

		return false === $secret ? null : $secret;
	}

	/**
	 * The 32-byte key.
	 */
	private static function key(): string {
		return hash_hmac( 'sha256', self::CONTEXT, wp_salt( 'secure_auth' ), true );
	}
}
