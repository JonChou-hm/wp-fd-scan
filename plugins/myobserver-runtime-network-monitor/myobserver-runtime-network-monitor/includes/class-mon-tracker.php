<?php
/**
 * Network tracking hooks.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Tracker {
	/**
	 * Singleton instance.
	 *
	 * @var MyObserver_Network_Tracker|null
	 */
	private static $instance = null;

	/**
	 * Prevent duplicate inbound logging in one request.
	 *
	 * @var bool
	 */
	private $inbound_logged = false;

	/**
	 * Track outbound request start times.
	 *
	 * @var array<string, array<int, float>>
	 */
	private $outbound_starts = array();

	/**
	 * Get singleton instance.
	 *
	 * @return MyObserver_Network_Tracker
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'pre_http_request', array( $this, 'capture_outbound_start' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'capture_inbound' ), 1 );
		add_action( 'http_api_debug', array( $this, 'capture_outbound' ), 10, 5 );
	}

	/**
	 * Capture mode: minimal|standard|verbose.
	 *
	 * @return string
	 */
	private function capture_mode() {
		$mode = apply_filters( 'myobserver_network_capture_mode', 'minimal' );
		$mode = is_string( $mode ) ? strtolower( trim( $mode ) ) : 'minimal';
		return in_array( $mode, array( 'minimal', 'standard', 'verbose' ), true ) ? $mode : 'minimal';
	}

	/**
	 * Whether request/response bodies should be captured.
	 *
	 * @return bool
	 */
	private function bodies_enabled() {
		$enabled = ( 'verbose' === $this->capture_mode() );
		return (bool) apply_filters( 'myobserver_network_capture_bodies_enabled', $enabled );
	}

	/**
	 * Whether request/response headers should be captured.
	 *
	 * @return bool
	 */
	private function headers_enabled() {
		$enabled = in_array( $this->capture_mode(), array( 'standard', 'verbose' ), true );
		return (bool) apply_filters( 'myobserver_network_capture_headers_enabled', $enabled );
	}

	/**
	 * Decide whether to sample this inbound request.
	 *
	 * @param string $method HTTP method.
	 * @param string $uri    Request URI.
	 * @return bool
	 */
	private function should_capture_inbound( $method, $uri ) {
		$method = strtoupper( (string) $method );
		$uri    = (string) $uri;

		if ( $this->should_skip_inbound_uri( $uri ) ) {
			return false;
		}

		// Always keep non-idempotent requests.
		if ( in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
			return true;
		}

		$sample = floatval( apply_filters( 'myobserver_network_capture_inbound_get_sample_rate', 0.05 ) );
		return $this->sample( $sample );
	}

	/**
	 * Decide whether to sample this outbound request.
	 *
	 * @param string $status        Status code or wp_error.
	 * @param float  $duration_ms   Duration.
	 * @param string $error_message Error message.
	 * @return bool
	 */
	private function should_capture_outbound( $status, $duration_ms, $error_message ) {
		$status        = (string) $status;
		$duration_ms   = floatval( $duration_ms );
		$error_message = (string) $error_message;

		if ( '' !== trim( $error_message ) || 'wp_error' === $status ) {
			return true;
		}

		if ( preg_match( '/^[45]\d\d$/', $status ) ) {
			return true;
		}

		$slow_threshold = floatval( apply_filters( 'myobserver_network_capture_slow_threshold_ms', 800 ) );
		if ( $slow_threshold > 0 && $duration_ms >= $slow_threshold ) {
			return true;
		}

		$sample = floatval( apply_filters( 'myobserver_network_capture_outbound_success_sample_rate', 0.2 ) );
		return $this->sample( $sample );
	}

	/**
	 * Skip inbound URIs that are typically static or noisy.
	 *
	 * @param string $uri URI.
	 * @return bool
	 */
	private function should_skip_inbound_uri( $uri ) {
		$uri = strtolower( (string) $uri );
		if ( '' === $uri ) {
			return true;
		}

		$defaults = array(
			'/wp-content/uploads/',
		);
		$prefixes = apply_filters( 'myobserver_network_capture_inbound_skip_prefixes', $defaults );
		if ( is_array( $prefixes ) ) {
			foreach ( $prefixes as $prefix ) {
				$prefix = strtolower( (string) $prefix );
				if ( '' !== $prefix && 0 === strpos( $uri, $prefix ) ) {
					return true;
				}
			}
		}

		// Skip common static assets.
		if ( preg_match( '/\.(?:css|js|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot)(?:\?.*)?$/i', $uri ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Probabilistic sampler.
	 *
	 * @param float $rate 0..1.
	 * @return bool
	 */
	private function sample( $rate ) {
		$rate = floatval( $rate );
		if ( $rate >= 1 ) {
			return true;
		}
		if ( $rate <= 0 ) {
			return false;
		}

		$roll = wp_rand( 0, 10000 ) / 10000;
		return $roll <= $rate;
	}

	/**
	 * Capture outbound timing start.
	 *
	 * @param mixed  $preempt  Preempt result.
	 * @param array  $args     Request args.
	 * @param string $url      Request URL.
	 * @return mixed
	 */
	public function capture_outbound_start( $preempt, $args, $url ) {
		$key = $this->outbound_key( $args, $url );
		if ( ! isset( $this->outbound_starts[ $key ] ) ) {
			$this->outbound_starts[ $key ] = array();
		}
		$this->outbound_starts[ $key ][] = microtime( true );

		return $preempt;
	}

	/**
	 * Capture inbound request metadata.
	 *
	 * @return void
	 */
	public function capture_inbound() {
		if ( $this->inbound_logged || is_admin() ) {
			return;
		}

		$trace_id   = MyObserver_Network_Trace::trace_id();
		$request_id = MyObserver_Network_Trace::request_id();

		$method = $this->server_text( 'REQUEST_METHOD', 'GET' );
		$uri    = $this->server_text( 'REQUEST_URI', '/' );
		if ( ! $this->should_capture_inbound( $method, $uri ) ) {
			return;
		}
		$host   = $this->server_text( 'HTTP_HOST', '' );
		$ip     = $this->server_text( 'REMOTE_ADDR', '' );
		$user_agent = $this->server_text( 'HTTP_USER_AGENT', '' );
		$referrer   = $this->server_text( 'HTTP_REFERER', '' );
		$request_time = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? floatval( $_SERVER['REQUEST_TIME_FLOAT'] ) : 0.0;
		$duration_ms  = $request_time > 0 ? round( ( microtime( true ) - $request_time ) * 1000, 3 ) : 0;

		$url = home_url( $uri );
		if ( $host ) {
			$scheme = is_ssl() ? 'https://' : 'http://';
			$url    = $scheme . sanitize_text_field( $host ) . '/' . ltrim( (string) $uri, '/' );
		}
		$parsed_url = wp_parse_url( $url );
		$query      = array();
		if ( ! empty( $parsed_url['query'] ) ) {
			parse_str( (string) $parsed_url['query'], $query );
		}

		$row = array(
			'id'               => $request_id,
			'trace_id'         => $trace_id,
			'request_id'       => $request_id,
			'direction'        => 'inbound',
			'url'              => $url,
			'endpoint_path'    => sanitize_text_field( (string) ( $parsed_url['path'] ?? '/' ) ),
			'query_params'     => $this->sanitize_assoc( $query ),
			'method'           => sanitize_text_field( (string) $method ),
			'status_code'      => (string) intval( http_response_code() ?: 200 ),
			'ip_address'       => sanitize_text_field( (string) $ip ),
			'user_agent'       => sanitize_text_field( (string) $user_agent ),
			'referrer'         => esc_url_raw( (string) $referrer ),
			'request_headers'  => $this->headers_enabled() ? $this->capture_request_headers() : array(),
			'request_body'     => $this->bodies_enabled() ? $this->sanitize_body( $this->read_inbound_body() ) : '',
			'response_headers' => array(),
			'response_body'    => '',
			'duration_ms'      => $duration_ms,
			'error_message'    => '',
		);

		MyObserver_Network_Queue::append( $row + array( 'time' => gmdate( 'c' ) ) );
		$this->inbound_logged = true;
	}

	/**
	 * Capture outbound wp_remote_* responses.
	 *
	 * @param mixed  $response Response.
	 * @param string $context  Context.
	 * @param string $class    Class.
	 * @param array  $args     Request args.
	 * @param string $url      URL.
	 * @return void
	 */
	public function capture_outbound( $response, $context, $class, $args, $url ) {
		unset( $class );
		if ( 'response' !== $context ) {
			return;
		}

		if ( $this->should_skip_outbound_url( (string) $url ) ) {
			return;
		}

		$trace_id   = MyObserver_Network_Trace::trace_id();
		$request_id = MyObserver_Network_Trace::request_id();

		$method = isset( $args['method'] ) ? strtoupper( (string) $args['method'] ) : 'GET';
		$status = '';
		$error_message = '';
		$response_headers = array();
		$response_body = '';
		if ( is_array( $response ) && isset( $response['response']['code'] ) ) {
			$status = (string) intval( $response['response']['code'] );
			$response_headers = $this->to_plain_array( wp_remote_retrieve_headers( $response ) );
			$response_body    = $this->sanitize_body( wp_remote_retrieve_body( $response ) );
		} elseif ( is_wp_error( $response ) ) {
			$status = 'wp_error';
			$error_message = $response->get_error_message();
		}
		$parsed_url = wp_parse_url( (string) $url );
		$query      = array();
		if ( ! empty( $parsed_url['query'] ) ) {
			parse_str( (string) $parsed_url['query'], $query );
		}
		$key = $this->outbound_key( $args, $url );
		$duration_ms = $this->consume_outbound_duration( $key );

		if ( ! $this->should_capture_outbound( $status, $duration_ms, $error_message ) ) {
			return;
		}

		$capture_headers = $this->headers_enabled();
		$capture_bodies  = $this->bodies_enabled();

		$row = array(
			'trace_id'         => $trace_id,
			'request_id'       => $request_id,
			'direction'        => 'outbound',
			'url'              => esc_url_raw( (string) $url ),
			'endpoint_path'    => sanitize_text_field( (string) ( $parsed_url['path'] ?? '/' ) ),
			'query_params'     => $this->sanitize_assoc( $query ),
			'method'           => sanitize_text_field( $method ),
			'status_code'      => sanitize_text_field( $status ),
			'ip_address'       => '',
			'user_agent'       => '',
			'referrer'         => '',
			'request_headers'  => $capture_headers ? $this->sanitize_headers( $args['headers'] ?? array() ) : array(),
			'request_body'     => $capture_bodies ? $this->sanitize_body( $this->value_to_string( $args['body'] ?? '' ) ) : '',
			'response_headers' => $capture_headers ? $this->sanitize_headers( $response_headers ) : array(),
			'response_body'    => $capture_bodies ? $response_body : '',
			'duration_ms'      => $duration_ms,
			'error_message'    => $this->sanitize_body( (string) $error_message ),
		);

		MyObserver_Network_Queue::append( $row + array( 'time' => gmdate( 'c' ) ) );
	}

	/**
	 * Skip internal service calls to avoid recursive self-logging loops.
	 *
	 * @param string $url Outbound URL.
	 * @return bool
	 */
	private function should_skip_outbound_url( $url ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return true;
		}

		$settings  = MyObserver_Network_Vektor::settings();
		$blocklist = array(
			rest_url( 'myobserver-network/v1' ),
			(string) ( $settings['http_base'] ?? '' ),
			(string) ( $settings['embeddings_url'] ?? '' ),
		);

		foreach ( $blocklist as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' !== $entry && 0 === strpos( $url, $entry ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build consistent key for outbound timing correlation.
	 *
	 * @param array  $args Request args.
	 * @param string $url  URL.
	 * @return string
	 */
	private function outbound_key( $args, $url ) {
		$method = isset( $args['method'] ) ? strtoupper( (string) $args['method'] ) : 'GET';
		return md5( $method . '|' . (string) $url );
	}

	/**
	 * Pop oldest start and compute duration in ms.
	 *
	 * @param string $key Timing key.
	 * @return float
	 */
	private function consume_outbound_duration( $key ) {
		if ( empty( $this->outbound_starts[ $key ] ) ) {
			return 0.0;
		}

		$start = array_shift( $this->outbound_starts[ $key ] );
		if ( empty( $this->outbound_starts[ $key ] ) ) {
			unset( $this->outbound_starts[ $key ] );
		}

		return round( max( 0, ( microtime( true ) - floatval( $start ) ) * 1000 ), 3 );
	}

	/**
	 * Read raw inbound request body.
	 *
	 * @return string
	 */
	private function read_inbound_body() {
		$raw = file_get_contents( 'php://input' );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Capture inbound request headers.
	 *
	 * @return array
	 */
	private function capture_request_headers() {
		$headers = function_exists( 'getallheaders' ) ? getallheaders() : array();
		if ( ! is_array( $headers ) || empty( $headers ) ) {
			$headers = array();
			foreach ( $_SERVER as $key => $value ) {
				if ( 0 !== strpos( (string) $key, 'HTTP_' ) ) {
					continue;
				}
				$name = strtolower( str_replace( '_', '-', substr( (string) $key, 5 ) ) );
				$headers[ $name ] = wp_unslash( (string) $value );
			}
		}

		return $this->sanitize_headers( $headers );
	}

	/**
	 * Keep only safe/needed headers and redact sensitive ones.
	 *
	 * @param array $headers Headers.
	 * @return array
	 */
	private function sanitize_headers( $headers ) {
		if ( ! is_array( $headers ) ) {
			return array();
		}

		$allow = array(
			'user-agent',
			'referer',
			'content-type',
			'accept',
			'x-forwarded-for',
			'x-real-ip',
			'host',
		);
		$out = array();
		foreach ( $headers as $name => $value ) {
			$key = strtolower( sanitize_text_field( (string) $name ) );
			if ( ! in_array( $key, $allow, true ) ) {
				continue;
			}
			$out[ $key ] = $this->sanitize_body( $this->value_to_string( $value ), 512 );
		}

		return $out;
	}

	/**
	 * Sanitize assoc array and redact sensitive keys.
	 *
	 * @param array $assoc Assoc values.
	 * @return array
	 */
	private function sanitize_assoc( $assoc ) {
		if ( ! is_array( $assoc ) ) {
			return array();
		}

		$out = array();
		foreach ( $assoc as $key => $value ) {
			$clean_key = sanitize_key( (string) $key );
			if ( '' === $clean_key ) {
				continue;
			}
			if ( $this->is_sensitive_key( $clean_key ) ) {
				$out[ $clean_key ] = '[REDACTED]';
				continue;
			}
			$out[ $clean_key ] = $this->sanitize_body( $this->value_to_string( $value ), 512 );
		}

		return $out;
	}

	/**
	 * Sanitize freeform body text with redaction and truncation.
	 *
	 * @param string $text Raw text.
	 * @param int    $limit Max chars.
	 * @return string
	 */
	private function sanitize_body( $text, $limit = 4000 ) {
		$text = preg_replace( '/[^\P{C}\t\r\n]+/u', '', (string) $text );
		if ( ! is_string( $text ) ) {
			return '';
		}

		$patterns = array(
			'/("?(?:password|passwd|pwd|secret|token|api[_-]?key|authorization|cookie)"?\s*[:=]\s*)"[^"]*"/i' => '$1"[REDACTED]"',
			'/(password|passwd|pwd|token|api[_-]?key|secret)=([^&\s]+)/i' => '$1=[REDACTED]',
		);
		foreach ( $patterns as $pattern => $replace ) {
			$text = preg_replace( $pattern, $replace, $text );
		}

		if ( strlen( $text ) > $limit ) {
			$text = substr( $text, 0, $limit ) . '...[truncated]';
		}

		return $text;
	}

	/**
	 * Check if key should always be redacted.
	 *
	 * @param string $key Key name.
	 * @return bool
	 */
	private function is_sensitive_key( $key ) {
		return (bool) preg_match( '/pass|pwd|token|secret|key|auth|cookie/i', (string) $key );
	}

	/**
	 * Convert mixed value to string safely.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function value_to_string( $value ) {
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$json = wp_json_encode( $value );
			return is_string( $json ) ? $json : '';
		}

		return '';
	}

	/**
	 * Read and sanitize value from $_SERVER.
	 *
	 * @param string $key     Server key.
	 * @param string $default Default value.
	 * @return string
	 */
	private function server_text( $key, $default = '' ) {
		if ( ! isset( $_SERVER[ $key ] ) ) {
			return (string) $default;
		}

		return sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) );
	}

	/**
	 * Normalize object headers into plain array.
	 *
	 * @param mixed $headers Headers object/array.
	 * @return array
	 */
	private function to_plain_array( $headers ) {
		if ( is_array( $headers ) ) {
			return $headers;
		}
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$all = $headers->getAll();
			return is_array( $all ) ? $all : array();
		}
		if ( is_object( $headers ) && method_exists( $headers, 'to_array' ) ) {
			$all = $headers->to_array();
			return is_array( $all ) ? $all : array();
		}

		return array();
	}
}
