<?php
/**
 * Portal authentication: tokens, magic links, OTP, sessions.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names from Sobiforms_DB only.

/**
 * Handles portal authentication and sessions.
 */
final class Sobiforms_Portal_Auth {

	const SESSION_COOKIE = 'sobiforms_portal_session';
	const TOKEN_TTL = 1 * HOUR_IN_SECONDS; // Fallback token TTL.
	const LOGIN_TTL = 15 * MINUTE_IN_SECONDS; // Magic link + OTP share the same short window.

	const RATE_LIMIT_TRANSIENT_PREFIX = 'sobiforms_portal_rate_';
	const RATE_LIMIT_WINDOW           = 5 * MINUTE_IN_SECONDS;
	const RATE_LIMIT_MAX_REQUESTS     = 5;

	/**
	 * Create a new portal session for a viewer.
	 *
	 * @param string $viewer_email Viewer email.
	 * @param int    $token_version Token version.
	 * @return string Session token.
	 */
	public static function create_session( $viewer_email, $token_version ) {
		global $wpdb;

		$token      = bin2hex( random_bytes( 32 ) );
		$token_hash = self::hash_token( $token );
		$now        = current_time( 'mysql', true );
		$expires    = gmdate( 'Y-m-d H:i:s', time() + self::get_session_ttl() );

		$table = Sobiforms_DB::portal_sessions_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->insert(
			$table,
			array(
				'session_hash'  => $token_hash,
				'viewer_email'  => sanitize_email( $viewer_email ),
				'token_version' => absint( $token_version ),
				'expires_at'    => $expires,
				'last_seen_at'  => $now,
				'created_at'    => $now,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		// Set session cookie.
		self::set_session_cookie( $token );

		return $token;
	}

	/**
	 * Get viewer from session cookie.
	 *
	 * @return array<string, mixed>|null Viewer row or null if invalid/expired.
	 */
	public static function get_session_viewer() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Session token validated below.
		$token = isset( $_COOKIE[ self::SESSION_COOKIE ] ) ? $_COOKIE[ self::SESSION_COOKIE ] : '';
		if ( ! is_string( $token ) || '' === $token ) {
			return null;
		}

		$token_hash = self::hash_token( $token );

		global $wpdb;
		$sessions_table = Sobiforms_DB::portal_sessions_table_name();
		$viewers_table  = Sobiforms_DB::portal_viewers_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$session = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$sessions_table} WHERE session_hash = %s AND expires_at > UTC_TIMESTAMP()",
				$token_hash
			),
			ARRAY_A
		);

		if ( ! $session ) {
			self::destroy_session();
			return null;
		}

		// Fetch viewer and validate.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$viewer = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$viewers_table} WHERE email = %s",
				$session['viewer_email']
			),
			ARRAY_A
		);

		if ( ! $viewer ) {
			self::destroy_session();
			return null;
		}

		// Check if viewer is enabled.
		if ( empty( $viewer['enabled'] ) ) {
			self::destroy_session();
			return null;
		}

		// Check if token_version matches (revocation safety).
		if ( (int) $session['token_version'] !== (int) $viewer['token_version'] ) {
			self::destroy_session();
			return null;
		}

		// Update last_seen_at.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->update(
			$sessions_table,
			array( 'last_seen_at' => current_time( 'mysql', true ) ),
			array( 'session_hash' => $token_hash ),
			array( '%s' ),
			array( '%s' )
		);

		return $viewer;
	}

	/**
	 * Destroy the current session.
	 */
	public static function destroy_session() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Session token validated below.
		$token = isset( $_COOKIE[ self::SESSION_COOKIE ] ) ? $_COOKIE[ self::SESSION_COOKIE ] : '';
		if ( is_string( $token ) && '' !== $token ) {
			$token_hash = self::hash_token( $token );

			global $wpdb;
			$table = Sobiforms_DB::portal_sessions_table_name();

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->delete(
				$table,
				array( 'session_hash' => $token_hash ),
				array( '%s' )
			);
		}

		// Clear cookie.
		self::clear_session_cookie();
	}

	/**
	 * Create a new portal token (entry, magic_link, or otp).
	 *
	 * @param string   $type          Token type: 'entry', 'magic_link', 'otp'.
	 * @param string   $viewer_email  Viewer email.
	 * @param int|null $submission_id Submission ID (for entry tokens).
	 * @param string   $code          OTP code (for otp tokens).
	 * @return string Token.
	 */
	public static function create_token( $type, $viewer_email, $submission_id = null, $code = '' ) {
		global $wpdb;

		$token      = bin2hex( random_bytes( 32 ) );
		$token_hash = self::hash_token( $token );
		$now        = current_time( 'mysql', true );

		if ( 'otp' === $type || 'magic_link' === $type ) {
			// Login credentials are short-lived; user can re-request from the portal URL.
			$ttl = self::LOGIN_TTL;
		} elseif ( 'entry' === $type ) {
			// Deep-link from notification emails stays valid for the configured entry window.
			$ttl = Sobiforms_Inbox_Pro_Settings::get_entry_ttl_days() * DAY_IN_SECONDS;
		} else {
			$ttl = self::TOKEN_TTL;
		}

		// Always store expiry in UTC; comparisons use UTC_TIMESTAMP().
		$expires = gmdate( 'Y-m-d H:i:s', time() + $ttl );

		$code_hash = ( '' !== $code ) ? self::hash_token( $code ) : null;

		$table = Sobiforms_DB::portal_tokens_table_name();

		$row = array(
			'token_hash'   => $token_hash,
			'type'         => $type,
			'viewer_email' => sanitize_email( $viewer_email ),
			'expires_at'   => $expires,
			'created_at'   => $now,
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s' );

		if ( $submission_id ) {
			$row['submission_id'] = absint( $submission_id );
			$formats[]            = '%d';
		}

		if ( null !== $code_hash ) {
			$row['code_hash'] = $code_hash;
			$formats[]        = '%s';
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->insert( $table, $row, $formats );

		return $token;
	}

	/**
	 * Redeem a magic link token (creates session immediately).
	 *
	 * @param string $token Magic link token.
	 * @return array<string, mixed>|null Viewer row or null on failure.
	 */
	public static function redeem_magic_link( $token ) {
		global $wpdb;

		$token_hash = self::hash_token( $token );
		$table      = Sobiforms_DB::portal_tokens_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$token_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE token_hash = %s AND type = %s AND expires_at > UTC_TIMESTAMP() AND used_at IS NULL",
				$token_hash,
				'magic_link'
			),
			ARRAY_A
		);

		if ( ! $token_row ) {
			return null;
		}

		// Mark token as used.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->update(
			$table,
			array( 'used_at' => current_time( 'mysql', true ) ),
			array( 'token_hash' => $token_hash ),
			array( '%s' ),
			array( '%s' )
		);

		// Fetch viewer.
		$viewer = Sobiforms_Portal_Viewers::get_by_email( $token_row['viewer_email'] );
		if ( ! $viewer || empty( $viewer['enabled'] ) ) {
			return null;
		}

		// Create session.
		self::create_session( $viewer['email'], (int) $viewer['token_version'] );

		return $viewer;
	}

	/**
	 * Redeem an OTP code (creates session immediately).
	 *
	 * @param string $email Viewer email.
	 * @param string $code  OTP code.
	 * @return array<string, mixed>|null Viewer row or null on failure.
	 */
	public static function redeem_otp( $email, $code ) {
		global $wpdb;

		$email = sanitize_email( $email );
		$code  = preg_replace( '/\D+/', '', (string) $code );
		if ( ! is_email( $email ) || 6 !== strlen( $code ) ) {
			return null;
		}

		$code_hash = self::hash_token( $code );
		$table     = Sobiforms_DB::portal_tokens_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$token_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE viewer_email = %s AND type = %s AND code_hash = %s AND expires_at > UTC_TIMESTAMP() AND used_at IS NULL",
				$email,
				'otp',
				$code_hash
			),
			ARRAY_A
		);

		if ( ! $token_row ) {
			return null;
		}

		// Mark token as used.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->update(
			$table,
			array( 'used_at' => current_time( 'mysql', true ) ),
			array( 'id' => (int) $token_row['id'] ),
			array( '%s' ),
			array( '%d' )
		);

		// Fetch viewer.
		$viewer = Sobiforms_Portal_Viewers::get_by_email( $email );
		if ( ! $viewer || empty( $viewer['enabled'] ) ) {
			return null;
		}

		// Create session.
		self::create_session( $viewer['email'], (int) $viewer['token_version'] );

		return $viewer;
	}

	/**
	 * Request portal login — one email with magic link + OTP (rate-limited).
	 *
	 * @param string $email Viewer email.
	 * @return bool True on success, false if rate-limited or invalid.
	 */
	public static function request_login( $email ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return false;
		}

		if ( ! self::check_rate_limit( $email ) ) {
			return false;
		}

		$viewer = Sobiforms_Portal_Viewers::get_by_email( $email );
		if ( ! $viewer || empty( $viewer['enabled'] ) ) {
			// Silent failure for security (don't reveal if email exists).
			return true;
		}

		$token = self::create_token( 'magic_link', $email );
		$code  = str_pad( (string) wp_rand( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		self::create_token( 'otp', $email, null, $code );

		$portal_path = Sobiforms_Inbox_Pro_Settings::get_portal_path();
		$magic_url   = add_query_arg(
			Sobiforms_Portal_Router::QUERY_TOKEN,
			$token,
			home_url( '/' . $portal_path )
		);

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: %s: site name */
			__( 'Sign in to %s', 'sobi-forms' ),
			$site
		);

		$message = sprintf(
			/* translators: 1: site name, 2: magic link URL, 3: OTP code */
			__(
				"Sign in to %1\$s\n\nClick the link below to sign in instantly:\n\n%2\$s\n\nOr enter this code on the login screen:\n\n%3\$s\n\nThe link and code both expire in 15 minutes.",
				'sobi-forms'
			),
			$site,
			$magic_url,
			$code
		);

		wp_mail( $email, $subject, $message );

		return true;
	}

	/**
	 * @deprecated Use request_login() — kept for callers expecting the old split API.
	 *
	 * @param string $email Viewer email.
	 * @return bool
	 */
	public static function request_magic_link( $email ) {
		return self::request_login( $email );
	}

	/**
	 * @deprecated Use request_login() — kept for callers expecting the old split API.
	 *
	 * @param string $email Viewer email.
	 * @return bool
	 */
	public static function request_otp( $email ) {
		return self::request_login( $email );
	}

	/**
	 * Verify an entry token (doesn't create session, just validates access).
	 *
	 * @param string $token         Entry token.
	 * @param int    $submission_id Submission ID.
	 * @return bool True if valid and viewer can access submission.
	 */
	public static function verify_entry_token( $token, $submission_id ) {
		global $wpdb;

		$token_hash    = self::hash_token( $token );
		$submission_id = absint( $submission_id );
		$table         = Sobiforms_DB::portal_tokens_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$token_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE token_hash = %s AND type = %s AND submission_id = %d AND expires_at > UTC_TIMESTAMP()",
				$token_hash,
				'entry',
				$submission_id
			),
			ARRAY_A
		);

		if ( ! $token_row ) {
			return false;
		}

		// Fetch viewer and validate.
		$viewer = Sobiforms_Portal_Viewers::get_by_email( $token_row['viewer_email'] );
		if ( ! $viewer || empty( $viewer['enabled'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Check rate limit for an email.
	 *
	 * @param string $email Viewer email.
	 * @return bool True if allowed, false if rate-limited.
	 */
	private static function check_rate_limit( $email ) {
		$transient_key = self::RATE_LIMIT_TRANSIENT_PREFIX . md5( $email );
		$count         = get_transient( $transient_key );

		if ( false === $count ) {
			set_transient( $transient_key, 1, self::RATE_LIMIT_WINDOW );
			return true;
		}

		if ( (int) $count >= self::RATE_LIMIT_MAX_REQUESTS ) {
			return false;
		}

		set_transient( $transient_key, (int) $count + 1, self::RATE_LIMIT_WINDOW );
		return true;
	}

	/**
	 * Session TTL in seconds (from portal settings).
	 *
	 * @return int
	 */
	private static function get_session_ttl() {
		return max( 1, Sobiforms_Inbox_Pro_Settings::get_entry_ttl_days() ) * DAY_IN_SECONDS;
	}

	/**
	 * Hash a token or code with HMAC-SHA256.
	 *
	 * @param string $value Token or code.
	 * @return string Hash (64 characters).
	 */
	private static function hash_token( $value ) {
		return hash_hmac( 'sha256', $value, wp_salt( 'auth' ) );
	}

	/**
	 * Set the session cookie.
	 *
	 * @param string $token Session token.
	 */
	private static function set_session_cookie( $token ) {
		$secure   = is_ssl();
		$samesite = 'Lax';

		setcookie(
			self::SESSION_COOKIE,
			$token,
			array(
				'expires'  => time() + self::get_session_ttl(),
				'path'     => '/',
				'domain'   => '',
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => $samesite,
			)
		);
	}

	/**
	 * Clear the session cookie.
	 */
	private static function clear_session_cookie() {
		setcookie(
			self::SESSION_COOKIE,
			'',
			array(
				'expires'  => time() - YEAR_IN_SECONDS,
				'path'     => '/',
				'domain'   => '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
