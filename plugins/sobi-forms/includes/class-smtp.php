<?php
/**
 * SMTP account storage and credential helpers.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persists SMTP accounts in wp_options (v1: single account).
 */
class Sobiforms_Smtp {

	const OPTION_ACCOUNTS = 'sobiforms_smtp_accounts';

	/**
	 * Default empty account shape.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_account() {
		return array(
			'id'         => 'default',
			'enabled'    => false,
			'host'       => '',
			'port'       => 587,
			'encryption' => 'tls',
			'username'   => '',
			'password'   => '',
			'from_email' => '',
			'from_name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * Stored SMTP accounts (array-ready for Pro multi-account).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_accounts() {
		$stored = get_option( self::OPTION_ACCOUNTS, null );

		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return array( self::default_account() );
		}

		$accounts = array();
		foreach ( array_values( $stored ) as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$accounts[] = self::normalize_account( $row, $index );
		}

		if ( empty( $accounts ) ) {
			return array( self::default_account() );
		}

		return $accounts;
	}

	/**
	 * Primary account for the v1 UI (index 0).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_primary_account() {
		$accounts = self::get_accounts();

		return $accounts[0];
	}

	/**
	 * First enabled account with complete configuration.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_active_account() {
		foreach ( self::get_accounts() as $account ) {
			if ( empty( $account['enabled'] ) ) {
				continue;
			}
			if ( self::is_account_configured( $account ) ) {
				return $account;
			}
		}

		return null;
	}

	/**
	 * Whether the primary SMTP account is ready (host, password, from email).
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return self::is_account_configured( self::get_primary_account() );
	}

	/**
	 * Whether an account has enough data to send mail.
	 *
	 * @param array<string, mixed> $account Account row.
	 * @return bool
	 */
	public static function is_account_configured( $account ) {
		if ( ! is_array( $account ) ) {
			return false;
		}

		$host = sanitize_text_field( $account['host'] ?? '' );
		if ( '' === $host ) {
			return false;
		}

		$from_email = sanitize_email( $account['from_email'] ?? '' );
		if ( ! is_email( $from_email ) ) {
			return false;
		}

		// Use get_password() so a password typed in the form (_plain_password) counts
		// before it has been saved — same as is_connection_testable().
		return '' !== self::get_password( $account );
	}

	/**
	 * Save the primary SMTP account (enforces max account limit).
	 *
	 * @param array<string, mixed> $input        Sanitized field values.
	 * @param string               $new_password Plain password; empty keeps existing.
	 * @return bool
	 */
	public static function save_account( $input, $new_password = '' ) {
		$existing  = self::get_primary_account();
		$from_name = isset( $input['from_name'] ) ? sanitize_text_field( $input['from_name'] ) : '';
		if ( '' === $from_name ) {
			$from_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}

		$account = array(
			'id'         => 'default',
			'enabled'    => ! empty( $input['enabled'] ),
			'host'       => sanitize_text_field( $input['host'] ?? '' ),
			'port'       => absint( $input['port'] ?? 587 ),
			'encryption' => self::sanitize_encryption( $input['encryption'] ?? 'tls' ),
			'username'   => sanitize_text_field( $input['username'] ?? '' ),
			'from_email' => sanitize_email( $input['from_email'] ?? '' ),
			'from_name'  => $from_name,
			'password'   => is_string( $existing['password'] ?? '' ) ? $existing['password'] : '',
		);

		if ( $account['port'] < 1 || $account['port'] > 65535 ) {
			$account['port'] = 587;
		}

		if ( is_string( $new_password ) && '' !== $new_password ) {
			$account['password'] = self::encrypt_password( $new_password );
		}

		$accounts = array( $account );
		$max      = Sobiforms_Features::max_smtp_accounts();
		if ( count( $accounts ) > $max ) {
			$accounts = array_slice( $accounts, 0, $max );
		}

		return update_option( self::OPTION_ACCOUNTS, $accounts );
	}

	/**
	 * Plain SMTP password for PHPMailer (constant override supported).
	 *
	 * @param array<string, mixed> $account Account row.
	 * @return string
	 */
	public static function get_password( $account ) {
		if ( ! empty( $account['_plain_password'] ) && is_string( $account['_plain_password'] ) ) {
			return $account['_plain_password'];
		}

		if ( defined( 'SOBIFORMS_SMTP_PASSWORD' ) && is_string( SOBIFORMS_SMTP_PASSWORD ) && '' !== SOBIFORMS_SMTP_PASSWORD ) {
			return SOBIFORMS_SMTP_PASSWORD;
		}

		$encrypted = is_string( $account['password'] ?? '' ) ? $account['password'] : '';

		return self::decrypt_password( $encrypted );
	}

	/**
	 * Build an account array from the Email settings form (saved password when field is blank).
	 *
	 * @param array<string, mixed> $source Typically $_POST.
	 * @return array<string, mixed>
	 */
	public static function account_from_request( $source ) {
		$existing = self::get_primary_account();
		$input    = self::parse_post_input( $source );
		$plain    = self::plain_password_from_post( $source );

		$account = array(
			'id'         => 'default',
			'enabled'    => ! empty( $input['enabled'] ),
			'host'       => sanitize_text_field( $input['host'] ?? '' ),
			'port'       => absint( $input['port'] ?? 587 ),
			'encryption' => self::sanitize_encryption( $input['encryption'] ?? 'tls' ),
			'username'   => sanitize_text_field( $input['username'] ?? '' ),
			'from_email' => sanitize_email( $input['from_email'] ?? '' ),
			'from_name'  => sanitize_text_field( $input['from_name'] ?? '' ),
			'password'   => is_string( $existing['password'] ?? '' ) ? $existing['password'] : '',
		);

		if ( $account['port'] < 1 || $account['port'] > 65535 ) {
			$account['port'] = 587;
		}

		if ( '' === $account['from_name'] ) {
			$account['from_name'] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}

		if ( '' !== $plain ) {
			$account['_plain_password'] = $plain;
		}

		return $account;
	}

