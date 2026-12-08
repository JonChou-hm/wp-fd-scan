<?php
/**
 * Namespace-local Bearer authentication.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Authenticate NWAB requests and enforce fixed windows.
 */
final class NWAB_Auth {

	/**
	 * Token persistence service.
	 *
	 * @var NWAB_Token_Store
	 */
	private NWAB_Token_Store $store;
	/**
	 * Authentication contexts keyed by request.
	 *
	 * @var WeakMap
	 */
	private WeakMap $contexts;
	private WeakMap $write_identities;

	/**
	 * Attach token storage and initialize request contexts.
	 *
	 * @param NWAB_Token_Store $store Token persistence service.
	 */
	public function __construct( NWAB_Token_Store $store ) {
		$this->store    = $store;
		$this->contexts = new WeakMap();
		$this->write_identities = new WeakMap();
	}

	/**
	 * Initialize request timing and authentication context once.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return void No return value.
	 */
	public function begin( WP_REST_Request $request ): void {
		if ( ! isset( $this->contexts[ $request ] ) ) {
			$this->contexts[ $request ] = array(
				'started'     => microtime( true ),
				'result'      => 'error',
				'token_id'    => null,
				'retry_after' => 0,
			);
		}
	}

	/**
	 * Return request-local authentication and logging metadata.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return array Requested records or metadata.
	 */
	public function context( WP_REST_Request $request ): array {
		$this->begin( $request );
		return $this->contexts[ $request ];
	}

	/** Return server-internal authenticated identity for the page-writing controller. */
	public function page_write_identity( WP_REST_Request $request ): array {
		return $this->write_identities[ $request ] ?? array();
	}

	/**
	 * Read the preferred header without query or body fallback.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return string Candidate header token, or an empty string.
	 */
	private function header_token( WP_REST_Request $request ): string {
		$authorization = $request->get_header( 'authorization' );
		if ( '' === trim( (string) $authorization ) ) {
			foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
				if ( isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ) {
					$authorization = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
					if ( '' !== trim( $authorization ) ) {
						break;
					}
				}
			}
		}
		// Optional HTTP Basic gate: Apache authenticates the outer gate; NWAB still verifies its own token.
		if ( '1' === (string) get_option( 'nwab_basic_gateway_enabled', false ) && preg_match( '/\ABasic [A-Za-z0-9+\/=]+\z/i', trim( (string) $authorization ) ) ) {
			return trim( (string) $request->get_header( 'x-nwab-token' ) );
		}
		if ( '' !== trim( (string) $authorization ) ) {
			// A supplied, invalid Authorization header cannot be bypassed by fallback.
			return preg_match( '/\ABearer +([^\s]+)\z/i', trim( $authorization ), $matches ) ? $matches[1] : '';
		}
		return trim( (string) $request->get_header( 'x-nwab-token' ) );
	}

	/**
	 * Increment a fixed window under the database mutex.
	 *
	 * @param string $key Field name or namespaced counter identity.
	 * @param int    $limit Maximum accepted requests in the window.
	 * @param int    $seconds Fixed window length in seconds.
	 *
	 * @return int Zero when allowed, otherwise retry delay in seconds.
	 */
	private function rate_limit( string $key, int $limit, int $seconds ): int {
		global $wpdb;
		$group = str_starts_with( $key, 'token_' ) ? 'token' : 'ip';
		$name  = 'nwab_rate_' . $group;
		$lock  = 'nwab_rate_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix . $group ), 0, 48 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize this plugin's transient counter across requests.
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 2 ) );
		if ( '1' !== (string) $acquired ) {
			return $seconds;
		}
		try {
			wp_cache_delete( 'notoptions', 'options' );
			// The external cache holds the transient itself; only invalidate DB option caches.
			wp_cache_delete( '_transient_' . $name, 'options' );
			wp_cache_delete( '_transient_timeout_' . $name, 'options' );
			if ( wp_using_ext_object_cache() ) {
				// Refresh this worker's local copy after acquiring the shared DB lock.
				wp_cache_get( $name, 'transient', true );
			}
			$now     = time();
			$windows = get_transient( $name );
			$windows = is_array( $windows ) ? $windows : array();
			foreach ( $windows as $identity => $entry ) {
				if ( $entry['reset'] <= $now ) {
					unset( $windows[ $identity ] );
				}
			}
			$window = $windows[ $key ] ?? array(
				'count' => 0,
				'reset' => $now + $seconds,
			);
			if ( $window['count'] >= $limit ) {
				return max( 1, $window['reset'] - $now );
			}
			++$window['count'];
			$windows[ $key ] = $window;
			// Keep the shared map until its latest live deadline, without sliding windows.
			$expires = max( array_column( $windows, 'reset' ) );
			$ttl     = max( 1, $expires - time() );
			return set_transient( $name, $windows, $ttl ) ? 0 : $seconds;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release this connection's rate-counter mutex.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Authenticate without changing the WordPress current user.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return true|WP_Error True on success, otherwise a safe error.
	 */
	public function authorize( WP_REST_Request $request ) {
		$context = $this->context( $request );
		if ( array_key_exists( 'permission', $context ) ) {
			return $context['permission'];
		}
		$raw    = $this->header_token( $request );
		$reason = 'malformed';
		$token  = null;
		if ( preg_match( '/\Anwab_([a-z0-9]{12})_([A-Za-z0-9_-]{43})\z/', $raw, $matches ) ) {
			$token               = $this->store->find( $matches[1] );
			$context['token_id'] = $matches[1];
			// Constant-time comparison even when the lookup did not find a token.
			$matches_secret = hash_equals( $token['secret_hash'] ?? str_repeat( '0', 64 ), hash( 'sha256', $matches[2] ) );
			$reason         = $token && $matches_secret ? $this->store->status( $token ) : 'unauthorized';
		}
		$valid                  = 'active' === $reason;
		$retry                  = $valid
			? $this->rate_limit( 'token_' . $token['id'], max( 1, (int) apply_filters( 'nwab_rate_limit_per_minute', 60 ) ), MINUTE_IN_SECONDS )
			: $this->rate_limit( 'ip_' . NWAB_Sanitizer::client_ip_hash(), 20, 10 * MINUTE_IN_SECONDS );
		$context['result']      = $valid ? 'ok' : $reason;
		$context['retry_after'] = $retry;
		if ( 0 < $retry ) {
			$context['result']     = 'rate_limited';
			$context['permission'] = new WP_Error( 'nwab_rate_limited', __( 'Too many requests. Please try again later.', 'neutrope-agent-bridge' ), array( 'status' => 429 ) );
		} elseif ( ! $valid ) {
			$context['permission'] = new WP_Error( 'nwab_unauthorized', __( 'Authentication failed.', 'neutrope-agent-bridge' ), array( 'status' => 401 ) );
		} else {
			$context['token']      = array_intersect_key( $token, array_flip( array( 'id', 'label', 'expires_at' ) ) );
			$this->write_identities[ $request ] = array_intersect_key( $token, array_flip( array( 'id', 'created_by', 'scopes' ) ) );
			$context['permission'] = true;
			$this->store->touch( $token );
		}
		$this->contexts[ $request ] = $context;
		return $context['permission'];
	}
	/** Record only page ID and a bounded result code; never content or confirmation. */
	public function audit( WP_REST_Request $request, int $id, string $result, bool $logged = false ): void {
		$context = $this->context( $request );
		$context['page_id'] = $id;
		$context['result'] = $result;
		$context['audit_logged'] = $logged;
		$this->contexts[ $request ] = $context;
	}

}
