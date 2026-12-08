<?php
/**
 * Cloudflare Turnstile — settings, secret storage, and siteverify.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Optional invisible Turnstile verification for form submissions.
 */
class Sobiforms_Turnstile {

	const OPTION_ENABLED    = 'sobiforms_turnstile_enabled';
	const OPTION_SITE_KEY   = 'sobiforms_turnstile_site_key';
	const OPTION_SECRET_KEY = 'sobiforms_turnstile_secret_key';

	const RESULT_VALID            = 'valid';
	const RESULT_INVALID          = 'invalid';
	const RESULT_TRANSPORT_ERROR  = 'transport_error';

	// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Optional Turnstile; Cloudflare-hosted script and siteverify (documented in readme.txt).
	const SITEVERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

	const API_SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=sobiformsTurnstileOnLoad';
	// phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent

	/**
	 * Turnstile api.js URL (explicit render + onload callback).
	 *
	 * @return string
	 */
	public static function get_api_script_url() {
		return self::API_SCRIPT_URL;
	}

	/**
	 * Whether Turnstile is enabled with a site key and resolvable secret.
	 *
	 * @return bool
	 */
	public static function is_active() {
		if ( ! (bool) get_option( self::OPTION_ENABLED, 0 ) ) {
			return false;
		}

		return '' !== self::get_site_key() && '' !== self::get_secret();
	}

	/**
	 * @return string
	 */
	public static function get_site_key() {
		$key = get_option( self::OPTION_SITE_KEY, '' );
		return is_string( $key ) ? sanitize_text_field( $key ) : '';
	}

	/**
	 * Plain secret for siteverify (constant override supported).
	 *
	 * @return string
	 */
	public static function get_secret() {
		if ( defined( 'SOBIFORMS_TURNSTILE_SECRET' ) && is_string( SOBIFORMS_TURNSTILE_SECRET ) && '' !== SOBIFORMS_TURNSTILE_SECRET ) {
			return SOBIFORMS_TURNSTILE_SECRET;
		}

		$encrypted = get_option( self::OPTION_SECRET_KEY, '' );
		if ( ! is_string( $encrypted ) || '' === $encrypted ) {
			return '';
		}

		return self::decrypt_secret( $encrypted );
	}

	/**
	 * Whether a secret is stored (encrypted option or wp-config constant).
	 *
	 * @return bool
	 */
	public static function has_stored_secret() {
		if ( defined( 'SOBIFORMS_TURNSTILE_SECRET' ) && is_string( SOBIFORMS_TURNSTILE_SECRET ) && '' !== SOBIFORMS_TURNSTILE_SECRET ) {
			return true;
		}

		$encrypted = get_option( self::OPTION_SECRET_KEY, '' );

		return is_string( $encrypted ) && '' !== $encrypted && '' !== self::decrypt_secret( $encrypted );
	}

