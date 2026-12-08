<?php
/**
 * Ed25519 signature verification. The service signs the raw request body.
 *
 * @package EmailSendCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Verifies Ed25519 signatures from the service.
 */
final class EmailSendCheck_Crypto {

	/**
	 * @param string $message       Raw request body.
	 * @param string $signature_b64 Base64 signature from the X-EMSC-Signature header.
	 * @param string $key_id        Key id from the X-EMSC-Key-Id header (optional).
	 * @return bool Whether a configured service key signed the message.
	 */
	public static function verify( $message, $signature_b64, $key_id = '' ) {
		if ( '' === $signature_b64 || ! EmailSendCheck_Config::crypto_available() ) {
			return false;
		}

		$signature = base64_decode( $signature_b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes the request signature, not code.
		if ( false === $signature || 64 !== strlen( $signature ) ) {
			return false;
		}

		$keys = EmailSendCheck_Config::public_keys();
		if ( '' !== $key_id ) {
			if ( ! isset( $keys[ $key_id ] ) ) {
				return false;
			}
			$keys = array( $keys[ $key_id ] );
		}

		foreach ( $keys as $public_b64 ) {
			try {
				$public_key = base64_decode( $public_b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes a public key, not code.
				if ( sodium_crypto_sign_verify_detached( $signature, $message, $public_key ) ) {
					return true;
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return false;
	}
}