	/**
	 * Whether host + credentials are present enough to test SMTP auth.
	 *
	 * @param array<string, mixed> $account Account row.
	 * @return bool
	 */
	public static function is_connection_testable( $account ) {
		if ( ! is_array( $account ) ) {
			return false;
		}

		$host = sanitize_text_field( $account['host'] ?? '' );
		if ( '' === $host ) {
			return false;
		}

		return '' !== self::get_password( $account );
	}

	/**
	 * Parse sanitized SMTP field values from a request.
	 *
	 * @param array<string, mixed> $source Typically $_POST.
	 * @return array<string, mixed>
	 */
	public static function parse_post_input( $source ) {
		$from_name = isset( $source['sobiforms_smtp_from_name'] )
			? sanitize_text_field( wp_unslash( $source['sobiforms_smtp_from_name'] ) )
			: '';

		return array(
			'enabled'    => ! empty( $source['sobiforms_smtp_enabled'] ),
			'host'       => isset( $source['sobiforms_smtp_host'] ) ? sanitize_text_field( wp_unslash( $source['sobiforms_smtp_host'] ) ) : '',
			'port'       => isset( $source['sobiforms_smtp_port'] ) ? absint( wp_unslash( $source['sobiforms_smtp_port'] ) ) : 587,
			'encryption' => isset( $source['sobiforms_smtp_encryption'] ) ? sanitize_key( wp_unslash( $source['sobiforms_smtp_encryption'] ) ) : 'tls',
			'username'   => isset( $source['sobiforms_smtp_username'] ) ? sanitize_text_field( wp_unslash( $source['sobiforms_smtp_username'] ) ) : '',
			'from_email' => isset( $source['sobiforms_smtp_from_email'] ) ? sanitize_email( wp_unslash( $source['sobiforms_smtp_from_email'] ) ) : '',
			'from_name'  => $from_name,
		);
	}

	/**
	 * @param array<string, mixed> $source Typically $_POST.
	 * @return string
	 */
	public static function plain_password_from_post( $source ) {
		if ( ! isset( $source['sobiforms_smtp_password'] ) ) {
			return '';
		}

		return (string) wp_unslash( $source['sobiforms_smtp_password'] );
	}

	/**
	 * @param string $value none|ssl|tls
	 * @return string
	 */
	public static function sanitize_encryption( $value ) {
		$value = sanitize_key( $value );
		$allowed = array( 'none', 'ssl', 'tls' );

		return in_array( $value, $allowed, true ) ? $value : 'tls';
	}

	/**
	 * Whether a saved password exists (encrypted option or wp-config constant).
	 *
	 * @param array<string, mixed>|null $account Optional account row; defaults to primary.
	 * @return bool
	 */
	public static function has_stored_password( $account = null ) {
		if ( defined( 'SOBIFORMS_SMTP_PASSWORD' ) && is_string( SOBIFORMS_SMTP_PASSWORD ) && '' !== SOBIFORMS_SMTP_PASSWORD ) {
			return true;
		}

		if ( null === $account ) {
			$account = self::get_primary_account();
		}

		return self::has_password( $account );
	}

	/**
	 * @param array<string, mixed> $account Account row.
	 * @return bool
	 */
	private static function has_password( $account ) {
		if ( defined( 'SOBIFORMS_SMTP_PASSWORD' ) && is_string( SOBIFORMS_SMTP_PASSWORD ) && '' !== SOBIFORMS_SMTP_PASSWORD ) {
			return true;
		}

		$encrypted = is_string( $account['password'] ?? '' ) ? $account['password'] : '';

		return '' !== $encrypted && '' !== self::decrypt_password( $encrypted );
	}

	/**
	 * @param array<string, mixed> $row   Raw stored row.
	 * @param int                  $index List index.
	 * @return array<string, mixed>
	 */
	private static function normalize_account( $row, $index ) {
		$defaults = self::default_account();

		return array(
			'id'         => sanitize_key( $row['id'] ?? ( 0 === $index ? 'default' : 'account-' . $index ) ),
			'enabled'    => ! empty( $row['enabled'] ),
			'host'       => sanitize_text_field( $row['host'] ?? '' ),
			'port'       => max( 1, min( 65535, absint( $row['port'] ?? 587 ) ) ),
			'encryption' => self::sanitize_encryption( $row['encryption'] ?? 'tls' ),
			'username'   => sanitize_text_field( $row['username'] ?? '' ),
			'password'   => is_string( $row['password'] ?? '' ) ? $row['password'] : '',
			'from_email' => sanitize_email( $row['from_email'] ?? '' ),
			'from_name'  => sanitize_text_field( $row['from_name'] ?? $defaults['from_name'] ),
		);
	}

	/**
	 * @param string $plain Plain password.
	 * @return string Encrypted blob (base64).
	 */
	private static function encrypt_password( $plain ) {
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
	private static function decrypt_password( $blob ) {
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