	/**
	 * Verify a Turnstile token from the front-end submit payload.
	 *
	 * @param string $token Value of cf-turnstile-response.
	 * @return string One of RESULT_* constants.
	 */
	public static function verify_token( $token ) {
		if ( ! self::is_active() ) {
			return self::RESULT_VALID;
		}

		$secret = self::get_secret();
		if ( '' === $secret ) {
			// Misconfiguration — treat like transport failure so legitimate users are not silently dropped.
			error_log( '[Sobi Forms Turnstile] Turnstile is enabled but no secret key is configured.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return self::RESULT_TRANSPORT_ERROR;
		}

		$token = is_string( $token ) ? trim( $token ) : '';
		if ( '' === $token ) {
			return self::RESULT_INVALID;
		}

		$result = self::siteverify( $secret, $token );
		if ( $result['transport_error'] ) {
			return self::RESULT_TRANSPORT_ERROR;
		}

		return ! empty( $result['success'] ) ? self::RESULT_VALID : self::RESULT_INVALID;
	}

	/**
	 * Resolve secret from an admin test/save request (POST value or stored secret).
	 *
	 * @param array<string, mixed> $source Typically $_POST.
	 * @return string
	 */
	public static function resolve_secret_for_request( $source ) {
		$plain = self::plain_secret_from_post( $source );
		if ( '' !== $plain ) {
			return $plain;
		}

		return self::get_secret();
	}

	/**
	 * Verify a client-generated token against site key + secret (admin key test).
	 *
	 * @param array<string, mixed> $source Request fields (typically $_POST).
	 * @return array{ok:bool,message:string}
	 */
	public static function run_keys_test( $source ) {
		$site_key = isset( $source['sobiforms_turnstile_site_key'] )
			? sanitize_text_field( wp_unslash( $source['sobiforms_turnstile_site_key'] ) )
			: '';
		$secret   = self::resolve_secret_for_request( $source );
		$token    = isset( $source['sobiforms_turnstile_token'] )
			? sanitize_text_field( wp_unslash( $source['sobiforms_turnstile_token'] ) )
			: '';

		if ( '' === $site_key ) {
			return array(
				'ok'      => false,
				'message' => __( 'Site key is required to test Turnstile.', 'sobi-forms' ),
			);
		}

		if ( '' === $secret ) {
			return array(
				'ok'      => false,
				'message' => __( 'Secret key is required to test Turnstile.', 'sobi-forms' ),
			);
		}

		if ( '' === $token ) {
			return array(
				'ok'      => false,
				'message' => __( 'Could not obtain a Turnstile token. Check that the site key is valid and the widget mode is Invisible.', 'sobi-forms' ),
			);
		}

		$result = self::siteverify( $secret, $token );
		if ( $result['transport_error'] ) {
			return array(
				'ok'      => false,
				'message' => __( 'Could not reach Cloudflare to verify the keys. Try again.', 'sobi-forms' ),
			);
		}

		if ( ! empty( $result['success'] ) ) {
			return array(
				'ok'      => true,
				'message' => __( 'Turnstile site key and secret are valid.', 'sobi-forms' ),
			);
		}

		return array(
			'ok'      => false,
			'message' => self::keys_test_failure_message( $result['error_codes'] ?? array() ),
		);
	}

	/**
	 * @param string               $secret Plain secret.
	 * @param string               $token  Client token.
	 * @return array{success:bool,transport_error:bool,error_codes:array<int,string>}
	 */
	private static function siteverify( $secret, $token ) {
		$body = array(
			'secret'   => $secret,
			'response' => $token,
		);

		$remote_ip = self::get_remote_ip();
		if ( '' !== $remote_ip ) {
			$body['remoteip'] = $remote_ip;
		}

		$response = wp_remote_post(
			self::SITEVERIFY_URL,
			array(
				'timeout' => 15,
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[Sobi Forms Turnstile] siteverify request failed: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return array(
				'success'         => false,
				'transport_error' => true,
				'error_codes'     => array(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			error_log( '[Sobi Forms Turnstile] siteverify HTTP ' . $code ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return array(
				'success'         => false,
				'transport_error' => true,
				'error_codes'     => array(),
			);
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			error_log( '[Sobi Forms Turnstile] siteverify returned invalid JSON.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return array(
				'success'         => false,
				'transport_error' => true,
				'error_codes'     => array(),
			);
		}

		$error_codes = array();
		if ( ! empty( $decoded['error-codes'] ) && is_array( $decoded['error-codes'] ) ) {
			foreach ( $decoded['error-codes'] as $code_item ) {
				if ( is_string( $code_item ) && '' !== $code_item ) {
					$error_codes[] = $code_item;
				}
			}
		}

		return array(
			'success'         => ! empty( $decoded['success'] ),
			'transport_error' => false,
			'error_codes'     => $error_codes,
		);
	}

	/**
	 * @param array<int, string> $error_codes Cloudflare siteverify error codes.
	 * @return string
	 */
	private static function keys_test_failure_message( $error_codes ) {
		if ( in_array( 'invalid-input-secret', $error_codes, true ) ) {
			return __( 'Secret key is invalid.', 'sobi-forms' );
		}

		if ( in_array( 'invalid-input-response', $error_codes, true ) || in_array( 'timeout-or-duplicate', $error_codes, true ) ) {
			return __( 'Site key and secret do not match, or the Cloudflare widget is not set to Invisible mode.', 'sobi-forms' );
		}

		return __( 'Turnstile verification failed. Check your site key, secret, and widget mode (Invisible).', 'sobi-forms' );
	}

	/**
	 * Whether site key and secret are stored (independent of enabled toggle).
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::get_site_key() && self::has_stored_secret();
	}

	/**
	 * Mask a site key for read-only admin display.
	 *
	 * @param string $key Site key.
	 * @return string
	 */
	public static function mask_site_key( $key = '' ) {
		$key = is_string( $key ) ? $key : '';
		if ( '' === $key ) {
			return '';
		}

		$length = strlen( $key );
		if ( $length <= 8 ) {
			return str_repeat( '•', $length );
		}

		return substr( $key, 0, 8 ) . str_repeat( '•', min( 12, $length - 8 ) );
	}

	/**
	 * Placeholder for a stored secret in read-only admin UI.
	 *
	 * @return string
	 */
	public static function mask_stored_secret() {
		return str_repeat( '•', 16 );
	}

	/**
	 * Persist Turnstile settings from the spam protection drawer POST.
	 *
	 * Enable or key changes require a verified client token unless only disabling
	 * with unchanged keys. Rate limit / Akismet are saved separately by the caller.
	 *
	 * @param array<string, mixed> $source Typically $_POST.
	 * @return array{ok:bool,message:string}
	 */
	public static function save_from_post( $source ) {
		$current_site_key = self::get_site_key();

		$wants_enabled    = ! empty( $source['sobiforms_turnstile_enabled'] );
		$new_site_key     = isset( $source['sobiforms_turnstile_site_key'] )
			? sanitize_text_field( wp_unslash( $source['sobiforms_turnstile_site_key'] ) )
			: $current_site_key;
		$new_secret_plain = self::plain_secret_from_post( $source );
		$token            = isset( $source['sobiforms_turnstile_token'] )
			? sanitize_text_field( wp_unslash( $source['sobiforms_turnstile_token'] ) )
			: '';

		// No Turnstile keys in the form or in storage — save other spam settings only.
		if ( '' === $new_site_key && '' === $new_secret_plain && ! self::is_configured() ) {
			update_option( self::OPTION_ENABLED, 0, false );

			return array(
				'ok'      => true,
				'message' => '',
			);
		}

		$site_key_changed = $new_site_key !== $current_site_key;
		$secret_changed   = '' !== $new_secret_plain;
		$keys_changed     = $site_key_changed || $secret_changed;

		if ( ! $wants_enabled ) {
			if ( $keys_changed ) {
				return array(
					'ok'      => false,
					'message' => __( 'Verify your Turnstile keys before saving changes.', 'sobi-forms' ),
				);
			}

			update_option( self::OPTION_ENABLED, 0, false );

			return array(
				'ok'      => true,
				'message' => '',
			);
		}

		if ( '' === $new_site_key ) {
			return array(
				'ok'      => false,
				'message' => __( 'A Turnstile site key is required.', 'sobi-forms' ),
			);
		}

		$secret_for_verify = '' !== $new_secret_plain ? $new_secret_plain : self::get_secret();
		if ( '' === $secret_for_verify ) {
			return array(
				'ok'      => false,
				'message' => __( 'A Turnstile secret key is required.', 'sobi-forms' ),
			);
		}

		$needs_verify = $keys_changed || ! self::is_configured();

		if ( self::is_configured() && ! $keys_changed ) {
			$needs_verify = false;
		}

		if ( $needs_verify ) {
			if ( '' === $token ) {
				return array(
					'ok'      => false,
					'message' => __( 'Verify your Turnstile keys before enabling or saving new keys.', 'sobi-forms' ),
				);
			}

			$verify_source = array(
				'sobiforms_turnstile_site_key' => $new_site_key,
				'sobiforms_turnstile_secret_key' => $new_secret_plain,
				'sobiforms_turnstile_token'    => $token,
			);
			$test          = self::run_keys_test( $verify_source );
			if ( empty( $test['ok'] ) ) {
				return array(
					'ok'      => false,
					'message' => $test['message'],
				);
			}
		}

		self::save_settings(
			array(
				'enabled'  => true,
				'site_key' => $new_site_key,
			),
			$new_secret_plain
		);

		return array(
			'ok'      => true,
			'message' => '',
		);
	}

	/**
	 * Persist Turnstile option values (enabled, site key, secret).
	 *
	 * @param array<string, mixed> $input       Sanitized POST-derived values.
	 * @param string               $new_secret Plain secret; empty keeps existing.
	 */
	public static function save_settings( $input, $new_secret = '' ) {
		$enabled = ! empty( $input['enabled'] );
		update_option( self::OPTION_ENABLED, $enabled ? 1 : 0, false );

		$site_key = isset( $input['site_key'] ) ? sanitize_text_field( (string) $input['site_key'] ) : '';
		update_option( self::OPTION_SITE_KEY, $site_key, false );

		if ( is_string( $new_secret ) && '' !== $new_secret ) {
			$encrypted = self::encrypt_secret( $new_secret );
			if ( '' !== $encrypted ) {
				update_option( self::OPTION_SECRET_KEY, $encrypted, false );
			}
		}
	}

	/**
	 * Parse Turnstile fields from POST.
	 *
	 * @param array<string, mixed> $source Typically $_POST.
	 * @return array{enabled: bool, site_key: string}
	 */
	public static function parse_post_input( $source ) {
		return array(
			'enabled'  => ! empty( $source['sobiforms_turnstile_enabled'] ),
			'site_key' => isset( $source['sobiforms_turnstile_site_key'] )
				? sanitize_text_field( wp_unslash( $source['sobiforms_turnstile_site_key'] ) )
				: '',
		);
	}

	/**
	 * Plain secret from POST (empty when field omitted or blank).
	 *
	 * @param array<string, mixed> $source Typically $_POST.
	 * @return string
	 */
	public static function plain_secret_from_post( $source ) {
		if ( ! isset( $source['sobiforms_turnstile_secret_key'] ) ) {
			return '';
		}

		return (string) wp_unslash( $source['sobiforms_turnstile_secret_key'] );
	}

	/**
	 * @return string
	 */
	private static function get_remote_ip() {
		if ( ! isset( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}

	/**
	 * @param string $plain Plain secret.
	 * @return string Encrypted blob (base64).
	 */
	private static function encrypt_secret( $plain ) {
		if ( ! is_string( $plain ) || '' === $plain ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$key    = hash( 'sha256', wp_salt( 'auth' ), true );
		$iv     = openssl_random_pseudo_bytes( 16 );
		$cipher = openssl_encrypt( $plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $cipher ) {
			return '';
		}

		return base64_encode( $iv . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * @param string $blob Encrypted blob.
	 * @return string
	 */
	private static function decrypt_secret( $blob ) {
		if ( ! is_string( $blob ) || '' === $blob ) {
			return '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$raw = base64_decode( $blob, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}

		$iv     = substr( $raw, 0, 16 );
		$cipher = substr( $raw, 16 );
		$key    = hash( 'sha256', wp_salt( 'auth' ), true );
		$plain  = openssl_decrypt( $cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		return is_string( $plain ) ? $plain : '';
	}
}
