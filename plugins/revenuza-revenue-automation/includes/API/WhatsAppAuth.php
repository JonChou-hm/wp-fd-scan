<?php
/**
 * Secure WhatsApp credential and connection metadata storage.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\API;

use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class WhatsAppAuth
 */
final class WhatsAppAuth {

	/**
	 * API mode option name.
	 */
	public const OPTION_API_MODE = 'revenuza_whatsapp_api_mode';

	/**
	 * Live API mode identifier.
	 */
	public const MODE_LIVE = 'live';

	/**
	 * Developer/Test API mode identifier.
	 */
	public const MODE_TEST = 'test';

	/**
	 * Encrypted access token option name.
	 */
	public const OPTION_ACCESS_TOKEN = 'revenuza_whatsapp_access_token_enc';

	/**
	 * WhatsApp Business Account ID option name.
	 */
	public const OPTION_WABA_ID = 'revenuza_whatsapp_waba_id';

	/**
	 * Phone number ID option name.
	 */
	public const OPTION_PHONE_NUMBER_ID = 'revenuza_whatsapp_phone_number_id';

	/**
	 * Connection status option name.
	 */
	public const OPTION_CONNECTION_STATUS = 'revenuza_whatsapp_connection_status';

	/**
	 * Cached WABA name.
	 */
	public const OPTION_WABA_NAME = 'revenuza_whatsapp_waba_name';

	/**
	 * Cached phone display number.
	 */
	public const OPTION_PHONE_DISPLAY = 'revenuza_whatsapp_phone_display';

	/**
	 * Cached verified business name.
	 */
	public const OPTION_PHONE_VERIFIED_NAME = 'revenuza_whatsapp_phone_verified_name';

	/**
	 * Last successful verification timestamp.
	 */
	public const OPTION_LAST_VERIFIED_AT = 'revenuza_whatsapp_last_verified_at';

	/**
	 * Last error message.
	 */
	public const OPTION_LAST_ERROR = 'revenuza_whatsapp_last_error';

	/**
	 * Last error code.
	 */
	public const OPTION_LAST_ERROR_CODE = 'revenuza_whatsapp_last_error_code';

	/**
	 * Get all plugin WhatsApp option names.
	 *
	 * @return array<int, string>
	 */
	public static function get_option_names(): array {
		return array(
			self::OPTION_API_MODE,
			self::OPTION_ACCESS_TOKEN,
			self::OPTION_WABA_ID,
			self::OPTION_PHONE_NUMBER_ID,
			self::OPTION_CONNECTION_STATUS,
			self::OPTION_WABA_NAME,
			self::OPTION_PHONE_DISPLAY,
			self::OPTION_PHONE_VERIFIED_NAME,
			self::OPTION_LAST_VERIFIED_AT,
			self::OPTION_LAST_ERROR,
			self::OPTION_LAST_ERROR_CODE,
		);
	}

	/**
	 * Get stored configuration required for API client creation.
	 *
	 * @return array<string, string>|null
	 */
	public static function get_configuration(): ?array {
		$waba_id         = self::get_waba_id();
		$phone_number_id = self::get_phone_number_id();

		if ( '' === $waba_id || '' === $phone_number_id ) {
			return null;
		}

		if ( self::is_test_mode() ) {
			return array(
				'waba_id'         => $waba_id,
				'phone_number_id' => $phone_number_id,
			);
		}

		$access_token = self::get_access_token();

		if ( '' === $access_token ) {
			return null;
		}

		return array(
			'access_token'    => $access_token,
			'waba_id'         => $waba_id,
			'phone_number_id' => $phone_number_id,
		);
	}

	/**
	 * Get stored credentials required for API calls.
	 *
	 * @return array<string, string>|null
	 */
	public static function get_credentials(): ?array {
		return self::get_configuration();
	}

	/**
	 * Whether Developer/Test Mode is enabled.
	 *
	 * @return bool
	 */
	public static function is_test_mode(): bool {
		return self::MODE_TEST === self::get_api_mode();
	}

