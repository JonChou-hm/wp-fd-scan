<?php
/**
 * Connection to Cormak: OAuth 2.1 (dynamic client registration + PKCE),
 * encrypted token storage and the Blog Generator API.
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to https://mcp.cormak.app. Tokens never leave the server side of WordPress.
 */
class Cormak_Blog_Client {

	const OPTION_CONNECTION = 'cormak_blog_connection';
	const OPTION_CLIENT     = 'cormak_blog_client';
	const SCOPE             = 'blog:use';
	const LOCK              = 'cormak_blog_token_refresh';

	/**
	 * API origin. Overridable for development with the CORMAK_BLOG_API_BASE constant
	 * or the cormak_blog_api_base filter.
	 */
	public static function base() {
		$base = defined( 'CORMAK_BLOG_API_BASE' ) ? CORMAK_BLOG_API_BASE : 'https://mcp.cormak.app';
		return untrailingslashit( (string) apply_filters( 'cormak_blog_api_base', $base ) );
	}

	/** OAuth resource indicator; tokens are bound to it. */
	public static function resource() {
		return self::base() . '/mcp';
	}

	/** Where Cormak sends the owner back after the consent screen. */
	public static function redirect_uri() {
		return admin_url( 'admin.php?page=cormak-blog' );
	}

	/** Cormak accepts https redirects, and plain http only on localhost. */
	public static function redirect_allowed() {
		$uri  = self::redirect_uri();
		$host = wp_parse_url( $uri, PHP_URL_HOST );
		return 0 === strpos( $uri, 'https://' ) || in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true );
	}

	// ─── Token storage ──────────────────────────────────────────────────────

	/** 32-byte key derived from this site's secret salts. */
	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|cormak-blog|' . wp_salt( 'secure_auth' ), true );
	}

	private static function encrypt( $plain ) {
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$iv = random_bytes( 16 );
		$cipher = openssl_encrypt( $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		$mac = hash_hmac( 'sha256', $iv . $cipher, self::key(), true );
		return 'o1:' . base64_encode( $iv . $mac . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	private static function decrypt( $stored ) {
		if ( ! is_string( $stored ) || strlen( $stored ) < 4 ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw ) {
			return null;
		}
		if ( 0 === strpos( $stored, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			if ( strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
				return null;
			}
			$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
			return false === $plain ? null : $plain;
		}
		if ( 0 === strpos( $stored, 'o1:' ) && strlen( $raw ) > 48 ) {
			$iv = substr( $raw, 0, 16 );
			$mac = substr( $raw, 16, 32 );
			$cipher = substr( $raw, 48 );
			if ( ! hash_equals( hash_hmac( 'sha256', $iv . $cipher, self::key(), true ), $mac ) ) {
				return null;
			}
			$plain = openssl_decrypt( $cipher, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
			return false === $plain ? null : $plain;
		}
		return null;
	}

	/**
	 * Current connection, or null when not connected. Read straight from the
	 * database so a token refreshed by another request is never missed.
	 */
	public static function connection( $fresh = false ) {
		if ( $fresh ) {
			wp_cache_delete( self::OPTION_CONNECTION, 'options' );
		}
		$stored = get_option( self::OPTION_CONNECTION );
		if ( ! is_array( $stored ) || empty( $stored['tokens'] ) ) {
			return null;
		}
		$plain = self::decrypt( $stored['tokens'] );
		$tokens = $plain ? json_decode( $plain, true ) : null;
		if ( ! is_array( $tokens ) || empty( $tokens['access_token'] ) || empty( $tokens['refresh_token'] ) ) {
			return null;
		}
		return array_merge( $stored, $tokens );
	}

	public static function is_connected() {
		return null !== self::connection();
	}

	private static function save_tokens( array $tokens, $client_id ) {
		$plain = wp_json_encode(
			array(
				'access_token'  => (string) $tokens['access_token'],
				'refresh_token' => (string) $tokens['refresh_token'],
			)
		);
		update_option(
			self::OPTION_CONNECTION,
			array(
				'tokens'       => self::encrypt( $plain ),
				'client_id'    => $client_id,
				'expires_at'   => time() + max( 60, (int) ( $tokens['expires_in'] ?? 3600 ) ),
				'connected_at' => time(),
				'resource'     => self::resource(),
			),
			false
		);
	}

	public static function forget() {
		delete_option( self::OPTION_CONNECTION );
		delete_transient( 'cormak_blog_account' );
	}

	// ─── HTTP helpers ──────────────────────────────────────────────────────

	private static function user_agent() {
		return 'Cormak-Blog-WP/' . CORMAK_BLOG_VERSION . '; WordPress/' . get_bloginfo( 'version' );
	}

	/**
	 * @return array{status:int,body:array}|WP_Error
	 */
	private static function post( $path, $args ) {
		$response = wp_remote_post(
			self::base() . $path,
			array_merge(
				array(
					'timeout'     => 30,
					'redirection' => 0,
					'user-agent'  => self::user_agent(),
				),
				$args
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'cormak_network', $response->get_error_message() );
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => is_array( $body ) ? $body : array(),
		);
	}

	// ─── OAuth ─────────────────────────────────────────────────────────────

	/** Registered client for the current admin URL (re-registers when the site moves). */
	public static function client_id() {
		$client = get_option( self::OPTION_CLIENT );
		if ( is_array( $client ) && ! empty( $client['client_id'] ) && ( $client['redirect_uri'] ?? '' ) === self::redirect_uri() && ( $client['base'] ?? '' ) === self::base() ) {
			return $client['client_id'];
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$name = substr( 'WordPress Blog · ' . ( $host ? $host : get_bloginfo( 'name' ) ), 0, 80 );
		$result = self::post(
			'/mcp/register',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'client_name'                => $name,
						'redirect_uris'              => array( self::redirect_uri() ),
						'token_endpoint_auth_method' => 'none',
						'grant_types'                => array( 'authorization_code', 'refresh_token' ),
						'response_types'             => array( 'code' ),
					)
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 201 !== $result['status'] || empty( $result['body']['client_id'] ) ) {
			return new WP_Error( 'cormak_register', (string) ( $result['body']['error'] ?? 'register_failed' ) );
		}
		update_option(
			self::OPTION_CLIENT,
			array(
				'client_id'    => sanitize_text_field( $result['body']['client_id'] ),
				'redirect_uri' => self::redirect_uri(),
				'base'         => self::base(),
			),
			false
		);
		return sanitize_text_field( $result['body']['client_id'] );
	}

	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Start the consent flow: returns the URL to send the owner to.
	 *
	 * The authorize request is made from WordPress first. Cormak answers with a
	 * redirect to its consent page, which becomes the browser target. If Cormak
	 * no longer knows this client (400), the plugin registers again and retries
	 * once instead of leaving the owner on an error page.
	 */
	public static function begin_authorization() {
		$verifier = self::base64url( random_bytes( 48 ) );
		$state    = self::base64url( random_bytes( 24 ) );
		set_transient(
			'cormak_blog_oauth_' . $state,
			array(
				'verifier' => $verifier,
				'user'     => get_current_user_id(),
			),
			15 * MINUTE_IN_SECONDS
		);
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$client_id = self::client_id();
			if ( is_wp_error( $client_id ) ) {
				return $client_id;
			}
			$url = self::authorize_url( $client_id, $state, $verifier );
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 15,
					'redirection' => 0,
					'user-agent'  => self::user_agent(),
				)
			);
			if ( is_wp_error( $response ) ) {
				return $url;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( $code >= 300 && $code < 400 && 0 === strpos( $location, 'https://' ) ) {
				return $location;
			}
			if ( 400 !== $code ) {
				return $url;
			}
			// Unknown client or redirect: register this site again.
			delete_option( self::OPTION_CLIENT );
		}
		return new WP_Error( 'cormak_register', 'authorize_rejected' );
	}

	private static function authorize_url( $client_id, $state, $verifier ) {
		return add_query_arg(
			array(
				'response_type'         => 'code',
				'client_id'             => rawurlencode( $client_id ),
				'redirect_uri'          => rawurlencode( self::redirect_uri() ),
				'scope'                 => rawurlencode( self::SCOPE ),
				'state'                 => rawurlencode( $state ),
				'code_challenge'        => rawurlencode( self::base64url( hash( 'sha256', $verifier, true ) ) ),
				'code_challenge_method' => 'S256',
				'resource'              => rawurlencode( self::resource() ),
			),
			self::base() . '/mcp/authorize'
		);
	}

	/** Finish the consent flow on the redirect back to WordPress. */
	public static function complete_authorization( $code, $state ) {
		$pending = get_transient( 'cormak_blog_oauth_' . $state );
		delete_transient( 'cormak_blog_oauth_' . $state );
		if ( ! is_array( $pending ) || (int) $pending['user'] !== get_current_user_id() ) {
			return new WP_Error( 'cormak_state', 'state_mismatch' );
		}
		$client = get_option( self::OPTION_CLIENT );
		if ( ! is_array( $client ) || empty( $client['client_id'] ) ) {
			return new WP_Error( 'cormak_state', 'client_missing' );
		}
		$result = self::post(
			'/mcp/token',
			array(
				'body' => array(
					'grant_type'    => 'authorization_code',
					'code'          => $code,
					'code_verifier' => $pending['verifier'],
					'client_id'     => $client['client_id'],
					'redirect_uri'  => self::redirect_uri(),
					'resource'      => self::resource(),
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 200 !== $result['status'] || empty( $result['body']['access_token'] ) ) {
			return new WP_Error( 'cormak_token', (string) ( $result['body']['error'] ?? 'token_failed' ) );
		}
		if ( false === strpos( ' ' . ( $result['body']['scope'] ?? '' ) . ' ', ' ' . self::SCOPE . ' ' ) ) {
			return new WP_Error( 'cormak_token', 'scope_not_granted' );
		}
		self::save_tokens( $result['body'], $client['client_id'] );
		delete_transient( 'cormak_blog_account' );
		return true;
	}

	/**
	 * Refresh tokens rotate and a reused refresh token revokes the whole
	 * connection on the Cormak side, so only one request may refresh at a time.
	 */
	private static function acquire_lock() {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared atomic mutex query; caching cannot serialize concurrent workers.
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK, 15 ) );
		// MySQL/MariaDB answer 1 (taken) or 0 (timed out). Anything else — NULL,
		// an error, or the SQLite driver's literal "1=1" — means no named locks.
		if ( '' === $wpdb->last_error && in_array( (string) $got, array( '0', '1' ), true ) ) {
			$wpdb->suppress_errors( $suppress );
			return '1' === (string) $got ? 'mysql' : false;
		}
		// Databases without GET_LOCK (SQLite): a plain INSERT on the unique
		// option name is an atomic mutex; an expired row is taken over.
		$deadline = microtime( true ) + 15;
		$acquired = false;
		do {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared atomic mutex query; caching cannot serialize concurrent workers.
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) ( time() + 30 ) ) );
			if ( $inserted ) {
				$acquired = 'row';
				break;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared atomic mutex query; caching cannot serialize concurrent workers.
			$held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
			if ( $held && $held < time() ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared atomic mutex query; caching cannot serialize concurrent workers.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, (string) $held ) );
				continue;
			}
			usleep( 250000 );
		} while ( microtime( true ) < $deadline );
		$wpdb->suppress_errors( $suppress );
		return $acquired;
	}

	private static function release_lock( $lock ) {
		global $wpdb;
		if ( 'mysql' === $lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared atomic mutex query; caching cannot serialize concurrent workers.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK ) );
		} elseif ( 'row' === $lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared atomic mutex query; caching cannot serialize concurrent workers.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		}
	}

	private static function refresh( array $seen ) {
		$locked = self::acquire_lock();
		try {
			$current = self::connection( true );
			if ( ! $current ) {
				return new WP_Error( 'cormak_disconnected', 'not_connected' );
			}
			// Another request already refreshed while this one waited.
			if ( $current['access_token'] !== $seen['access_token'] && $current['expires_at'] > time() + 60 ) {
				return $current;
			}
			if ( ! $locked ) {
				return new WP_Error( 'cormak_busy', 'refresh_busy' );
			}
			$result = self::post(
				'/mcp/token',
				array(
					'body' => array(
						'grant_type'    => 'refresh_token',
						'refresh_token' => $current['refresh_token'],
						'client_id'     => $current['client_id'],
						'resource'      => self::resource(),
					),
				)
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( 200 !== $result['status'] || empty( $result['body']['access_token'] ) ) {
				if ( 400 === $result['status'] && 'invalid_grant' === ( $result['body']['error'] ?? '' ) ) {
					self::forget();
					return new WP_Error( 'cormak_disconnected', 'connection_expired' );
				}
				return new WP_Error( 'cormak_token', (string) ( $result['body']['error'] ?? 'refresh_failed' ) );
			}
			self::save_tokens( $result['body'], $current['client_id'] );
			return self::connection( true );
		} finally {
			self::release_lock( $locked );
		}
	}

	/** Disconnect: revoke on Cormak (best effort) and forget locally. */
	public static function disconnect() {
		$current = self::connection( true );
		if ( $current ) {
			self::post(
				'/mcp/revoke',
				array(
					'timeout' => 10,
					'body'    => array(
						'token'     => $current['refresh_token'],
						'client_id' => $current['client_id'],
					),
				)
			);
		}
		self::forget();
	}

	// ─── Blog Generator API ─────────────────────────────────────────────────────────

	/**
	 * Call the Cormak Blog Generator API.
	 *
	 * @param array $payload Request body with an `action`.
	 * @param int   $timeout Seconds to wait.
	 * @return array{status:int,body:array}|WP_Error
	 */
	public static function call( array $payload, $timeout = 30 ) {
		$current = self::connection();
		if ( ! $current ) {
			return new WP_Error( 'cormak_disconnected', 'not_connected' );
		}
		if ( $current['expires_at'] <= time() + 60 ) {
			$current = self::refresh( $current );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
		}
		$body = wp_json_encode( $payload );
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$result = self::post(
				'/blog',
				array(
					'timeout' => $timeout,
					'headers' => array(
						'Authorization' => 'Bearer ' . $current['access_token'],
						'Content-Type'  => 'application/json',
					),
					'body'    => $body,
				)
			);
			if ( is_wp_error( $result ) || 401 !== $result['status'] || $attempt > 0 ) {
				return $result;
			}
			$current = self::refresh( $current );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
		}
		return new WP_Error( 'cormak_token', 'unauthorized' );
	}

	/** Account summary, cached for a minute. */
	public static function account( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( 'cormak_blog_account' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$result = self::call( array( 'action' => 'account' ), 15 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 200 !== $result['status'] ) {
			return new WP_Error( 'cormak_api', (string) ( $result['body']['error'] ?? 'account_unavailable' ) );
		}
		set_transient( 'cormak_blog_account', $result['body'], MINUTE_IN_SECONDS );
		return $result['body'];
	}
}
