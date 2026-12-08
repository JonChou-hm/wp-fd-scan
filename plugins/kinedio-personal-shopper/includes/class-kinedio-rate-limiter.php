<?php
/**
 * Sliding-window rate limiter via WP transients.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Rate_Limiter
 */
class Kinedio_Rate_Limiter {

	/**
	 * Max requests per window.
	 *
	 * @var int
	 */
	private $limit;

	/**
	 * Window duration in seconds.
	 *
	 * @var int
	 */
	private $window;

	/**
	 * Constructor.
	 *
	 * @param int|null $limit  Request limit.
	 * @param int|null $window Window in seconds.
	 */
	public function __construct( $limit = null, $window = null ) {
		$max         = null === $limit ? (int) get_option( 'kinedio_rate_limit_max', 20 ) : (int) $limit;
		$window_size = null === $window ? (int) get_option( 'kinedio_rate_limit_window', 60 ) : (int) $window;

		$this->limit  = max( 1, min( 500, $max ) );
		$this->window = max( 1, min( 3600, $window_size ) );
	}

	/**
	 * Check + record a request.
	 *
	 * @param string $action Logical bucket action.
	 * @return array{allowed:bool,retry_after:int,remaining:int}
	 */
	public function check( $action = 'chat' ) {
		$key  = $this->build_key( $action );
		$now  = time();
		$data = get_transient( $key );

		if ( ! is_array( $data ) ) {
			$data = array( 'hits' => array() );
		}
		if ( ! isset( $data['hits'] ) || ! is_array( $data['hits'] ) ) {
			$data['hits'] = array();
		}

		$cutoff       = $now - $this->window;
		$data['hits'] = array_values(
			array_filter(
				$data['hits'],
				static function ( $ts ) use ( $cutoff ) {
					return is_numeric( $ts ) && (int) $ts > $cutoff;
				}
			)
		);

		if ( count( $data['hits'] ) >= $this->limit ) {
			$oldest      = (int) $data['hits'][0];
			$retry_after = max( 1, ( $oldest + $this->window ) - $now );
			return array(
				'allowed'     => false,
				'retry_after' => $retry_after,
				'remaining'   => 0,
			);
		}

		$data['hits'][] = $now;
		set_transient( $key, $data, $this->window + 5 );

		return array(
			'allowed'     => true,
			'retry_after' => 0,
			'remaining'   => max( 0, $this->limit - count( $data['hits'] ) ),
		);
	}

	/**
	 * Build transient key.
	 *
	 * @param string $action Action.
	 * @return string
	 */
	private function build_key( $action ) {
		$action  = sanitize_key( (string) $action );
		$user_id = get_current_user_id();
		$id      = $user_id > 0 ? 'u_' . $user_id : 'ip_' . $this->get_client_ip();

		return 'kinedio_rl_' . md5( $action . '_' . $id );
	}

	/**
	 * Client IP (default REMOTE_ADDR; proxy opt-in).
	 *
	 * @return string
	 */
	private function get_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		if ( apply_filters( 'kinedio_rate_limiter_trust_proxies', false ) ) {
			$headers = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
			foreach ( $headers as $header ) {
				if ( empty( $_SERVER[ $header ] ) ) {
					continue;
				}
				$raw = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
				$ls  = explode( ',', $raw );
				$ip  = trim( (string) $ls[0] );
				break;
			}
		}

		if ( rest_is_ip_address( $ip ) ) {
			return $ip;
		}

		// Avoid a globally shared bucket when the IP is unavailable/invalid.
		return 'anon_' . $this->get_anonymous_fingerprint();
	}

	/**
	 * Best-effort fingerprint for guests without a valid IP.
	 *
	 * @return string
	 */
	private function get_anonymous_fingerprint() {
		$parts = array();

		if ( function_exists( 'wp_get_session_token' ) ) {
			$token = (string) wp_get_session_token();
			if ( '' !== $token ) {
				$parts[] = $token;
			}
		}

		if ( isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$parts[] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		}

		if ( empty( $parts ) ) {
			$parts[] = 'unknown-client';
		}

		return md5( implode( '|', $parts ) );
	}
}