	/**
	 * Get the configured API mode.
	 *
	 * @return string
	 */
	public static function get_api_mode(): string {
		$mode = sanitize_key( (string) get_option( self::OPTION_API_MODE, self::MODE_LIVE ) );

		return in_array( $mode, array( self::MODE_LIVE, self::MODE_TEST ), true ) ? $mode : self::MODE_LIVE;
	}

	/**
	 * Persist the API mode.
	 *
	 * @param string $mode API mode.
	 * @return void
	 */
	public static function set_api_mode( string $mode ): void {
		$mode = sanitize_key( $mode );
		$mode = in_array( $mode, array( self::MODE_LIVE, self::MODE_TEST ), true ) ? $mode : self::MODE_LIVE;

		update_option( self::OPTION_API_MODE, $mode, false );
	}

	/**
	 * Save non-secret configuration and optionally update the access token.
	 *
	 * @param string      $waba_id        WhatsApp Business Account ID.
	 * @param string      $phone_number_id Phone number ID.
	 * @param string|null $access_token   New access token or null to keep existing.
	 * @return void
	 */
	public static function save_configuration( string $waba_id, string $phone_number_id, ?string $access_token = null ): void {
		update_option( self::OPTION_WABA_ID, $waba_id, false );
		update_option( self::OPTION_PHONE_NUMBER_ID, $phone_number_id, false );

		if ( null !== $access_token && '' !== $access_token ) {
			update_option( self::OPTION_ACCESS_TOKEN, self::encrypt( $access_token ), false );
		}
	}

	/**
	 * Get decrypted access token.
	 *
	 * @return string
	 */
	public static function get_access_token(): string {
		$encrypted = (string) get_option( self::OPTION_ACCESS_TOKEN, '' );

		if ( '' === $encrypted ) {
			return '';
		}

		return self::decrypt( $encrypted );
	}

	/**
	 * Get configured WABA ID.
	 *
	 * @return string
	 */
	public static function get_waba_id(): string {
		return sanitize_text_field( (string) get_option( self::OPTION_WABA_ID, '' ) );
	}

	/**
	 * Get configured phone number ID.
	 *
	 * @return string
	 */
	public static function get_phone_number_id(): string {
		return sanitize_text_field( (string) get_option( self::OPTION_PHONE_NUMBER_ID, '' ) );
	}

	/**
	 * Whether an access token is stored.
	 *
	 * @return bool
	 */
	public static function has_access_token(): bool {
		return '' !== (string) get_option( self::OPTION_ACCESS_TOKEN, '' );
	}

	/**
	 * Mask a token for safe display.
	 *
	 * @param string $token Access token.
	 * @return string
	 */
	public static function mask_token( string $token ): string {
		$length = strlen( $token );

		if ( 0 === $length ) {
			return '';
		}

		if ( $length <= 8 ) {
			return str_repeat( '•', $length );
		}

		return str_repeat( '•', max( 8, $length - 4 ) ) . substr( $token, -4 );
	}

	/**
	 * Update connection metadata after a successful API operation.
	 *
	 * @param array<string, mixed> $metadata Connection metadata.
	 * @return void
	 */
	public static function update_connection_metadata( array $metadata ): void {
		if ( isset( $metadata['status'] ) ) {
			update_option( self::OPTION_CONNECTION_STATUS, sanitize_key( (string) $metadata['status'] ), false );
		}

		if ( array_key_exists( 'waba_name', $metadata ) ) {
			update_option( self::OPTION_WABA_NAME, sanitize_text_field( (string) $metadata['waba_name'] ), false );
		}

		if ( array_key_exists( 'phone_display', $metadata ) ) {
			update_option( self::OPTION_PHONE_DISPLAY, sanitize_text_field( (string) $metadata['phone_display'] ), false );
		}

		if ( array_key_exists( 'phone_verified_name', $metadata ) ) {
			update_option( self::OPTION_PHONE_VERIFIED_NAME, sanitize_text_field( (string) $metadata['phone_verified_name'] ), false );
		}

		if ( ! empty( $metadata['verified_at'] ) ) {
			update_option( self::OPTION_LAST_VERIFIED_AT, sanitize_text_field( (string) $metadata['verified_at'] ), false );
		}

		if ( array_key_exists( 'last_error', $metadata ) ) {
			update_option( self::OPTION_LAST_ERROR, sanitize_text_field( (string) $metadata['last_error'] ), false );
		}

		if ( array_key_exists( 'last_error_code', $metadata ) ) {
			update_option( self::OPTION_LAST_ERROR_CODE, sanitize_text_field( (string) $metadata['last_error_code'] ), false );
		}
	}

