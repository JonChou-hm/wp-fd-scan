<?php
/**
 * Shared request trace identifiers for cross-plugin correlation.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Trace {
	/**
	 * Singleton instance.
	 *
	 * @var MyObserver_Network_Trace|null
	 */
	private static $instance = null;

	/**
	 * Correlation id shared across MyObserver plugins for this request.
	 *
	 * @var string
	 */
	private $trace_id = '';

	/**
	 * Unique id for this WordPress request execution.
	 *
	 * @var string
	 */
	private $request_id = '';

	/**
	 * Get singleton instance.
	 *
	 * @return MyObserver_Network_Trace
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Get current trace id.
	 *
	 * @return string
	 */
	public static function trace_id() {
		return self::instance()->trace_id;
	}

	/**
	 * Get current request id.
	 *
	 * @return string
	 */
	public static function request_id() {
		return self::instance()->request_id;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->bootstrap();
		add_filter( 'myobserver_trace_id', array( $this, 'filter_trace_id' ), 10, 1 );
		add_filter( 'myobserver_request_id', array( $this, 'filter_request_id' ), 10, 1 );
		add_action( 'send_headers', array( $this, 'send_headers' ), 0 );
	}

	/**
	 * Initialize ids, respecting any values already set by other plugins.
	 *
	 * @return void
	 */
	private function bootstrap() {
		$existing_trace = isset( $GLOBALS['myobserver_trace_id'] ) ? (string) $GLOBALS['myobserver_trace_id'] : '';
		$existing_req   = isset( $GLOBALS['myobserver_request_id'] ) ? (string) $GLOBALS['myobserver_request_id'] : '';

		$trace_id = $this->sanitize_id( $existing_trace );
		if ( '' === $trace_id ) {
			$trace_id = $this->sanitize_id( $this->incoming_trace_id() );
		}
		if ( '' === $trace_id ) {
			$trace_id = wp_generate_uuid4();
		}

		$request_id = $this->sanitize_id( $existing_req );
		if ( '' === $request_id ) {
			$request_id = wp_generate_uuid4();
		}

		$this->trace_id   = $trace_id;
		$this->request_id = $request_id;

		$GLOBALS['myobserver_trace_id']   = $trace_id;
		$GLOBALS['myobserver_request_id'] = $request_id;
	}

	/**
	 * Try to read inbound trace id header.
	 *
	 * @return string
	 */
	private function incoming_trace_id() {
		$candidates = array(
			'HTTP_X_MYOBSERVER_TRACE',
			'HTTP_X_MYOBSERVER_TRACE_ID',
			'HTTP_X_REQUEST_ID',
		);

		foreach ( $candidates as $key ) {
			if ( isset( $_SERVER[ $key ] ) ) {
				return sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) );
			}
		}

		return '';
	}

	/**
	 * Sanitize an identifier value.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function sanitize_id( $value ) {
		$value = sanitize_text_field( (string) $value );
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}

		// Keep identifiers short and safe for headers/JSON.
		if ( strlen( $value ) > 64 ) {
			$value = substr( $value, 0, 64 );
		}

		return $value;
	}

	/**
	 * Filter callback to expose trace id to other plugins.
	 *
	 * @param string $default Default value.
	 * @return string
	 */
	public function filter_trace_id( $default ) {
		$default = (string) $default;
		return '' !== $this->trace_id ? $this->trace_id : $default;
	}

	/**
	 * Filter callback to expose request id to other plugins.
	 *
	 * @param string $default Default value.
	 * @return string
	 */
	public function filter_request_id( $default ) {
		$default = (string) $default;
		return '' !== $this->request_id ? $this->request_id : $default;
	}

	/**
	 * Send trace headers to clients for easier debugging.
	 *
	 * @return void
	 */
	public function send_headers() {
		if ( headers_sent() ) {
			return;
		}

		if ( '' !== $this->trace_id ) {
			header( 'X-MyObserver-Trace: ' . $this->trace_id );
		}
		if ( '' !== $this->request_id ) {
			header( 'X-MyObserver-Request: ' . $this->request_id );
		}
	}
}

if ( ! function_exists( 'myobserver_trace_id' ) ) {
	/**
	 * Shared trace id getter for cross-plugin correlation.
	 *
	 * @return string
	 */
	function myobserver_trace_id() {
		return (string) ( $GLOBALS['myobserver_trace_id'] ?? '' );
	}
}

if ( ! function_exists( 'myobserver_request_id' ) ) {
	/**
	 * Shared request id getter for cross-plugin correlation.
	 *
	 * @return string
	 */
	function myobserver_request_id() {
		return (string) ( $GLOBALS['myobserver_request_id'] ?? '' );
	}
}