	/**
	 * Get connection status data for admin display.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_connection_status(): array {
		return array(
			'api_mode'            => self::get_api_mode(),
			'is_test_mode'        => self::is_test_mode(),
			'status'              => sanitize_key( (string) get_option( self::OPTION_CONNECTION_STATUS, 'disconnected' ) ),
			'waba_id'             => self::get_waba_id(),
			'phone_number_id'     => self::get_phone_number_id(),
			'waba_name'           => sanitize_text_field( (string) get_option( self::OPTION_WABA_NAME, '' ) ),
			'phone_display'       => sanitize_text_field( (string) get_option( self::OPTION_PHONE_DISPLAY, '' ) ),
			'phone_verified_name' => sanitize_text_field( (string) get_option( self::OPTION_PHONE_VERIFIED_NAME, '' ) ),
			'last_verified_at'    => sanitize_text_field( (string) get_option( self::OPTION_LAST_VERIFIED_AT, '' ) ),
			'last_error'          => sanitize_text_field( (string) get_option( self::OPTION_LAST_ERROR, '' ) ),
			'last_error_code'     => sanitize_text_field( (string) get_option( self::OPTION_LAST_ERROR_CODE, '' ) ),
			'has_access_token'    => self::has_access_token(),
			'access_token_mask'   => self::mask_token( self::get_access_token() ),
		);
	}

	/**
	 * Delete stored credentials and cached connection metadata.
	 *
	 * Preserves the configured API mode so Developer/Test Mode remains selected.
	 *
	 * @return void
	 */
	public static function delete_credentials(): void {
		foreach ( self::get_option_names() as $option_name ) {
			if ( self::OPTION_API_MODE === $option_name ) {
				continue;
			}

			delete_option( $option_name );
		}
	}

	/**
	 * Delete all WhatsApp credentials, metadata, and mode settings.
	 *
	 * @return void
	 */
	public static function delete_all(): void {
		foreach ( self::get_option_names() as $option_name ) {
			delete_option( $option_name );
		}
	}

	/**
	 * Encrypt a secret value using site-specific keys.
	 *
	 * Security trade-off: WordPress has no native secrets vault. We encrypt with
	 * AES-256-CBC using keys derived from wp-config.php salts so tokens are not
	 * stored in plaintext in the database. This protects against casual DB exposure
	 * but is not as strong as an external secrets manager.
	 *
	 * @param string $value Plaintext secret.
	 * @return string
	 */
	public static function encrypt( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			Logger::log(
				'warning',
				'OpenSSL unavailable; WhatsApp access token stored with weak encoding only.',
				array( 'context' => 'whatsapp_auth' )
			);

			return base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- credential encoding fallback.
		}

		$key       = self::get_encryption_key();
		$iv        = random_bytes( 16 );
		$encrypted = openssl_encrypt( $value, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $encrypted ) {
			return '';
		}

		return base64_encode( $iv . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encrypted credential storage.
	}

	/**
	 * Decrypt a stored secret value.
	 *
	 * @param string $value Encrypted secret.
	 * @return string
	 */
	public static function decrypt( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		$decoded = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- encrypted credential storage.

		if ( false === $decoded ) {
			return '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return $decoded;
		}

		if ( strlen( $decoded ) < 17 ) {
			return $decoded;
		}

		$iv        = substr( $decoded, 0, 16 );
		$encrypted = substr( $decoded, 16 );
		$key       = self::get_encryption_key();
		$plain     = openssl_decrypt( $encrypted, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $plain || '' === $plain ) {
			return $decoded;
		}

		return $plain;
	}

	/**
	 * Build the encryption key from WordPress salts.
	 *
	 * @return string
	 */
	private static function get_encryption_key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
	}
}
